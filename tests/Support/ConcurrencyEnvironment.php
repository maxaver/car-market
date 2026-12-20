<?php

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;
use Throwable;

/** Shared bootstrap for the CLI runner and independent PHP workers. */
final class ConcurrencyEnvironment
{
    public const string FIXTURE_MARKER = '/tmp/concurrency-row-lock-fixture';

    private const string DATABASE = 'car_market_concurrency';

    /** @var array<string, string> */
    private static array $environment = [];

    public static function initialize(): void
    {
        self::check(PHP_SAPI === 'cli' && getcwd() === '/var/www', 'Use the isolated CLI runner.');
        self::check(getenv('CONCURRENCY_RUNNER') === '1', 'Missing runner marker.');
        self::check(! file_exists('/run/secrets/root_password'), 'Runner must not receive root credentials.');
        self::check(! file_exists('/var/www/.env') && ! file_exists('/var/www/.env.testing'), 'Source environment files are forbidden.');

        $password = trim((string) file_get_contents('/run/secrets/test_password'));
        $key = trim((string) file_get_contents('/run/secrets/app_key'));
        self::check(preg_match('/\A[0-9a-f]{64}\z/', $password) === 1, 'Invalid generated test password.');
        self::check(str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32, 'Invalid disposable application key.');

        self::$environment = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_KEY' => $key,
            'APP_URL' => 'http://localhost',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'APP_CONFIG_CACHE' => '/var/www/bootstrap/cache/config.php',
            'APP_SERVICES_CACHE' => '/var/www/bootstrap/cache/services.php',
            'APP_PACKAGES_CACHE' => '/var/www/bootstrap/cache/packages.php',
            'APP_ROUTES_CACHE' => '/var/www/bootstrap/cache/routes.php',
            'APP_EVENTS_CACHE' => '/var/www/bootstrap/cache/events.php',
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => 'concurrency-db',
            'DB_PORT' => '3306',
            'DB_DATABASE' => self::DATABASE,
            'DB_USERNAME' => 'cm_concurrency',
            'DB_PASSWORD' => $password,
            'DB_URL' => '',
            'DB_SOCKET' => '',
            'DB_CHARSET' => 'utf8mb4',
            'DB_COLLATION' => 'utf8mb4_unicode_ci',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'QUEUE_FAILED_DRIVER' => '"null"',
            'BROADCAST_CONNECTION' => 'null',
            'FILESYSTEM_DISK' => 'local',
            'LOG_CHANNEL' => '"null"',
            'BCRYPT_ROUNDS' => '4',
        ];

        // Workers may inherit the exact guarded settings, never alternate settings.
        foreach (getenv() as $name => $value) {
            $sensitive = preg_match('/\A(?:DB_|DATABASE_|MYSQL_|MARIADB_|APP_|CACHE_|SESSION_|MAIL_|QUEUE_|BROADCAST_|REDIS_|AWS_|FILESYSTEM_|LOG_|COMPOSE_|DOCKER_|CONCURRENCY_)/', $name) === 1;
            if ($sensitive && $name !== 'CONCURRENCY_RUNNER') {
                self::check(array_key_exists($name, self::$environment) && self::$environment[$name] === $value, 'Unexpected inherited configuration: '.$name);
            }
            self::check(! in_array($name, ['PHPRC', 'PHP_INI_SCAN_DIR'], true), 'PHP configuration overrides are forbidden.');
        }

        foreach (self::$environment as $name => $value) {
            putenv($name.'='.$value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'framework/testing', 'logs'] as $directory) {
            $path = '/var/www/storage/'.$directory;
            self::check(is_dir($path) || mkdir($path, 0700, true), 'Cannot initialize container-local storage.');
        }
        self::check(is_dir('/tmp/concurrency-environment') || mkdir('/tmp/concurrency-environment', 0700), 'Cannot initialize test environment directory.');
        self::check(file_put_contents('/tmp/concurrency-environment/testing.env', "APP_ENV=testing\n") !== false, 'Cannot initialize test environment file.');
        self::check(! file_exists(self::$environment['APP_CONFIG_CACHE']), 'Cached Laravel configuration is forbidden.');
    }

    public static function application(): Application
    {
        self::initialize();
        require_once '/var/www/vendor/autoload.php';

        /** @var Application $app */
        $app = require '/var/www/bootstrap/app.php';
        $app->useEnvironmentPath('/tmp/concurrency-environment');
        $app->loadEnvironmentFrom('testing.env');
        $app->useStoragePath('/var/www/storage');
        $app->beforeBootstrapping(LoadConfiguration::class, function () use ($app): void {
            self::check(! $app->configurationIsCached(), 'Cached Laravel configuration is forbidden.');
        });
        $app->afterBootstrapping(LoadConfiguration::class, function () use ($app): void {
            self::validateConfiguration($app);
            // This executes before RegisterProviders, including provider register().
            self::verifyDatabase();
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private static function validateConfiguration(Application $app): void
    {
        $config = $app->make('config');
        self::check($config->get('app.env') === 'testing' && $config->get('app.key') === self::$environment['APP_KEY'], 'Unsafe application configuration.');
        self::check($config->get('database.default') === 'mariadb', 'Unsafe default database connection.');
        $connection = $config->get('database.connections.mariadb');
        self::check(is_array($connection), 'Missing MariaDB connection.');
        foreach ([
            'driver' => 'mariadb', 'host' => 'concurrency-db', 'port' => '3306',
            'database' => self::DATABASE, 'username' => 'cm_concurrency',
            'password' => self::$environment['DB_PASSWORD'], 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => '',
        ] as $name => $expected) {
            self::check(($connection[$name] ?? null) === $expected, 'Unsafe database setting: '.$name);
        }
        foreach (['url', 'unix_socket', 'read', 'write', 'options', 'sticky'] as $name) {
            self::check(empty($connection[$name]), 'Unsafe connection override: '.$name);
        }
        self::check(empty($connection['engine']) || $connection['engine'] === 'InnoDB', 'Unsafe storage engine.');
        foreach (['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync', 'queue.failed.driver' => 'null', 'logging.default' => 'null', 'filesystems.default' => 'local'] as $name => $expected) {
            self::check($config->get($name) === $expected, 'Unsafe testing service: '.$name);
        }
        self::check($app->storagePath() === '/var/www/storage', 'Unsafe runtime storage path.');

        // Remove unused fallback connections before any application providers run.
        $connection['engine'] = 'InnoDB';
        $config->set('database.connections', ['mariadb' => $connection]);
        $config->set('database.redis', []);
    }

    private static function connection(): PDO
    {
        self::check(self::$environment !== [], 'Environment has not been guarded.');

        return new PDO(
            'mysql:host=concurrency-db;port=3306;dbname='.self::DATABASE.';charset=utf8mb4',
            'cm_concurrency',
            self::$environment['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
    }

    /** @return array<string, mixed> */
    public static function verifyDatabase(): array
    {
        $pdo = self::connection();
        $identity = $pdo->query('SELECT VERSION() AS version, DATABASE() AS db, USER() AS login, CURRENT_USER() AS account, @@hostname AS hostname, @@default_storage_engine AS engine, @@tx_isolation AS isolation_level, @@sql_mode AS sql_mode')->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($identity), 'Cannot read database identity.');
        self::check(str_starts_with($identity['version'], '10.8.3-MariaDB'), 'Unexpected MariaDB version.');
        self::check($identity['db'] === self::DATABASE, 'Unexpected database name.');
        self::check(str_starts_with($identity['login'], 'cm_concurrency@') && $identity['account'] === 'cm_concurrency@%', 'Unexpected authenticated user.');
        self::check($identity['hostname'] === 'cm-concurrency-db', 'Unexpected database container identity.');
        self::check(strcasecmp($identity['engine'], 'InnoDB') === 0, 'InnoDB must be the default engine.');

        // At database scope, an unescaped underscore is a wildcard even inside backticks.
        $literalPattern = str_replace('_', '\\_', self::DATABASE);
        $expectedGrant = 'GRANT ALL PRIVILEGES ON `'.$literalPattern.'`.* TO `cm_concurrency`@`%`';
        $schemaGrant = false;
        foreach ($pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            self::check(! str_contains($grant, 'WITH GRANT OPTION'), 'Grant delegation is forbidden.');
            $usage = preg_match('/\AGRANT USAGE ON \*\.\* TO `cm_concurrency`@`%`(?: IDENTIFIED BY PASSWORD \'[^\']*\')?\z/', $grant) === 1;
            $schema = $grant === $expectedGrant;
            self::check($usage || $schema, 'Unexpected database privileges.');
            $schemaGrant = $schemaGrant || $schema;
        }
        self::check($schemaGrant, 'Missing dedicated database grant.');
        $engines = $pdo->query('SHOW ENGINES')->fetchAll(PDO::FETCH_ASSOC);
        self::check(count(array_filter($engines, fn (array $engine): bool => strcasecmp($engine['Engine'], 'InnoDB') === 0 && in_array($engine['Support'], ['YES', 'DEFAULT'], true))) === 1, 'InnoDB is unavailable.');

        return $identity;
    }

    public static function verifySchema(bool $required = false): void
    {
        self::verifyDatabase();
        $pdo = self::connection();
        $tables = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'car_market_concurrency' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($tables === [] && ! $required) {
            return;
        }
        foreach ($tables as $engine) {
            self::check(strcasecmp((string) $engine, 'InnoDB') === 0, 'Application tables must use InnoDB.');
        }
        foreach (['migrations', 'users', 'cars', 'offers'] as $table) {
            self::check(isset($tables[$table]), 'Required table missing: '.$table);
        }
        $applied = $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        foreach (glob('/var/www/database/migrations/*.php') ?: [] as $migration) {
            self::check(in_array(basename($migration, '.php'), $applied, true), 'Schema has pending migrations.');
        }
        $indexes = $pdo->query("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = 'car_market_concurrency' AND TABLE_NAME = 'offers' AND NON_UNIQUE = 0 GROUP BY INDEX_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
        self::check(($indexes['offers_car_bidder_slot_unique'] ?? null) === 'car_id,bidder_id,offer_uniqueness_slot', 'Missing unique offer constraint.');
        $slot = $pdo->query("SELECT DATA_TYPE, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'car_market_concurrency' AND TABLE_NAME = 'offers' AND COLUMN_NAME = 'offer_uniqueness_slot'")->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($slot), 'Missing offer uniqueness slot.');
        $expression = strtolower((string) preg_replace('/[\\s`()]/', '', (string) $slot['GENERATION_EXPRESSION']));
        self::check(strtolower((string) $slot['DATA_TYPE']) === 'int' && $slot['IS_NULLABLE'] === 'YES'
            && str_contains(strtolower((string) $slot['EXTRA']), 'virtual generated')
            && $expression === 'casewheninvalidated_atisnullthen1elsenullend', 'Unexpected offer uniqueness slot.');
        $invalidation = $pdo->query("SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'car_market_concurrency' AND TABLE_NAME = 'offers' AND COLUMN_NAME = 'invalidated_at'")->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($invalidation) && strtolower((string) $invalidation['DATA_TYPE']) === 'timestamp' && $invalidation['IS_NULLABLE'] === 'YES', 'Unexpected offer invalidation timestamp.');
        $references = $pdo->query("SELECT COLUMN_NAME, CONCAT(REFERENCED_TABLE_NAME, '.', REFERENCED_COLUMN_NAME) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = 'car_market_concurrency' AND TABLE_NAME = 'offers' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_KEY_PAIR);
        self::check(($references['car_id'] ?? null) === 'cars.id' && ($references['bidder_id'] ?? null) === 'users.id', 'Missing offer foreign keys.');

    }

    private static function check(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException($message);
        }
    }
}

// PHPUnit checks the schema before running tests. The TestCase boots Laravel
// during setup so Laravel's exception handlers stay within the test lifecycle.
if (! defined('CONCURRENCY_LIBRARY_ONLY')) {
    try {
        ConcurrencyEnvironment::initialize();
        ConcurrencyEnvironment::verifySchema(required: true);
    } catch (Throwable) {
        fwrite(STDERR, "Concurrency bootstrap refused; database operation blocked.\n");
        exit(1);
    }
}
