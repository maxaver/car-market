<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyEnvironment;
use Tests\Support\ConcurrencyFixture;
use Tests\Support\ConcurrencyWorker;

test('InnoDB blocks a competing row lock until the holder releases it', function () {
    $deadline = hrtime(true) + 50_000_000_000;
    $protocolDeadline = $deadline - 8_000_000_000;
    $pdo = DB::connection('mariadb')->getPdo();
    $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cache_locks' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
    expect($engine)->toBe('InnoDB');

    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $pdo->exec('SET SESSION lock_wait_timeout = 3');
    $workers = [];
    $fixture = new ConcurrencyFixture($pdo, ConcurrencyEnvironment::FIXTURE_MARKER);
    $fixture->record();

    try {
        $fixture->commit();

        $workers[] = $holder = ConcurrencyWorker::rowLock('holder', $fixture->key, $fixture->owner);
        $holder->start();
        $holderReady = $holder->await('ready', 10, $protocolDeadline);

        // The holder has finished all bootstrap writes before starting the contender.
        $workers[] = $contender = ConcurrencyWorker::rowLock('contender', $fixture->key, $fixture->owner);
        $contender->start();
        $contenderReady = $contender->await('ready', 10, $protocolDeadline, $holder);
        foreach (['holder' => $holderReady, 'contender' => $contenderReady] as $role => $ready) {
            expect($ready['role'] ?? null)->toBe($role);
            expect($ready['pid'] ?? null)->toBeInt()->toBeGreaterThan(0);
            expect($ready['session'] ?? null)->toBeInt()->toBeGreaterThan(0);
        }
        expect($holderReady['pid'])->not->toBe($contenderReady['pid']);
        expect($holderReady['session'])->not->toBe($contenderReady['session']);

        $holder->send('acquire');
        $holder->await('locked', 5, $protocolDeadline, $contender);
        $contender->send('contend');
        expect($contender->await('timed_out', 6, $protocolDeadline, $holder))->toBe(['event' => 'timed_out', 'code' => 1205]);

        $holder->send('confirm_held');
        $holder->await('still_holding', 3, $protocolDeadline, $contender);
        $holder->send('release');
        $holder->await('released', 3, $protocolDeadline, $contender);
        $contender->send('retry');
        $contender->await('acquired_after_release', 5, $protocolDeadline, $holder);
    } finally {
        $shutdown = ConcurrencyWorker::shutdown($workers, min($deadline, $protocolDeadline + 3_000_000_000));
        $fixture->cleanup($shutdown['reaped'], $deadline);
    }

    expect($shutdown['clean'])->toBeTrue();
});
