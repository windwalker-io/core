<?php

declare(strict_types=1);

namespace Windwalker\Core\Testing\Traits;

use Windwalker\Core\Testing\Database\TestDatabaseFixtures;

/**
 * Provides a real, disposable `DatabaseAdapter` backed by SQLite `:memory:`
 * for tier 1 unit tests that need genuine query/statement behavior without a
 * host application, migrations, or a configured DSN.
 *
 * This is distinct from the app-backed `DatabaseTestTrait` (tier 4), which
 * boots the host app's ORM and migrations against a real, configured
 * database. Use this trait when the class under test only needs a working
 * `DatabaseAdapter` and owns its own minimal schema.
 *
 * Lifecycle hooks use PHPUnit attributes so they compose safely with any
 * `#[Before]` / `#[After]` the consuming test class defines:
 *   - #[Before] creates a fresh in-memory connection before every test
 *   - #[After]  disconnects after every test
 */
trait InMemoryDatabaseTestTrait
{
    use DatabaseTestTrait;

    protected static function getDbDsn(): ?string
    {
        return 'pdo_sqlite:dbname=:memory:';
    }

    protected function clearTables(): void
    {
        TestDatabaseFixtures::reset(static::getDbDsn());
        static::$db->setORM(null);
        static::$orm = static::$db->orm();
        static::prepareTablesBeforeClass();
    }
}
