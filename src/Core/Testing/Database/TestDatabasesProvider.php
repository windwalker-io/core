<?php

declare(strict_types=1);

namespace Windwalker\Core\Testing\Database;

use Windwalker\Core\Factory\DatabaseServiceFactory;
use Windwalker\Database\DatabaseAdapter;
use Windwalker\DI\Container;
use Windwalker\DI\ServiceProviderInterface;
use Windwalker\ORM\ORM;

class TestDatabasesProvider implements ServiceProviderInterface
{
    public function __construct(#[\SensitiveParameter] protected ?string $dsn = null) {}

    public function register(Container $container): void
    {
        $container->prepareSharedObject(TestDatabaseFixtures::class);

        $container->share(
            TestDatabaseServiceFactory::class,
            fn(Container $container) => $container->newInstance(TestDatabaseServiceFactory::class)
                ->setDefaultDsn($this->dsn ?? env('WINDWALKER_TEST_DB_DSN'))
        );
        $container->alias(DatabaseServiceFactory::class, TestDatabaseServiceFactory::class);

        $container->share(
            DatabaseAdapter::class,
            fn(Container $container, ?string $tag = null)
                => $container->get(TestDatabaseServiceFactory::class)->get($tag)
        );
        $container->share(
            ORM::class,
            fn(Container $container, ?string $tag = null)
                => $container->get(TestDatabaseServiceFactory::class)->getORM($tag)
        );
    }
}
