<?php

declare(strict_types=1);

namespace Windwalker\Core\Testing\Database;

use Windwalker\Core\Factory\DatabaseServiceFactory;
use Windwalker\Database\DatabaseAdapter;
use Windwalker\Database\DatabaseFactory;
use Windwalker\Database\Driver\DriverOptions;

class TestDatabaseServiceFactory extends DatabaseServiceFactory
{
    public const string DEFAULT_NAME = 'test';

    protected \Closure $defaultFactory;

    protected ?string $defaultDsn = null;

    public function getDefaultName(): ?string
    {
        return self::DEFAULT_NAME;
    }

    public function setDefaultDsn(#[\SensitiveParameter] ?string $dsn): static
    {
        $this->defaultDsn = $dsn;

        return $this;
    }

    public function getDefaultDsn(): ?string
    {
        return $this->defaultDsn;
    }

    public function getDsnName(#[\SensitiveParameter] ?string $dsn): string
    {
        return $dsn === null || $dsn === $this->defaultDsn
            ? self::DEFAULT_NAME
            : 'test-' . hash('sha256', $dsn);
    }

    public function getByDsn(#[\SensitiveParameter] ?string $dsn = null): DatabaseAdapter
    {
        $name = $this->getDsnName($dsn);

        return $name === self::DEFAULT_NAME
            ? $this->get()
            : $this->get($name, testFactory: static fn() => self::createAdapterFromDsn($dsn));
    }

    public function setDefaultFactory(\Closure $defaultFactory): static
    {
        $this->defaultFactory = $defaultFactory;

        return $this;
    }

    protected function resolveFactory(string $name, ...$args): mixed
    {
        return $args['testFactory'] ?? $this->defaultFactory
            ?? fn() => self::createAdapterFromDsn($this->defaultDsn);
    }

    protected static function createAdapterFromDsn(#[\SensitiveParameter] ?string $dsn): DatabaseAdapter
    {
        if ($dsn === null || trim($dsn) === '') {
            throw new \RuntimeException('Provide a DSN for the test database.');
        }

        [$type, $parameters] = array_pad(explode(':', $dsn, 2), 2, null);

        if ($type === '' || $parameters === null || trim($parameters, " \t\n\r;") === '') {
            throw new \InvalidArgumentException('Expected a complete test database DSN.');
        }

        $values = [];

        foreach (explode(';', str_replace(["\r\n", "\n"], ';', $parameters)) as $parameter) {
            if (trim($parameter) === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', trim($parameter), 2), 2, null);

            if ($key === '' || $value === null) {
                throw new \InvalidArgumentException('Invalid test database DSN parameter.');
            }

            $values[$key] = $value;
        }

        $options = DriverOptions::wrap($values);

        if ($type === 'sqlsrv' || $type === 'pdo_sqlsrv') {
            $options->tls = ['verify' => false];
        }

        return new DatabaseFactory()->create($type, $options);
    }
}
