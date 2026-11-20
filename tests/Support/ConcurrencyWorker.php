<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Throwable;

final class ConcurrencyWorker
{
    private const int MAX_OUTPUT = 4096;

    private const int KILL_SIGNAL = 9;

    private InputStream $input;

    private string $output = '';

    private bool $overflow = false;

    public function __construct(private readonly string $role, private readonly Process $process)
    {
        $this->input = new InputStream;
        $this->process->setInput($this->input);
    }

    public static function rowLock(string $role, string $key, string $owner): self
    {
        return new self($role, new Process(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', __DIR__.'/Workers/row-lock.php', $role, $key, $owner],
            '/var/www',
            timeout: null,
        ));
    }

    public function start(): void
    {
        $this->process->start(function (string $type, string $bytes): void {
            // Symfony reads from the pipe before this callback. This bounds only the protocol buffer.
            if ($type === Process::OUT && ! $this->overflow) {
                if (strlen($this->output) + strlen($bytes) > self::MAX_OUTPUT) {
                    $this->overflow = true;
                } else {
                    $this->output .= $bytes;
                }
            }
        });
    }

    public function send(string $command): void
    {
        $this->input->write(json_encode(['command' => $command], JSON_THROW_ON_ERROR)."\n");
    }

    /** @return array<string, mixed> */
    public function await(string $event, int $seconds, int $deadline, ?self $peer = null): array
    {
        $deadline = min($deadline, hrtime(true) + $seconds * 1_000_000_000);

        while (hrtime(true) < $deadline) {
            $running = $this->poll();
            if ($peer !== null && (! $peer->poll() || $peer->output !== '' || $peer->overflow)) {
                throw new RuntimeException("{$peer->role} failed while {$this->role} awaited {$event}.");
            }
            if (hrtime(true) >= $deadline) {
                break;
            }

            if ($this->overflow) {
                throw new RuntimeException("{$this->role} exceeded the protocol output limit.");
            }

            if (str_contains($this->output, "\n")) {
                [$line, $this->output] = explode("\n", $this->output, 2);
                $message = json_decode($line, true, 4);
                if (is_array($message) && ($message['event'] ?? null) === 'failed') {
                    $reason = $message['reason'] ?? null;
                    $reason = in_array($reason, ['deadlock', 'database', 'protocol_or_fixture'], true) ? $reason : 'unknown';

                    throw new RuntimeException("{$this->role} failed at {$event} ({$reason}).");
                }
                $fields = match ($event) {
                    'ready' => 4,
                    'timed_out', 'dirty_locked' => 2,
                    default => 1,
                };
                if (! $running || ! is_array($message) || ($message['event'] ?? null) !== $event
                    || count($message) !== $fields || $this->output !== '') {
                    throw new RuntimeException("{$this->role} did not complete {$event} in protocol order.");
                }

                return $message;
            }

            if (! $running) {
                throw new RuntimeException("{$this->role} exited before {$event}.");
            }

            usleep(10_000);
        }

        throw new RuntimeException("{$this->role} exceeded the deadline for {$event}.");
    }

    private function poll(): bool
    {
        if (! $this->process->isStarted()) {
            return false;
        }

        // This pumps both pipes and reaps the process once proc_get_status reports exit.
        $running = $this->process->isRunning();
        $this->process->clearOutput();
        $this->process->clearErrorOutput();

        return $running;
    }

    private function hasReaped(): bool
    {
        return ! $this->poll() && $this->process->isTerminated() && $this->process->getExitCode() !== null;
    }

    public function killAndReap(int $acknowledgedPid, int $deadline): void
    {
        if ($acknowledgedPid <= 0 || $this->process->getPid() !== $acknowledgedPid) {
            throw new RuntimeException('The acknowledged PID is not the live owned worker.');
        }
        if (hrtime(true) >= $deadline || $this->overflow || $this->output !== '') {
            throw new RuntimeException('Worker was not ready for forced termination within its deadline.');
        }

        // Keep stdin open until the child is gone so it cannot roll back on EOF.
        $this->process->signal(self::KILL_SIGNAL);
        while (hrtime(true) < $deadline) {
            if ($this->hasReaped() && hrtime(true) < $deadline) {
                $this->input->close();
                if (! $this->process->hasBeenSignaled() || $this->process->getTermSignal() !== self::KILL_SIGNAL
                    || $this->overflow || $this->output !== '') {
                    throw new RuntimeException('Worker did not end with the expected SIGKILL.');
                }

                return;
            }
            usleep(10_000);
        }

        throw new RuntimeException('Worker was not reaped after SIGKILL within its deadline.');
    }

    /**
     * @param  list<self>  $workers
     * @return array{reaped: bool, clean: bool}
     */
    public static function shutdown(array $workers, int $deadline): array
    {
        $started = array_filter($workers, static fn (self $worker): bool => $worker->process->isStarted());
        foreach ($started as $worker) {
            try {
                $worker->send('shutdown');
            } catch (Throwable) {
                // A failed command still gets EOF and the signal fallback.
            } finally {
                $worker->input->close();
            }
        }

        $running = $started;
        foreach ([15, self::KILL_SIGNAL, null] as $signal) {
            $grace = min($deadline, hrtime(true) + 1_000_000_000);
            do {
                $running = array_filter($running, static function (self $worker): bool {
                    try {
                        return ! $worker->hasReaped();
                    } catch (Throwable) {
                        // An unconfirmed exit must not enable fixture deletion.
                        return true;
                    }
                });
                if ($running === []) {
                    break 2;
                }
                usleep(10_000);
            } while (hrtime(true) < $grace);

            if ($signal !== null) {
                foreach ($running as $worker) {
                    try {
                        $worker->process->signal($signal);
                    } catch (Throwable) {
                        // The child may have exited between polling and signaling.
                        // Recheck actual exit before allowing fixture deletion.
                    }
                }
            }
        }

        $clean = $running === [] && count($started) === count($workers);
        foreach ($started as $worker) {
            $clean = $clean && $worker->process->getExitCode() === 0 && ! $worker->overflow
                && $worker->output === "{\"event\":\"stopped\"}\n";
        }

        return ['reaped' => $running === [], 'clean' => $clean];
    }
}
