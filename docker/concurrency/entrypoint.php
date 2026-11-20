<?php

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Tests\Support\ConcurrencyEnvironment;

define('CONCURRENCY_LIBRARY_ONLY', true);
require '/var/www/tests/Support/ConcurrencyEnvironment.php';

function runConcurrencySuite(): int
{
    $process = new Process([
        PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'zend.exception_ignore_args=1',
        '/var/www/vendor/bin/pest', '--configuration=/var/www/phpunit.concurrency.xml', '--testsuite=Concurrency',
    ], '/var/www', timeout: 65);
    $process->disableOutput();

    try {
        $status = $process->run() === 0 ? 0 : 10;
    } catch (ProcessTimedOutException) {
        $status = 11;
    } catch (Throwable) {
        $status = 12;
    }

    $path = ConcurrencyEnvironment::FIXTURE_MARKER;
    if ($status === 0 && file_exists($path)) {
        $status = 10;
    }
    fwrite(STDOUT, match ($status) {
        0 => "CONCURRENCY_TEST_PASSED\n",
        10 => "CONCURRENCY_TEST_FAILED\n",
        11 => "CONCURRENCY_TEST_TIMEOUT\n",
        12 => "CONCURRENCY_TEST_INTERRUPTED\n",
    });
    if ($status !== 0 && is_file($path)) {
        $fixture = file_get_contents($path, length: 88);
        if (is_string($fixture) && preg_match('/\Aconcurrency:row-lock:[0-9a-f]{32} [0-9a-f]{32}\n\z/', $fixture) === 1) {
            fwrite(STDOUT, 'FIXTURE '.$fixture);
        }
    }

    return $status;
}

try {
    if ($argc !== 2 || ! in_array($argv[1], ['verify', 'migrate', 'test'], true)) {
        throw new RuntimeException('Unsupported runner command.');
    }

    $app = ConcurrencyEnvironment::application();

    if ($argv[1] === 'migrate') {
        // Never invoke an unguarded artisan subprocess or emit query diagnostics.
        $status = $app->make(Kernel::class)->call('migrate', [
            '--database' => 'mariadb',
            '--no-interaction' => true,
        ], new BufferedOutput);

        if ($status !== 0) {
            throw new RuntimeException('Migration failed.');
        }

        ConcurrencyEnvironment::verifySchema(required: true);
        fwrite(STDOUT, "Isolated migrations and schema checks passed.\n");
    } elseif ($argv[1] === 'test') {
        exit(runConcurrencySuite());
    } else {
        $identity = ConcurrencyEnvironment::verifyDatabase();
        ConcurrencyEnvironment::verifySchema();
        fwrite(STDOUT, 'Verified '.$identity['version'].'; '.$identity['db'].'; '.$identity['account'].'; InnoDB. PHP '.PHP_VERSION."\n");
        fwrite(STDOUT, 'Isolation: '.$identity['isolation_level'].'; SQL mode: '.$identity['sql_mode']."\n");
    }
} catch (Throwable) {
    // PDO, Laravel, and SHOW GRANTS errors can contain passwords or password hashes.
    fwrite(STDERR, "Concurrency runner refused or failed; diagnostics suppressed to protect credentials.\n");
    exit(1);
}
