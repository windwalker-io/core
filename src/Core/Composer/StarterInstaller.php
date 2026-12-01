<?php

declare(strict_types=1);

namespace Windwalker\Core\Composer;

use Composer\InstalledVersions;
use Composer\Script\Event;
use Exception;
use Windwalker\Core\Utilities\Base64Url;
use Windwalker\Crypt\SecretToolkit;

/**
 * The StarterInstaller class.
 *
 * @since  2.1.1
 */
class StarterInstaller
{
    public const int SECRET_LENGTH = 32;

    /**
     * Do install.
     *
     * @param  Event  $event  The command event.
     *
     * @return  void
     * @throws  Exception
     */
    public static function rootInstall(Event $event): void
    {
        include getcwd() . '/vendor/autoload.php';

        $io = $event->getIO();

        static::appName($event);

        static::noIgnoreLockFile($event);

        static::genEnv($event);

        // Complete
        $io->write('Install complete.');
    }

    public static function appName(Event $event): void
    {
        $io = $event->getIO();
        $name = static::env('STARTER_APP_NAME');
        $name = trim((string) ($name ?? $io->ask('App Name: ', '')));

        if (!$name) {
            return;
        }

        $file = self::getAppConfigFile();

        $content = file_get_contents($file);
        $name = addslashes($name);

        $content = str_replace("'name' => 'Windwalker'", "'name' => '$name'", $content);

        file_put_contents($file, $content);
    }

    public static function noIgnoreLockFile(Event $event): void
    {
        $io = $event->getIO();

        $file = getcwd() . '/.gitignore';
        $ignore = file_get_contents($file);

        $ignore = preg_replace('~# @Dev(.*)# @EndDev\s+~sm', '', $ignore);

        file_put_contents($file, $ignore);

        $io->write('Remove .gitignore dev files.');
    }

    /**
     * Generate database config. will store in: etc/secret.yml.
     *
     * @param  Event  $event
     *
     * @return  void
     * @throws  Exception
     */
    public static function genEnv(Event $event): void
    {
        $io = $event->getIO();
        $composer = $_SERVER['COMPOSER_BINARY'] ?? null ?: 'composer';

        include getcwd() . '/vendor/autoload.php';

        $appName = static::getAppName($io);

        $dist = getcwd() . '/.env.dist';
        $dest = getcwd() . '/.env';

        if (is_file($dest)) {
            $io->write('.env file already exists.');

            return;
        }

        $env = file_get_contents($dist);

        $vars = [];

        $secret = static::env('STARTER_APP_SECRET')
            ?? $io->ask(
                "\nEnter a custom secret [Leave empty to auto generate]: ",
                ''
            );
        $secret = $secret ?: static::genSecretCode();

        $vars['APP_SECRET'] = $secret;

        $installDb = false;

        $useDb = static::env('STARTER_USE_DATABASE');
        $useDb = $useDb !== null
            ? filter_var($useDb, FILTER_VALIDATE_BOOLEAN)
            : $io->askConfirmation("\nDo you want to use database? [Y/n]: ", true);

        if ($useDb) {
            $supportedDrivers = [
                'pdo_mysql',
                'mysqli',
                'pdo_pgsql',
                'pgsql',
                'pdo_sqlsrv',
                'sqlsrv',
                'pdo_sqlite',
            ];

            $envDriver = static::env('STARTER_DATABASE_DRIVER');

            if ($envDriver !== null) {
                $driver = $envDriver;
            } elseif (!$io->isInteractive()) {
                $driver = 'pdo_mysql';
            } elseif (PHP_OS_FAMILY === 'Windows') {
                $io->write('Please select database drivers: ');

                foreach ($supportedDrivers as $i => $driver) {
                    $j = $i + 1;
                    $io->write("  [$j] $driver");
                }

                $k = $io->ask('> ');

                $driver = $supportedDrivers[$k - 1] ?? 'pdo_mysql';
            } else {
                $driver = \Laravel\Prompts\select(
                    label: 'Please select database driver:',
                    options: array_combine($supportedDrivers, $supportedDrivers),
                    default: 'pdo_mysql',
                );
            }

            $io->write('Selected driver: ' . $driver);

            $vars['DATABASE_DRIVER'] = $driver;
            $vars['DATABASE_HOST'] = static::env('STARTER_DATABASE_HOST')
                ?? $io->ask('Database host [localhost]: ', 'localhost');
            $vars['DATABASE_NAME'] = static::env('STARTER_DATABASE_NAME')
                ?? $io->ask("Database name [$appName]: ", $appName);
            $vars['DATABASE_USER'] = static::env('STARTER_DATABASE_USER')
                ?? $io->ask('Database user [root]: ', 'root');
            $vars['DATABASE_PASSWORD'] = static::env('STARTER_DATABASE_PASSWORD')
                ?? $io->askAndHideAnswer('Database password: ') ?? '';

            $installDb = true;
        }

        foreach ($vars as $key => $value) {
            $env = static::injectEnvVar($env, $key, (string) $value);
        }

        file_put_contents($dest, $env);

        if ($installDb) {
            $isInstalled = InstalledVersions::isInstalled('windwalker/orm');

            if (!$isInstalled) {
                exec($composer . ' require windwalker/orm:^4.0');
            }
        }

        $io->write('');
        $io->write('Env setting complete.');
        $io->write('');
    }

    /**
     * Read a non-empty preset value from environment, or null if not set.
     */
    protected static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        if ($value === false || $value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    /**
     * Generate secret code.
     *
     * Use length 16 to generate 128bit secret.
     *
     * @return  string
     * @throws  Exception
     */
    public static function genSecretCode(): string
    {
        if (class_exists(SecretToolkit::class)) {
            return SecretToolkit::genSecret(static::SECRET_LENGTH);
        }

        return 'base64url:' . Base64Url::encode(random_bytes(static::SECRET_LENGTH));
    }

    /**
     * @param  string  $env
     * @param  string  $key
     * @param  string  $value
     * @param  bool    $prepend
     *
     * @return  string
     */
    protected static function injectEnvVar(string $env, string $key, string $value, bool $prepend = true): string
    {
        $value = static::handleEnvVar($value);

        if (preg_match('~' . preg_quote($key, '~') . '=.*$~m', $env)) {
            return preg_replace(
                '~' . preg_quote($key, '~') . '=.*$~m',
                $key . '=' . $value,
                $env
            );
        }

        $var = "{$key}={$value}";

        if ($prepend) {
            return $var . "\n" . $env;
        }

        return $env . "\n" . $var;
    }

    public static function handleEnvVar(string $value): string
    {
        $value = addcslashes($value, '"');

        if (preg_match('/\s|\$|\{|\}|\\|\*|;/', $value)) {
            $value = '"' . $value . '"';
        }

        return $value;
    }

    /**
     * @param   $io
     *
     * @return  string
     */
    protected static function getAppName($io): string
    {
        try {
            $appConfig = include self::getAppConfigFile();
            $appName = $appConfig['name'] ?? null ?: 'windwalker';
        } catch (\Throwable $e) {
            $io->write('Unable to get app name because: ' . $e->getMessage());
            $appName = 'windwalker';
        }

        return strtolower($appName);
    }

    /**
     * @return  string
     */
    protected static function getAppConfigFile(): string
    {
        $file = getcwd() . '/etc/conf/app.config.php';

        if (!is_file($file)) {
            $file = getcwd() . '/etc/conf/app.php';
        }

        return $file;
    }
}
