<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyEnvironment;
use Tests\Support\ConcurrencyFixture;
use Tests\Support\ConcurrencyWorker;

test('InnoDB rolls back a worker write after SIGKILL', function () {
    $deadline = hrtime(true) + 35_000_000_000;
    $protocolDeadline = $deadline - 8_000_000_000;
    $pdo = DB::connection('mariadb')->getPdo();
    $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cache_locks' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
    expect($engine)->toBe('InnoDB');

    $observerSession = (int) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
    expect($observerSession)->toBeGreaterThan(0);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $pdo->exec('SET SESSION lock_wait_timeout = 5');
    $lockSql = 'SELECT `key`, owner, expiration FROM cache_locks WHERE `key` = ? FOR UPDATE';
    $workers = [];
    $fixture = new ConcurrencyFixture($pdo, ConcurrencyEnvironment::FIXTURE_MARKER);
    $fixture->record();

    try {
        $fixture->commit();
        $workers[] = $holder = ConcurrencyWorker::rowLock('rollback-holder', $fixture->key, $fixture->owner);
        $holder->start();
        $ready = $holder->await('ready', 10, $protocolDeadline);
        expect($ready['role'] ?? null)->toBe('rollback-holder');
        expect($ready['pid'] ?? null)->toBeInt()->toBeGreaterThan(0);
        expect($ready['session'] ?? null)->toBeInt()->toBeGreaterThan(0);
        expect($ready['session'])->not->toBe($observerSession);

        $holder->send('acquire');
        expect($holder->await('dirty_locked', 5, $protocolDeadline))->toBe([
            'event' => 'dirty_locked', 'expiration' => $fixture->expiration + 1,
        ]);

        // The metadata wait limit exceeds this budget. A metadata timeout cannot count as contention.
        $probeDeadline = min($protocolDeadline, hrtime(true) + 4_000_000_000);
        $probe = $pdo->prepare($lockSql);
        expect($pdo->beginTransaction())->toBeTrue();
        try {
            $lockError = null;
            try {
                $probe->execute([$fixture->key]);
            } catch (PDOException $exception) {
                $lockError = (int) ($exception->errorInfo[1] ?? 0);
                if ($lockError !== 1205) {
                    throw $exception;
                }
            }
            expect($lockError)->toBe(1205);
            expect(hrtime(true))->toBeLessThan($probeDeadline);
        } finally {
            unset($probe);
            if ($pdo->inTransaction()) {
                expect($pdo->rollBack())->toBeTrue();
            }
        }

        $holder->send('confirm_held');
        $holder->await('still_holding', 3, $protocolDeadline);
        $holder->killAndReap($ready['pid'], min($protocolDeadline, hrtime(true) + 3_000_000_000));

        $probeDeadline = min($protocolDeadline, hrtime(true) + 4_000_000_000);
        $lock = $pdo->prepare($lockSql);
        expect($pdo->beginTransaction())->toBeTrue();
        try {
            expect($lock->execute([$fixture->key]))->toBeTrue();
            expect($lock->fetch(PDO::FETCH_ASSOC))->toBe([
                'key' => $fixture->key, 'owner' => $fixture->owner, 'expiration' => $fixture->expiration,
            ]);
            expect(hrtime(true))->toBeLessThan($probeDeadline);
        } finally {
            $lock->closeCursor();
            expect($pdo->rollBack())->toBeTrue();
        }
    } finally {
        $shutdown = ConcurrencyWorker::shutdown($workers, min($deadline, $protocolDeadline + 3_000_000_000));
        $fixture->cleanup($shutdown['reaped'], $deadline);
    }
});
