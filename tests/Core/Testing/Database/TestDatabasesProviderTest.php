<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Testing\Database;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Runtime\Config;
use Windwalker\Core\Testing\Database\TestDatabaseServiceFactory;
use Windwalker\Core\Testing\Database\TestDatabasesProvider;
use Windwalker\Database\DatabaseAdapter;
use Windwalker\DI\Container;
use Windwalker\Utilities\Env;

class TestDatabasesProviderTest extends TestCase
{
    private const string DEFAULT_DSN = 'WINDWALKER_TEST_DB_DSN';

    private const string FIXTURE_DSN = 'MY_CUSTOM_FIXTURE_DATABASE_URL';

    private array $originalEnv = [];

    #[Before]
    protected function saveEnvironment(): void
    {
        foreach ([self::DEFAULT_DSN, self::FIXTURE_DSN] as $name) {
            $this->originalEnv[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];
        }
    }

    #[After]
    protected function restoreEnvironment(): void
    {
        foreach ($this->originalEnv as $name => [$server, $env, $process]) {
            if ($server === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }

            if ($env === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env;
            }

            putenv($process === false ? $name : "$name=$process");
        }
    }

    #[Test]
    public function explicitDsnCanComeFromAnyEnvironmentVariable(): void
    {
        Env::set(self::DEFAULT_DSN, 'pdo_sqlite:dbname=default.db;prefix=default_');
        Env::set(self::FIXTURE_DSN, 'pdo_sqlite:dbname=:memory:;prefix=custom_');
        $container = $this->createContainer();
        $factory = $container->get(TestDatabaseServiceFactory::class);
        $dsn = Env::get(self::FIXTURE_DSN);

        $default = $container->get(DatabaseAdapter::class);
        $custom = $factory->getByDsn($dsn);

        self::assertNotSame($default, $custom);
        self::assertSame('default_', $default->getOptions()->prefix);
        self::assertSame('custom_', $custom->getOptions()->prefix);
        self::assertSame(':memory:', $custom->getOptions()->dbname);
        self::assertSame($custom, $factory->getByDsn($dsn));
        self::assertSame($default, $factory->getByDsn(Env::get(self::DEFAULT_DSN)));
    }

    #[Test]
    public function shortCodeIsNotResolvedAsAnEnvironmentVariableOrApplicationConnection(): void
    {
        Env::set(self::DEFAULT_DSN, 'pdo_sqlite:dbname=default.db');
        $container = $this->createContainer();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a complete test database DSN.');
        $container->get(TestDatabaseServiceFactory::class)->getByDsn('FIXTURES');
    }

    private function createContainer(): Container
    {
        $container = new Container();
        $config = new Config(
            [
                'database' => [
                    'connections' => [
                        'FIXTURES' => static fn() => throw new \LogicException('Application connection used'),
                    ],
                ],
            ],
        );
        $container->share(Config::class, $config);
        $container->registerServiceProvider(new TestDatabasesProvider());

        return $container;
    }
}
