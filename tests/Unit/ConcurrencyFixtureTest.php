<?php

namespace Tests\Unit;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\ConcurrencyFixture;

final class ConcurrencyFixtureTest extends TestCase
{
    private string $markerPath;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir().'/concurrency-fixture-'.bin2hex(random_bytes(16));
        self::assertTrue(mkdir($directory, 0700));
        $this->markerPath = $directory.'/fixture';
    }

    protected function tearDown(): void
    {
        if (isset($this->markerPath)) {
            if (is_file($this->markerPath)) {
                unlink($this->markerPath);
            }
            rmdir(dirname($this->markerPath));
        }
    }

    public static function deferredCleanup(): array
    {
        return [
            'unreaped child' => [false, 3_000_000_000, 'Workers did not exit.'],
            'expired deadline' => [true, 0, 'Coordinator exceeded its deadline.'],
        ];
    }

    #[DataProvider('deferredCleanup')]
    public function test_deferred_cleanup_preserves_the_marker_and_does_not_touch_pdo(bool $reaped, int $budget, string $message): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('inTransaction');
        $pdo->expects(self::never())->method('rollBack');
        $pdo->expects(self::never())->method('prepare');
        $fixture = $this->recordFixture($pdo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        try {
            $fixture->cleanup($reaped, hrtime(true) + $budget);
        } finally {
            self::assertSame("$fixture->key $fixture->owner\n", file_get_contents($this->markerPath));
        }
    }

    public function test_cleanup_rolls_back_an_open_transaction_before_an_exact_delete(): void
    {
        $pdo = $this->createMock(PDO::class);
        $fixture = $this->recordFixture($pdo);
        $delete = $this->createMock(PDOStatement::class);
        $delete->expects(self::once())->method('execute')->with([$fixture->key, $fixture->key, $fixture->owner])->willReturn(true);
        $remaining = $this->absenceCheck($fixture, false);
        $rolledBack = false;
        $pdo->expects(self::once())->method('inTransaction')->willReturn(true);
        $pdo->expects(self::once())->method('rollBack')->willReturnCallback(static function () use (&$rolledBack): bool {
            return $rolledBack = true;
        });
        $pdo->expects(self::exactly(2))->method('prepare')
            ->willReturnCallback(static function (string $sql) use ($delete, $remaining, &$rolledBack): PDOStatement {
                self::assertTrue($rolledBack);

                return match ($sql) {
                    'DELETE FROM cache_locks WHERE `key` = ? AND BINARY `key` = ? AND BINARY owner = ?' => $delete,
                    'SELECT 1 FROM cache_locks WHERE `key` = ?' => $remaining,
                };
            });

        $fixture->cleanup(true, hrtime(true) + 3_000_000_000);

        self::assertFileDoesNotExist($this->markerPath);
    }

    public function test_cleanup_preserves_recovery_marker_when_coordinator_rollback_fails(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())->method('inTransaction')->willReturn(true);
        $pdo->expects(self::once())->method('rollBack')->willReturn(false);
        $pdo->expects(self::never())->method('prepare');
        $fixture = $this->recordFixture($pdo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Could not roll back the coordinator');
        try {
            $fixture->cleanup(true, hrtime(true) + 3_000_000_000);
        } finally {
            self::assertSame("$fixture->key $fixture->owner\n", file_get_contents($this->markerPath));
        }
    }

    public static function committedDeletionResults(): array
    {
        return ['row deleted' => [1, false], 'row not found' => [0, false], 'key still present' => [1, 1]];
    }

    #[DataProvider('committedDeletionResults')]
    public function test_committed_fixture_removes_the_marker_only_after_confirmed_deletion(int $deletedRows, int|false $remainingRow): void
    {
        $pdo = $this->createMock(PDO::class);
        $fixture = $this->recordFixture($pdo);

        $insert = $this->createMock(PDOStatement::class);
        $insert->expects(self::once())->method('execute')->with([$fixture->key, $fixture->owner, $fixture->expiration])->willReturn(true);
        $read = $this->createMock(PDOStatement::class);
        $read->expects(self::once())->method('execute')->with([$fixture->key])->willReturn(true);
        $read->expects(self::once())->method('fetch')->with(PDO::FETCH_ASSOC)->willReturn([
            'key' => $fixture->key, 'owner' => $fixture->owner, 'expiration' => $fixture->expiration,
        ]);
        $delete = $this->createMock(PDOStatement::class);
        $delete->expects(self::once())->method('execute')->with([$fixture->key, $fixture->key, $fixture->owner])->willReturn(true);
        $delete->expects(self::once())->method('rowCount')->willReturn($deletedRows);
        $remaining = $deletedRows === 1 ? $this->absenceCheck($fixture, $remainingRow) : null;

        $pdo->expects(self::once())->method('beginTransaction')->willReturn(true);
        $pdo->expects(self::once())->method('commit')->willReturn(true);
        $pdo->expects(self::once())->method('inTransaction')->willReturn(false);
        $pdo->expects(self::never())->method('rollBack');
        $pdo->expects(self::exactly($deletedRows === 1 ? 4 : 3))->method('prepare')->willReturnCallback(static fn (string $sql): PDOStatement => match ($sql) {
            'INSERT INTO cache_locks (`key`, owner, expiration) VALUES (?, ?, ?)' => $insert,
            'SELECT `key`, owner, expiration FROM cache_locks WHERE `key` = ?' => $read,
            'DELETE FROM cache_locks WHERE `key` = ? AND BINARY `key` = ? AND BINARY owner = ?' => $delete,
            'SELECT 1 FROM cache_locks WHERE `key` = ?' => $remaining ?? throw new RuntimeException('Unexpected absence check.'),
        });

        $fixture->commit();
        $failed = $deletedRows !== 1 || $remainingRow !== false;
        if ($failed) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Could not confirm exact fixture cleanup.');
        }
        try {
            $fixture->cleanup(true, hrtime(true) + 3_000_000_000);
        } finally {
            if ($failed) {
                self::assertSame("$fixture->key $fixture->owner\n", file_get_contents($this->markerPath));
            } else {
                self::assertFileDoesNotExist($this->markerPath);
            }
        }
    }

    public function test_a_second_fixture_cannot_overwrite_a_recovery_marker(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('prepare');
        $first = $this->recordFixture($pdo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot record the concurrency fixture identity.');

        $expectedWarning = "fopen($this->markerPath): Failed to open stream: File exists";
        $previousHandler = set_error_handler(static function (int $severity, string $message, string $file, int $line) use ($expectedWarning, &$previousHandler): bool {
            if ($severity === E_WARNING && $message === $expectedWarning) {
                return true;
            }

            return $previousHandler !== null && $previousHandler($severity, $message, $file, $line) !== false;
        });
        try {
            $this->recordFixture($pdo);
        } finally {
            restore_error_handler();
            self::assertSame("$first->key $first->owner\n", file_get_contents($this->markerPath));
        }
    }

    private function absenceCheck(ConcurrencyFixture $fixture, int|false $remainingRow): PDOStatement
    {
        $remaining = $this->createMock(PDOStatement::class);
        $remaining->expects(self::once())->method('execute')->with([$fixture->key])->willReturn(true);
        $remaining->expects(self::once())->method('fetchColumn')->willReturnCallback(function () use ($remainingRow): int|false {
            self::assertFileExists($this->markerPath);

            return $remainingRow;
        });

        return $remaining;
    }

    private function recordFixture(PDO $pdo): ConcurrencyFixture
    {
        $fixture = new ConcurrencyFixture($pdo, $this->markerPath);
        $fixture->record();

        return $fixture;
    }
}
