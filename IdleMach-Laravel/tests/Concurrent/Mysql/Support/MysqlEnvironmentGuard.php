<?php

declare(strict_types=1);

namespace Tests\Concurrent\Mysql\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guards every MySQL-only worker/test before it is allowed to touch application data.
 *
 * Values are captured from the original process environment ($_SERVER) by the
 * MySQL PHPUnit bootstrap. PHPUnit XML <env force="true"> overrides getenv()/$_ENV
 * but does not replace original $_SERVER process values; requiring $_SERVER here
 * prevents XML-only or .env-fallback configuration from being accepted.
 *
 * PowerShell 5.1 compatibility: setting $env:DB_URL='' removes the variable from the
 * child process, so an absent original DB_URL is accepted only when the MySQL
 * bootstrap/worker explicitly establishes a safe empty effective DB_URL before
 * Laravel loads configuration.
 */
final class MysqlEnvironmentGuard
{
    /** @var list<string> */
    private const REQUIRED = [
        'APP_ENV',
        'DB_CONNECTION',
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
    ];

    /** @var array<string, string> */
    private const EXPECTED = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => 'localhost',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'idlemach_phase5_test',
        'DB_USERNAME' => 'idlemach_tester',
    ];

    /** @var array<string, string|null>|null */
    private static ?array $capturedOriginalProcessEnvironment = null;

    private static bool $mysqlMode = false;

    private static bool $safeEmptyDbUrlEstablished = false;

    public static function markMysqlMode(): void
    {
        self::$mysqlMode = true;
    }

    public static function isMysqlMode(): bool
    {
        return self::$mysqlMode;
    }

    /**
     * Capture the original process environment once. Call this from the PHPUnit
     * MySQL bootstrap before relying on autoload/app boot side effects.
     *
     * @return array<string, string|null>
     */
    public static function captureOriginalProcessEnvironment(): array
    {
        if (self::$capturedOriginalProcessEnvironment !== null) {
            return self::$capturedOriginalProcessEnvironment;
        }

        self::$capturedOriginalProcessEnvironment = self::readOriginalProcessEnvironment();

        return self::$capturedOriginalProcessEnvironment;
    }

    /**
     * @return array<string, string|null>
     */
    public static function capturedOriginalProcessEnvironment(): array
    {
        if (self::$capturedOriginalProcessEnvironment === null) {
            return self::captureOriginalProcessEnvironment();
        }

        return self::$capturedOriginalProcessEnvironment;
    }

    /**
     * Called only by the MySQL PHPUnit bootstrap/worker after original process env
     * is captured. It normalizes missing/empty DB_URL to an explicit empty process
     * value so Laravel cannot fall back to .env DB_URL, while refusing to hide a
     * non-empty original DB_URL.
     *
     * This handles only DB_URL compatibility. All other required MySQL vars are
     * still enforced before DB-touching operations.
     */
    public static function applySafeMysqlPhpunitEnvironment(): void
    {
        $original = self::capturedOriginalProcessEnvironment();
        $dbUrl = $original['DB_URL'] ?? null;

        if ($dbUrl !== null && (! is_string($dbUrl) || $dbUrl !== '')) {
            throw new RuntimeException('DB_URL must be empty for isolated MySQL testing.');
        }

        // PowerShell 5.1 may omit DB_URL entirely when set to ''. Establish an
        // explicit empty process value so Laravel config('database.connections.mysql.url')
        // cannot inherit a .env URL.
        self::setProcessEnvironmentValue('DB_URL', '');
        self::$safeEmptyDbUrlEstablished = true;
    }

    /**
     * @return array<string, string|null>
     */
    public static function captureProcessEnvironment(): array
    {
        $captured = self::capturedOriginalProcessEnvironment();
        self::assertProcessEnvironment($captured, self::$safeEmptyDbUrlEstablished);

        return $captured;
    }

    /**
     * @param  array<string, string|null>  $environment
     */
    public static function assertProcessEnvironment(array $environment, ?bool $allowMissingDbUrl = null): void
    {
        $allowMissingDbUrl ??= self::$safeEmptyDbUrlEstablished;

        foreach (self::REQUIRED as $name) {
            if (! array_key_exists($name, $environment) || ! is_string($environment[$name]) || $environment[$name] === '') {
                throw new RuntimeException(sprintf(
                    'Missing required process environment variable %s. No .env fallback is permitted.',
                    $name
                ));
            }
        }

        foreach (self::EXPECTED as $name => $expected) {
            if (($environment[$name] ?? null) !== $expected) {
                throw new RuntimeException(sprintf('Unsafe process environment: %s has an unexpected value.', $name));
            }
        }

        $dbUrl = $environment['DB_URL'] ?? null;
        if ($dbUrl === null) {
            if (! $allowMissingDbUrl) {
                throw new RuntimeException('Missing required process environment variable DB_URL. Set it to an empty string.');
            }

            return;
        }

        if (! is_string($dbUrl) || $dbUrl !== '') {
            throw new RuntimeException('DB_URL must be empty for isolated MySQL testing.');
        }
    }

    /**
     * Must be called after the Laravel application has booted but before writes.
     *
     * @param  array<string, string|null>  $environment
     * @return array{connection_id: int, db_name: string, db_user: string}
     */
    public static function assertBootstrapped(array $environment): array
    {
        self::assertProcessEnvironment($environment);

        if (app()->environment() !== 'testing') {
            throw new RuntimeException('Application environment must be testing.');
        }

        if (app()->configurationIsCached()) {
            throw new RuntimeException('Cached Laravel configuration is not allowed for isolated MySQL testing.');
        }

        if (config('database.default') !== 'mysql') {
            throw new RuntimeException('Effective database connection must be mysql.');
        }

        $connection = config('database.connections.mysql');
        if (! is_array($connection)) {
            throw new RuntimeException('MySQL connection configuration is unavailable.');
        }

        $url = $connection['url'] ?? null;
        if ($url !== null && $url !== '') {
            throw new RuntimeException('Effective MySQL config mismatch for url.');
        }

        $expectedConfig = [
            'host' => $environment['DB_HOST'],
            'port' => $environment['DB_PORT'],
            'database' => $environment['DB_DATABASE'],
            'username' => $environment['DB_USERNAME'],
            'password' => $environment['DB_PASSWORD'],
        ];

        foreach ($expectedConfig as $key => $expected) {
            if (! array_key_exists($key, $connection) || (string) $connection[$key] !== (string) $expected) {
                throw new RuntimeException(sprintf('Effective MySQL config mismatch for %s.', $key));
            }
        }

        $row = DB::selectOne(
            'SELECT DATABASE() AS db_name, CURRENT_USER() AS db_user, CONNECTION_ID() AS connection_id'
        );

        if (! $row || $row->db_name !== $environment['DB_DATABASE']) {
            throw new RuntimeException('Connected database is not the isolated Phase 5 test database.');
        }

        if (! $row || $row->db_user !== 'idlemach_tester@localhost') {
            throw new RuntimeException('Connected MySQL user is not the restricted Phase 5 tester.');
        }

        return [
            'connection_id' => (int) $row->connection_id,
            'db_name' => (string) $row->db_name,
            'db_user' => (string) $row->db_user,
        ];
    }

    /**
     * @return array{connection_id: int, db_name: string, db_user: string}
     */
    public static function assertMysqlModeBootstrapped(): array
    {
        return self::assertBootstrapped(self::capturedOriginalProcessEnvironment());
    }

    /**
     * @return array<string, string|null>
     */
    private static function readOriginalProcessEnvironment(): array
    {
        $captured = [];

        foreach (self::REQUIRED as $name) {
            if (array_key_exists($name, $_SERVER)) {
                $value = $_SERVER[$name];
                $captured[$name] = is_string($value) ? $value : null;
            }
        }

        if (array_key_exists('DB_URL', $_SERVER)) {
            $value = $_SERVER['DB_URL'];
            $captured['DB_URL'] = is_string($value) ? $value : null;
        }

        return $captured;
    }

    private static function setProcessEnvironmentValue(string $name, string $value): void
    {
        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}