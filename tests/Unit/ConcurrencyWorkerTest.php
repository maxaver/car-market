<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\ConcurrencyWorker;

final class ConcurrencyWorkerTest extends TestCase
{
    public static function workerFailures(): array
    {
        return [
            'malformed JSON' => ['malformed', 'did not complete locked in protocol order', 23],
            'oversized output' => ['oversized', 'exceeded the protocol output limit', 23],
            'early exit' => ['early_exit', 'exited before locked', 23],
            'unresponsive child' => ['hung', 'exceeded the deadline for locked', 137],
        ];
    }

    #[DataProvider('workerFailures')]
    public function test_failure_terminates_and_reaps_both_children(string $mode, string $message, int $exitCode): void
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/proc/self')) {
            self::markTestSkipped('Worker supervision regression requires Linux procfs.');
        }

        $process = self::child('holder', $mode);
        $peerProcess = self::child('contender', 'peer');
        $worker = new ConcurrencyWorker('holder', $process);
        $peer = new ConcurrencyWorker('contender', $peerProcess);

        try {
            try {
                $worker->start();
                $pid = $worker->await('ready', 3, hrtime(true) + 3_000_000_000)['pid'];
                $peer->start();
                $peerPid = $peer->await('ready', 3, hrtime(true) + 3_000_000_000, $worker)['pid'];
                self::assertSame($process->getPid(), $pid);
                self::assertSame($peerProcess->getPid(), $peerPid);

                if ($mode === 'hung') {
                    // SIGSTOP makes the worker ignore protocol shutdown and unable to handle SIGTERM.
                    $process->signal(19);
                } else {
                    $worker->send('acquire');
                }

                $waitStart = hrtime(true);
                try {
                    $worker->await('locked', $mode === 'hung' ? 1 : 3, hrtime(true) + 3_000_000_000, $peer);
                    self::fail('The worker should have failed before acknowledging the lock.');
                } catch (RuntimeException $error) {
                    self::assertStringContainsString($message, $error->getMessage());
                }
                self::assertLessThan(4_000_000_000, hrtime(true) - $waitStart);
            } finally {
                $shutdownStart = hrtime(true);
                $shutdown = ConcurrencyWorker::shutdown([$worker, $peer], $shutdownStart + 3_000_000_000);
            }

            self::assertSame(['reaped' => true, 'clean' => false], $shutdown);
            self::assertLessThan(5_000_000_000, hrtime(true) - $shutdownStart);
            self::assertSame($exitCode, $process->getExitCode());
            self::assertSame(0, $peerProcess->getExitCode());
            foreach ([$pid, $peerPid] as $childPid) {
                clearstatcache(true, '/proc/'.$childPid);
                self::assertDirectoryDoesNotExist('/proc/'.$childPid);
            }
        } finally {
            // Prevent a broken supervision implementation from leaking a test subprocess.
            $process->stop(0);
            $peerProcess->stop(0);
        }
    }

    public function test_forced_termination_rejects_a_pid_mismatch_then_reaps_its_child_by_sigkill(): void
    {
        if (PHP_OS_FAMILY !== 'Linux' || ! is_dir('/proc/self')) {
            self::markTestSkipped('Worker supervision regression requires Linux procfs.');
        }

        $process = self::child('rollback-holder', 'peer');
        $worker = new ConcurrencyWorker('rollback-holder', $process);
        try {
            $worker->start();
            $pid = $worker->await('ready', 3, hrtime(true) + 3_000_000_000)['pid'];
            self::assertIsInt($pid);
            self::assertSame($process->getPid(), $pid);

            try {
                $worker->killAndReap($pid + 1, hrtime(true) + 3_000_000_000);
                self::fail('A mismatched PID must be refused.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('not the live owned worker', $error->getMessage());
            }
            self::assertTrue($process->isRunning());

            // EOF or a shutdown command would take the child's explicit exit path.
            $worker->killAndReap($pid, hrtime(true) + 3_000_000_000);
            self::assertTrue($process->isTerminated());
            self::assertTrue($process->hasBeenSignaled());
            self::assertSame(9, $process->getTermSignal());
            clearstatcache(true, '/proc/'.$pid);
            self::assertDirectoryDoesNotExist('/proc/'.$pid);
        } finally {
            $process->stop(0);
        }
    }

    public function test_a_normal_exit_with_status_137_is_not_a_confirmed_sigkill(): void
    {
        $process = self::child('rollback-holder', 'exit_137');
        $worker = new ConcurrencyWorker('rollback-holder', $process);
        try {
            $worker->start();
            $pid = $worker->await('ready', 3, hrtime(true) + 3_000_000_000)['pid'];
            self::assertIsInt($pid);
            $worker->send('acquire');
            self::assertSame(137, $process->wait());
            self::assertFalse($process->hasBeenSignaled());

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('not the live owned worker');
            $worker->killAndReap($pid, hrtime(true) + 3_000_000_000);
        } finally {
            $process->stop(0);
        }
    }

    private static function child(string $role, string $mode): Process
    {
        $script = <<<'PHP'
            [$script, $role, $mode] = $argv;
            echo json_encode(['event' => 'ready', 'role' => $role, 'pid' => getmypid(), 'session' => 1]), "\n";
            fflush(STDOUT);
            $command = json_decode(fgets(STDIN) ?: '', true)['command'] ?? null;
            if ($command === 'shutdown') {
                echo "{\"event\":\"stopped\"}\n";
                exit(0);
            }
            if ($mode === 'malformed' || $mode === 'oversized') {
                echo $mode === 'malformed' ? "{invalid JSON}\n" : str_repeat('x', 16384)."\n";
                fflush(STDOUT);
                fgets(STDIN);
            }
            exit($mode === 'exit_137' ? 137 : 23);
            PHP;

        return new Process([PHP_BINARY, '-n', '-r', $script, '--', $role, $mode], timeout: 10);
    }
}
