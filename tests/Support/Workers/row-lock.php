<?php

namespace Tests\Support\Workers;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Tests\Support\ConcurrencyEnvironment;
use Throwable;

function emit(string $event, array $fields = []): void
{
    fwrite(STDOUT, json_encode(['event' => $event] + $fields, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

function deadline(int $seconds): int
{
    return hrtime(true) + $seconds * 1_000_000_000;
}

function expectCommand(string $expected, int $deadline): void
{
    $line = '';
    while (($remaining = $deadline - hrtime(true)) > 0) {
        $read = [STDIN];
        $write = $except = null;
        $ready = stream_select($read, $write, $except, intdiv($remaining, 1_000_000_000), intdiv($remaining % 1_000_000_000, 1000));
        if ($ready === false) {
            break;
        }
        if ($ready === 0) {
            continue;
        }

        $line .= (string) fgets(STDIN, 129 - strlen($line));
        if (str_ends_with($line, "\n")) {
            if (json_decode($line, true, 4) === ['command' => $expected]) {
                return;
            }
            // This also handles early shutdown, which rolls back and exits nonzero.
            break;
        }
        if (strlen($line) >= 128 || feof(STDIN)) {
            break;
        }
    }

    throw new RuntimeException('Worker command missing, interrupted, or out of order.');
}

function assertFixture(PDOStatement $statement, string $key, string $owner): void
{
    if ($statement->fetch(PDO::FETCH_ASSOC) !== ['key' => $key, 'owner' => $owner] || $statement->fetch() !== false) {
        throw new RuntimeException('Locked row did not match the fixture.');
    }
    $statement->closeCursor();
}

function prepareLock(PDO $pdo): PDOStatement
{
    return $pdo->prepare('SELECT `key`, owner FROM cache_locks WHERE `key` = ? FOR UPDATE');
}

function assertHeldTransaction(PDO $pdo, int $session): void
{
    $state = $pdo->query('SELECT CONNECTION_ID() AS session_id, @@in_transaction AS active')->fetch(PDO::FETCH_ASSOC);
    if (! is_array($state) || (int) $state['session_id'] !== $session || (int) $state['active'] !== 1 || ! $pdo->inTransaction()) {
        throw new RuntimeException('Holder lost its original transaction.');
    }
}

function runHolder(PDO $pdo, string $key, string $owner, int $session): void
{
    expectCommand('acquire', deadline(20));
    $lock = prepareLock($pdo);
    $pdo->beginTransaction();
    $lock->execute([$key]);
    assertFixture($lock, $key, $owner);
    $holdDeadline = deadline(20);
    emit('locked');

    expectCommand('confirm_held', $holdDeadline);
    assertHeldTransaction($pdo, $session);
    emit('still_holding');

    expectCommand('release', $holdDeadline);
    $pdo->rollBack();
    emit('released');
}

function readLockedExpiration(PDOStatement $lock, string $key, string $owner): int
{
    if (! $lock->execute([$key])) {
        throw new RuntimeException('Could not lock the rollback fixture.');
    }
    $row = $lock->fetch(PDO::FETCH_ASSOC);
    $lock->closeCursor();
    if (! is_array($row) || $row['key'] !== $key || $row['owner'] !== $owner || ! is_int($row['expiration'])) {
        throw new RuntimeException('Locked row did not match the rollback fixture.');
    }

    return $row['expiration'];
}

function runRollbackHolder(PDO $pdo, string $key, string $owner, int $session): never
{
    expectCommand('acquire', deadline(20));
    $lock = $pdo->prepare('SELECT `key`, owner, expiration FROM cache_locks WHERE `key` = ? FOR UPDATE');
    if (! $pdo->beginTransaction()) {
        throw new RuntimeException('Could not open the rollback holder transaction.');
    }
    $changed = readLockedExpiration($lock, $key, $owner) + 1;
    assertHeldTransaction($pdo, $session);
    $update = $pdo->prepare('UPDATE cache_locks SET expiration = ? WHERE `key` = ? AND BINARY `key` = ? AND BINARY owner = ?');
    if (! $update->execute([$changed, $key, $key, $owner])
        || $update->rowCount() !== 1 || readLockedExpiration($lock, $key, $owner) !== $changed) {
        throw new RuntimeException('Could not verify the uncommitted expiration change.');
    }
    assertHeldTransaction($pdo, $session);
    $holdDeadline = deadline(20);
    emit('dirty_locked', ['expiration' => $changed]);

    expectCommand('confirm_held', $holdDeadline);
    if (readLockedExpiration($lock, $key, $owner) !== $changed) {
        throw new RuntimeException('Holder lost the uncommitted expiration change.');
    }
    assertHeldTransaction($pdo, $session);
    emit('still_holding');

    expectCommand('shutdown', $holdDeadline);
    throw new RuntimeException('Rollback holder received shutdown instead of forced termination.');
}

function runContender(PDO $pdo, string $key, string $owner): void
{
    expectCommand('contend', deadline(20));
    $lock = prepareLock($pdo);
    $pdo->beginTransaction();
    $timedOut = false;
    try {
        $lock->execute([$key]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) !== 1205) {
            throw $exception;
        }
        $timedOut = true;
    }
    if (! $timedOut) {
        throw new RuntimeException('Contender acquired the row before release.');
    }
    $pdo->rollBack();
    emit('timed_out', ['code' => 1205]);

    expectCommand('retry', deadline(20));
    $lock = prepareLock($pdo);
    $pdo->beginTransaction();
    $lock->execute([$key]);
    assertFixture($lock, $key, $owner);
    $pdo->rollBack();
    emit('acquired_after_release');
}

try {
    if ($argc !== 4 || ! in_array($argv[1], ['holder', 'contender', 'rollback-holder'], true)
        || preg_match('/\Aconcurrency:row-lock:[0-9a-f]{32}\z/', $argv[2]) !== 1
        || preg_match('/\A[0-9a-f]{32}\z/', $argv[3]) !== 1) {
        throw new RuntimeException('Invalid worker arguments.');
    }
    [, $role, $key, $owner] = $argv;

    define('CONCURRENCY_LIBRARY_ONLY', true);
    require dirname(__DIR__).'/ConcurrencyEnvironment.php';
    $app = ConcurrencyEnvironment::application();
    ConcurrencyEnvironment::verifySchema(required: true);

    $connection = $app->make('db')->connection('mariadb');
    $pdo = $connection->getPdo();
    try {
        if ($pdo->getAttribute(PDO::ATTR_PERSISTENT) || ! stream_set_blocking(STDIN, false)) {
            throw new RuntimeException('Worker requires a nonpersistent connection and nonblocking input.');
        }
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 2');
        $pdo->exec('SET SESSION lock_wait_timeout = 15');
        $session = (int) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
        emit('ready', ['role' => $role, 'pid' => getmypid(), 'session' => $session]);

        match ($role) {
            'holder' => runHolder($pdo, $key, $owner, $session),
            'contender' => runContender($pdo, $key, $owner),
            'rollback-holder' => runRollbackHolder($pdo, $key, $owner, $session),
        };
        // The released holder still needs to allow the contender's retry and shutdown.
        expectCommand('shutdown', deadline(10));
    } finally {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } finally {
            unset($pdo);
            $connection->disconnect();
        }
    }
    emit('stopped');
} catch (PDOException $exception) {
    emit('failed', ['reason' => (int) ($exception->errorInfo[1] ?? 0) === 1213 ? 'deadlock' : 'database']);
    exit(1);
} catch (Throwable) {
    emit('failed', ['reason' => 'protocol_or_fixture']);
    exit(1);
}
