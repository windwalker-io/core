<?php

declare(strict_types=1);

namespace Windwalker\Core\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Windwalker\Cache\CachePool;
use Windwalker\Cache\Storage\PrunableStorageInterface;
use Windwalker\Cache\TaggedCachePoolInterface;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\CompletionContext;
use Windwalker\Console\CompletionHandlerInterface;
use Windwalker\Console\Input\InputOption;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Filesystem\FileObject;

/**
 * Purge cache by profiles, keys, tags, groups or expiration.
 */
#[CommandWrapper(
    description: 'Purge cache by profiles, keys, tags, groups or folders.'
)]
class CachePurgeCommand implements CommandInterface, CompletionHandlerInterface
{
    private const array PROTECTED_FILES = ['.gitignore', '.htaccess', 'web.config'];

    public function __construct(protected ApplicationInterface $app) {}

    /**
     * @inheritDoc
     */
    public function configure(Command $command): void
    {
        $command->addArgument(
            'profiles',
            InputArgument::IS_ARRAY,
            'Purge these profiles, if not provided, will purge all profiles.'
        );

        $command->addOption(
            'dir',
            'd',
            InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL,
            'Delete these folders in the cache directory, ignores storages. Without value, delete all.'
        );

        $command->addOption(
            'key',
            'k',
            InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED,
            'Delete these cache keys only.'
        );

        $command->addOption(
            'tag',
            't',
            InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED,
            'Invalidate these tags only, requires a tagged cache pool.'
        );

        $command->addOption(
            'group',
            'g',
            InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED,
            'Run the purge inside these storage groups.'
        );

        $command->addOption(
            'expired',
            null,
            InputOption::VALUE_NONE,
            'Prune expired items only, requires a prunable storage.'
        );

        $command->setHelp(
            <<<'HELP'
            Without <info>--key</info>, <info>--tag</info> or <info>--expired</info>, the whole profile (or group) is cleared.
            These three options can be combined, and <info>--group</info> limits the scope of all of them.

              <info>%command.full_name%</info>                           Clear all profiles
              <info>%command.full_name% global html</info>               Clear some profiles
              <info>%command.full_name% global -k foo -k bar</info>      Delete keys
              <info>%command.full_name% global -t article</info>         Invalidate tags
              <info>%command.full_name% global -g menu</info>            Clear a group
              <info>%command.full_name% global -g menu -k foo</info>     Delete a key in a group
              <info>%command.full_name% --expired</info>                 Prune expired items

            For database storage, the group replaces the default one (the profile name).

            With <info>--dir</info>, values are paths relative to the cache directory:

              <info>%command.full_name% --dir</info>                          Delete everything in the cache directory
              <info>%command.full_name% -d renderer -d global/menu</info>     Delete some folders
            HELP
        );
    }

    /**
     * @inheritDoc
     */
    public function execute(IOInterface $io): int
    {
        if ($io->getOption('dir') !== []) {
            return $this->purgeDirectories($io);
        }

        // Storages use groups as paths without any check, so "" or ".." would purge far more than a group.
        foreach ((array) $io->getOption('group') as $group) {
            if (!$this->isValidGroup($group)) {
                $io->writeln(sprintf('<error>Invalid group: "%s"</error>', OutputFormatter::escape($group)));

                return 1;
            }
        }

        $profiles = (array) $io->getArgument('profiles');
        $allProfiles = $this->getCacheProfiles();
        // Unsupported operations are only errors if the user named the profile.
        $explicit = $profiles !== [];
        $success = true;

        foreach ($profiles ?: $allProfiles as $profile) {
            // The cache factory falls back to the default profile for unknown names, so check it here.
            if (!in_array($profile, $allProfiles, true)) {
                $io->writeln(sprintf('<error>Profile "%s" not found.</error>', $profile));
                $success = false;

                continue;
            }

            try {
                $success = $this->purgeProfile($profile, $io, $explicit) && $success;
            } catch (\Throwable $e) {
                $io->writeln(sprintf('<error>[%s] %s</error>', $profile, OutputFormatter::escape($e->getMessage())));
                $success = false;
            }
        }

        if (!$success) {
            $io->writeln('<comment>Cache purge finished with errors.</comment>');

            return 1;
        }

        $io->writeln('Cache purged.');

        return 0;
    }

    protected function isValidGroup(string $group): bool
    {
        $group = str_replace('\\', '/', $group);

        return trim($group, '/') !== '' && array_intersect(explode('/', $group), ['.', '..']) === [];
    }

    protected function purgeDirectories(IOInterface $io): int
    {
        foreach (['key', 'tag', 'group', 'expired'] as $option) {
            if ($io->getOption($option)) {
                $io->writeln(sprintf('<error>--dir cannot be used with --%s.</error>', $option));

                return 1;
            }
        }

        if ($io->getArgument('profiles')) {
            $io->writeln('<error>--dir cannot be used with profiles, repeat --dir for every folder.</error>');

            return 1;
        }

        $root = $this->getCacheRoot();
        $dirs = (array) $io->getOption('dir');
        // A value-less --dir is null and means everything; an empty string is rejected below.
        $folders = in_array(null, $dirs, true) ? $this->getCacheFolders() : $dirs;
        $success = true;

        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', $folder), '/');
            $path = $root . '/' . $folder;
            $name = OutputFormatter::escape($folder);

            if (!$this->isInsideCacheRoot($folder)) {
                $io->writeln(sprintf('<error>Not allowed to delete: "%s"</error>', $name));
                $success = false;
            } elseif (!file_exists($path) && !is_link($path)) {
                $io->writeln(sprintf('[Not Found] <info>%s</info>', $name));
            } else {
                try {
                    // Only remove symlinks themselves, never the files they point to.
                    $deleted = new FileObject($path)->delete(followLinks: false);
                    $success = $this->report($io, $deleted, 'Deleted', $name) && $success;
                } catch (\Throwable $e) {
                    $io->writeln(sprintf('<error>[%s] %s</error>', $name, OutputFormatter::escape($e->getMessage())));
                    $success = false;
                }
            }
        }

        $io->writeln($success ? 'Cache purged.' : '<comment>Cache purge finished with errors.</comment>');

        return $success ? 0 : 1;
    }

    protected function isInsideCacheRoot(string $folder): bool
    {
        $segments = explode('/', $folder);

        if (
            array_intersect($segments, ['', '.', '..']) !== []
            || in_array($folder, self::PROTECTED_FILES, true)
        ) {
            return false;
        }

        $parent = realpath(dirname($this->getCacheRoot() . '/' . $folder));

        // A missing parent means there is nothing to delete.
        if ($parent === false) {
            return true;
        }

        $root = (string) realpath($this->getCacheRoot());

        return $parent === $root || str_starts_with($parent, $root . DIRECTORY_SEPARATOR);
    }

    /**
     * @return  string[]
     */
    protected function getCacheFolders(): array
    {
        if (!is_dir($this->getCacheRoot())) {
            return [];
        }

        $names = array_diff(scandir($this->getCacheRoot()), ['.', '..'], self::PROTECTED_FILES);

        return array_values($names);
    }

    protected function getCacheRoot(): string
    {
        return WINDWALKER_CACHE;
    }

    protected function purgeProfile(string $profile, IOInterface $io, bool $explicit = true): bool
    {
        /** @var CachePool $cache */
        $cache = $this->app->retrieve(CachePool::class, tag: $profile);
        $groups = (array) $io->getOption('group');

        if ($groups === []) {
            return $this->purgePool($cache, $profile, $io, $explicit);
        }

        if (!$cache->isGroupSupported()) {
            return $this->skip($io, $profile, 'groups are not supported', $explicit);
        }

        $success = true;

        foreach ($groups as $group) {
            $success = $this->purgePool($cache->withGroup($group), $profile . ':' . $group, $io, $explicit) && $success;
        }

        return $success;
    }

    protected function purgePool(CachePool $cache, string $name, IOInterface $io, bool $explicit): bool
    {
        $keys = (array) $io->getOption('key');
        $tags = (array) $io->getOption('tag');
        $expired = (bool) $io->getOption('expired');
        $name = OutputFormatter::escape($name);

        if ($keys === [] && $tags === [] && !$expired) {
            return $this->report($io, $cache->clear(), 'Clear', $name);
        }

        $success = true;

        if ($keys !== []) {
            $success = $this->report($io, $cache->deleteItems($keys), 'Delete', $name, $keys);
        }

        if ($tags !== []) {
            if ($cache instanceof TaggedCachePoolInterface) {
                $success = $this->report($io, $cache->invalidateTags(...$tags), 'Invalidate', $name, $tags)
                    && $success;
            } else {
                $success = $this->skip($io, $name, 'tags are not supported', $explicit) && $success;
            }
        }

        if ($expired) {
            $storage = $cache->getStorage();

            if ($storage instanceof PrunableStorageInterface) {
                $io->writeln(sprintf('[Prune] <info>%s</info> - %d items', $name, $storage->prune()));
            } else {
                $success = $this->skip($io, $name, 'pruning is not supported', $explicit) && $success;
            }
        }

        return $success;
    }

    protected function report(IOInterface $io, bool $result, string $action, string $name, array $targets = []): bool
    {
        $message = sprintf('[%s] <info>%s</info>', $result ? $action : $action . ' Failed', $name);

        if ($targets !== []) {
            $message .= sprintf(' - <comment>%s</comment>', OutputFormatter::escape(implode(', ', $targets)));
        }

        $io->writeln($message);

        return $result;
    }

    protected function skip(IOInterface $io, string $name, string $reason, bool $explicit): bool
    {
        $io->writeln(sprintf('[Skip] <info>%s</info> - %s', $name, $reason));

        return !$explicit;
    }

    /**
     * @return  string[]
     */
    public function getCacheProfiles(): array
    {
        $instances = ($this->app->config('cache.factories.instances') ?? [])
            + ($this->app->config('cache.factories')[CachePool::class] ?? []);

        return array_map(strval(...), array_keys($instances));
    }

    public function handleCompletions(CompletionContext $context): ?array
    {
        if ($context->isArgument()) {
            if ($context->name === 'profiles') {
                return $this->getCacheProfiles();
            }
        } elseif ($context->name === 'dir') {
            return $this->getCacheFolders();
        }

        return null;
    }
}
