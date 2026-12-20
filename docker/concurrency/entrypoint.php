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
    $output = '';
    $overflow = false;
    $phpunitExit = null;
    $origin = 'ORCHESTRATION';
    try {
        $phpunitExit = $process->run(function (string $type, string $bytes) use (&$output, &$overflow): void {
            if (! $overflow) {
                if (strlen($output) + strlen($bytes) > 1_000_000) {
                    $overflow = true;
                } else {
                    $output .= $bytes;
                }
            }
        });
        $status = $phpunitExit === 0 ? 0 : 10;
        $origin = $phpunitExit === 0 ? 'POSTPROCESS' : 'PHPUNIT';
    } catch (ProcessTimedOutException) {
        $status = 11;
        $origin = 'TIMEOUT';
    } catch (Throwable) {
        $status = 12;
    }

    $path = ConcurrencyEnvironment::FIXTURE_MARKER;
    if ($status === 0 && file_exists($path)) {
        $status = 10;
    }
    $counts = null;
    $plans = [];
    if ($status === 0) {
        // Only numeric summary data may leave the isolated runner; raw output can contain credentials.
        if ($overflow) {
            $status = 10;
        } else {
            $plain = preg_replace('/\x1b\[[0-9;]*m/', '', $output);
            if (! is_string($plain) || ! preg_match('/Tests:\s+(\d+) passed\s+\((\d+) assertions\)/', $plain, $matches)) {
                $status = 10;
            } else {
                $counts = [(int) $matches[1], (int) $matches[2]];
            }
        }
        $planFile = '/tmp/car-market-stage34-plans.txt';
        $planText = is_file($planFile) ? file_get_contents($planFile, length: 8193) : false;
        if (! is_string($planText) || strlen($planText) > 8192 || $planText === '') {
            $status = 10;
        } else {
            $plans = explode("\n", rtrim($planText, "\n"));
            if (count($plans) > 32) {
                $status = 10;
            }
            foreach ($plans as $plan) {
                if (! preg_match('/\APLAN (?:CATALOGUE|CATALOGUE_PRICE|SELLER_COUNTS|OFFER_LOOKUP|OFFER_OUTSTANDING|OFFER_ACCEPT|IMAGE_REFERENCE) (?:ALL|index|range|ref|eq_ref|const|system|index_merge|unique_subquery|index_subquery|fulltext|NONE) (?:NONE|PRIMARY|cars_[A-Za-z0-9_]+|offers_[A-Za-z0-9_]+|car_images_[A-Za-z0-9_]+) [0-9]{1,9} [01]\z/', $plan)) {
                    $status = 10;
                }
            }
        }
    }
    fwrite(STDOUT, match ($status) {
        0 => "CONCURRENCY_TEST_PASSED\n",
        10 => "CONCURRENCY_TEST_FAILED\n",
        11 => "CONCURRENCY_TEST_TIMEOUT\n",
        12 => "CONCURRENCY_TEST_INTERRUPTED\n",
    });
    if ($status === 0 && $counts !== null) {
        fwrite(STDOUT, "COUNTS {$counts[0]} {$counts[1]}\n");
        foreach ($plans as $plan) {
            fwrite(STDOUT, $plan."\n");
        }
    }
    if ($status !== 0 && is_file($path)) {
        $fixture = file_get_contents($path, length: 88);
        if (is_string($fixture) && preg_match('/\Aconcurrency:row-lock:[0-9a-f]{32} [0-9a-f]{32}\n\z/', $fixture) === 1) {
            fwrite(STDOUT, 'FIXTURE '.$fixture);
        }
    }
    if ($status === 10) {
        fwrite(STDOUT, 'ORIGIN '.$origin.' '.($phpunitExit === null ? 'NONE' : (string) $phpunitExit)."\n");
        // A fixed-path syntax probe emits only fixed classifications, never raw PHP output.
        $lint = new Process([PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0', '-l', '/var/www/tests/Concurrency/Stage34MariaDbRaceTest.php'], '/var/www', timeout: 5);
        try {
            $lintExit = $lint->run();
            $lintOutput = $lint->getOutput().$lint->getErrorOutput();
            $lintKind = $lintExit === 0 ? 'OK' : (str_contains($lintOutput, 'because the name is already in use') ? 'DUPLICATE_IMPORT' : 'OTHER_ERROR');
            fwrite(STDOUT, "LINT RACE {$lintKind} {$lintExit}\n");
        } catch (Throwable) {
            fwrite(STDOUT, "LINT RACE PROBE_ERROR NONE\n");
        }
        $plain = preg_replace('/\x1b\[[0-9;]*m/', '', $output);
        $kind = 'OTHER';
        foreach (['RACE' => 'Stage34MariaDbRaceTest', 'SCHEMA' => 'Stage34MariaDbSchemaTest', 'PLAN' => 'Stage34MariaDbPlanTest'] as $label => $class) {
            if (is_string($plain) && str_contains($plain, $class)) {
                $kind = $label;
                break;
            }
        }
        $phase = is_file('/tmp/car-market-stage34-delete-phase') ? file_get_contents('/tmp/car-market-stage34-delete-phase', length: 16) : false;
        if (! in_array($phase, ['START', 'READY', 'COMMITTED', 'KILLED', 'DONE'], true)) {
            $phase = 'NONE';
        }
        fwrite(STDOUT, "DIAG {$kind} {$phase}\n");
        foreach (['PHP_FATAL' => 'Fatal error', 'PHP_PARSE' => 'Parse error', 'PHP_ERROR' => 'Error:', 'PHP_WARNING' => 'Warning:', 'TEST_FAIL' => 'FAIL', 'TEST_ERROR' => 'ERRORS!', 'TEST_SUMMARY' => 'Tests:', 'BOOTSTRAP' => 'bootstrap', 'OVERFLOW' => null] as $label => $needle) {
            if (($needle !== null && str_contains($output, $needle)) || ($label === 'OVERFLOW' && $overflow)) {
                fwrite(STDOUT, "SIGNAL {$label}\n");
            }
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
