<?php

declare(strict_types=1);

namespace Windwalker\Core\Testing\Database;

use Windwalker\Core\Application\PathResolver;
use Windwalker\Core\Migration\MigrationService;
use Windwalker\Core\Seed\SeedService;
use Windwalker\Core\Testing\TestAppRegistry;
use Windwalker\Database\DatabaseAdapter;
use Windwalker\Database\Platform\AbstractPlatform;
use Windwalker\DI\Attributes\Service;

#[Service]
class TestDatabaseFixtures
{
    public static array $dbInitialized = [];

    /**
     * Pass a complete DSN, or omit it to use the provider's default.
     */
    public static function initialize(#[\SensitiveParameter] ?string $dsn = null): void
    {
        $effectiveDsn = $dsn ?? static::getDatabaseFactory()->getDefaultDsn();
        $key = $effectiveDsn === null ? TestDatabaseServiceFactory::DEFAULT_NAME : hash('sha256', $effectiveDsn);

        if (static::$dbInitialized[$key] ?? false) {
            return;
        }

        static::reset($dsn);
        static::$dbInitialized[$key] = true;
    }

    public static function reset(#[\SensitiveParameter] ?string $dsn = null): void
    {
        $db = static::getDatabase($dsn);
        $options = $db->driver->options;

        if ($db->getPlatform()->getName() === AbstractPlatform::SQLITE) {
            $host = $options->host === 'localhost' ? null : $options->host;
            $pdoDsn = $options->dsn ?? ('sqlite:' . ($host ?? $options->file ?? $options->dbname ?? ':memory:'));

            $sqliteFile = $pdoDsn === 'sqlite::memory:' ? null : substr($pdoDsn, strlen('sqlite:'));

            if ($sqliteFile !== null) {
                static::assertDisposableSqliteFile($sqliteFile);
            }

            $db->driver->releaseKeptConnection();
            $db->disconnect();
            $db->getSchemaManager()->cacheReset();

            if ($sqliteFile !== null) {
                static::deleteSqliteFile($sqliteFile);
            }

            return;
        }

        $dbname = $db->driver->options->dbname;

        $db->driver->disconnectAll();
        $db->driver->options->dbname = null;

        $schemaManager = $db->getSchemaManager($dbname);
        $schemaManager->drop();
        $schemaManager->create();

        $db->driver->options->dbname = $dbname;

        // `USE <dbname>` is MySQL-specific raw SQL and is not supported by
        // other drivers (e.g. SQLite has no server-side schema switching).
        // Skip it for non-MySQL platforms so this reset logic does not break
        // if the test DSN ever points to a different driver.
        if ($db->getPlatform()->getName() === AbstractPlatform::MYSQL) {
            $db->execute('USE ' . $dbname);
        }
    }

    /**
     * Only SQLite files whose name contains "test" may be deleted, so a developer's real database is never wiped.
     */
    protected static function assertDisposableSqliteFile(string $file): void
    {
        if (!str_contains(strtolower(pathinfo($file, PATHINFO_FILENAME)), 'test')) {
            throw new \InvalidArgumentException(
                "Resetting SQLite file databases requires a file name containing \"test\": $file"
            );
        }
    }

    protected static function deleteSqliteFile(string $file): void
    {
        foreach ([$file, $file . '-journal', $file . '-wal', $file . '-shm'] as $path) {
            if (is_file($path) && !unlink($path)) {
                throw new \RuntimeException("Unable to delete SQLite test database file: $path");
            }
        }
    }

    protected static function getDatabaseFactory(): TestDatabaseServiceFactory
    {
        return TestAppRegistry::instance()::$ctx->retrieve(TestDatabaseServiceFactory::class);
    }

    protected static function getDatabase(#[\SensitiveParameter] ?string $dsn): DatabaseAdapter
    {
        return static::getDatabaseFactory()->getByDsn($dsn);
    }

    public static function createMigrationRunner(#[\SensitiveParameter] ?string $dsn = null): MigrationService
    {
        return TestAppRegistry::instance()::$ctx->make(
            MigrationService::class,
            [
                'db' => static::getDatabase($dsn),
            ],
        );
    }

    public static function migrate(#[\SensitiveParameter] ?string $dsn = null, string|bool $log = false): int
    {
        $pathResolver = TestAppRegistry::instance()::$ctx->retrieve(PathResolver::class);

        // Logging
        $logName = static::getDatabaseFactory()->getDsnName($dsn);

        $logFile = null;

        if ($log) {
            if ($log === true) {
                $logFile = $pathResolver->resolve('@temp') . "/db/test-mig-{$logName}.sql";
            } else {
                $logFile = $log;
            }
        }

        // Do migrate
        return static::createMigrationRunner($dsn)
            ->migrate(
                $pathResolver->resolve('@migrations'),
                null,
                $logFile,
            );
    }

    public static function createSeedRunner(#[\SensitiveParameter] ?string $dsn = null): SeedService
    {
        return TestAppRegistry::instance()::$ctx->make(
            SeedService::class,
            [
                'db' => static::getDatabase($dsn),
            ],
        );
    }

    public static function seeding(#[\SensitiveParameter] ?string $dsn = null): int
    {
        return static::createSeedRunner($dsn)
            ->import(
                TestAppRegistry::instance()::$ctx->retrieve(PathResolver::class)->resolve('@seeders'),
            );
    }

    public static function resetAndMigrate(#[\SensitiveParameter] ?string $dsn = null, string|bool $log = false): void
    {
        static::reset($dsn);
        static::migrate($dsn, $log);
    }
}
