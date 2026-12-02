<?php

declare(strict_types=1);

namespace Windwalker\Core\Testing\Traits;

use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use Windwalker\Core\Attributes\Test\AutoMigrate;
use Windwalker\Core\Testing\AbstractTestApp;
use Windwalker\Core\Testing\Database\TestDatabaseFixtures;
use Windwalker\Core\Testing\Database\TestDatabaseServiceFactory;
use Windwalker\Database\DatabaseAdapter;
use Windwalker\ORM\ORM;
use Windwalker\Utilities\Attributes\AttributesAccessor;

/**
 * Provides a real-DB ORM instance and common helpers for test cases.
 *
 * Requires the consuming test suite to have a {@see AbstractTestApp}
 * subclass bootstrapped as `AbstractTestApp::$instance` (see that class's
 * docblock and `tests/TestApp.php` / `tests/bootstrap.app.php` in this
 * package for the reference setup). Lifecycle hooks use PHPUnit attributes
 * so they compose safely with any setUpBeforeClass / setUp the consuming
 * test class defines:
 *   - #[BeforeClass] bootOrm()        — runs before setUpBeforeClass()
 *   - #[Before]      truncateBeforeTest() — runs before setUp()
 */
trait DatabaseTestTrait
{
    use ServiceAwareTestTrait;

    protected static DatabaseAdapter $db;

    protected static ORM $orm;

    protected static function getDbDsn(): ?string
    {
        return static::retrieve(TestDatabaseServiceFactory::class)->getDefaultDsn()
            ?? env('WINDWALKER_TEST_DB_DSN');
    }

    /**
     * Resolve the ORM from the test container and call createTables().
     * Runs before the test class's own setUpBeforeClass().
     */
    #[BeforeClass(100)]
    public static function bootDb(): void
    {
        $dsn = static::getDbDsn();

        if ($dsn === null || trim($dsn) === '') {
            self::markTestSkipped('No test database DSN is configured.');
        }

        TestDatabaseFixtures::initialize($dsn);

        if (AttributesAccessor::getFirstAttribute(static::class, AutoMigrate::class)) {
            static::runMigrations($dsn);
        }

        $db = static::retrieve(TestDatabaseServiceFactory::class)->getByDsn($dsn);

        static::$db = $db;
        static::$orm = $db->orm();

        static::prepareTablesBeforeClass();
    }

    /**
     * Truncate relevant tables before every test.
     * Runs before the test class's own setUp().
     */
    #[Before(100)]
    public function prepareDatabaseBeforeTest(): void
    {
        $ref = new \ReflectionMethod($this, $this->name());

        if (AttributesAccessor::getFirstAttribute($ref, AutoMigrate::class)) {
            static::runMigrations(static::getDbDsn());
        } else {
            $this->clearTables();
        }

        $this->prepareFixtures();
    }

    #[AfterClass(100)]
    public static function releaseDatabase(): void
    {
        if (!isset(static::$orm)) {
            return;
        }

        static::$orm->db->getDriver()->releaseKeptConnection();
        static::$orm->db->disconnect();
    }

    /**
     * Override in the test class to create tables (usually a no-op when
     * migrations handle the schema).
     */
    protected static function prepareTablesBeforeClass(): void {}

    /**
     * Override in the test class to truncate the tables it owns.
     */
    protected function clearTables(): void {}

    /**
     * Override in the test class to prepare fixtures.
     */
    protected function prepareFixtures(): void {}

    public static function truncateTables(...$tables): void
    {
        foreach ($tables as $table) {
            static::$orm->db->getTableManager($table)->truncate();
        }
    }

    public static function runMigrations(?string $dsn = null): void
    {
        TestDatabaseFixtures::migrate($dsn ?? static::getDbDsn());
    }
}
