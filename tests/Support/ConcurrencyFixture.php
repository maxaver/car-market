<?php

namespace Tests\Support;

use PDO;
use RuntimeException;

final class ConcurrencyFixture
{
    public readonly string $key;

    public readonly string $owner;

    public readonly int $expiration;

    private bool $committed = false;

    public function __construct(private readonly PDO $pdo, private readonly string $markerPath)
    {
        $this->key = 'concurrency:row-lock:'.bin2hex(random_bytes(16));
        $this->owner = bin2hex(random_bytes(16));
        $this->expiration = time() + 3600;
    }

    public function record(): void
    {
        // Keep enough information to identify the exact row after a hard interruption.
        // A later suite case must not overwrite a previous case's recovery marker.
        $marker = "$this->key $this->owner\n";
        $file = @fopen($this->markerPath, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot record the concurrency fixture identity.');
        }
        try {
            if (fwrite($file, $marker) !== strlen($marker)) {
                throw new RuntimeException('Cannot record the concurrency fixture identity.');
            }
        } finally {
            fclose($file);
        }
    }

    public function commit(): void
    {
        if (! $this->pdo->beginTransaction()
            || ! $this->pdo->prepare('INSERT INTO cache_locks (`key`, owner, expiration) VALUES (?, ?, ?)')
                ->execute([$this->key, $this->owner, $this->expiration])
            || ! $this->pdo->commit()) {
            throw new RuntimeException('Could not commit the concurrency fixture.');
        }
        $this->committed = true;
    }

    public function cleanup(bool $workersReaped, int $deadline): void
    {
        if (! $workersReaped) {
            throw new RuntimeException('Workers did not exit. Fixture cleanup deferred.');
        }
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('Coordinator exceeded its deadline. Fixture cleanup deferred.');
        }

        if ($this->pdo->inTransaction() && ! $this->pdo->rollBack()) {
            throw new RuntimeException('Could not roll back the coordinator before fixture cleanup.');
        }

        try {
            if ($this->committed) {
                $fixture = $this->pdo->prepare('SELECT `key`, owner, expiration FROM cache_locks WHERE `key` = ?');
                $fixture->execute([$this->key]);
                $row = $fixture->fetch(PDO::FETCH_ASSOC);
                $fixture->closeCursor();
                if ($row !== ['key' => $this->key, 'owner' => $this->owner, 'expiration' => $this->expiration]) {
                    throw new RuntimeException('The concurrency fixture changed during the test.');
                }
            }
        } finally {
            $delete = $this->pdo->prepare('DELETE FROM cache_locks WHERE `key` = ? AND BINARY `key` = ? AND BINARY owner = ?');
            if (! $delete->execute([$this->key, $this->key, $this->owner])
                || ($this->committed && $delete->rowCount() !== 1)) {
                throw new RuntimeException('Could not confirm exact fixture cleanup.');
            }

            $remaining = $this->pdo->prepare('SELECT 1 FROM cache_locks WHERE `key` = ?');
            if (! $remaining->execute([$this->key]) || $remaining->fetchColumn() !== false || ! unlink($this->markerPath)) {
                throw new RuntimeException('Could not confirm exact fixture cleanup.');
            }
        }
    }
}
