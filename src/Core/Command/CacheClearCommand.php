<?php

declare(strict_types=1);

namespace Windwalker\Core\Command;

use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\CompletionContext;
use Windwalker\Console\CompletionHandlerInterface;
use Windwalker\Console\IOInterface;
use Windwalker\Filesystem\Filesystem;

/**
 * The ClearCommand class.
 */
#[CommandWrapper(
    description: 'Clear cache by folders.',
    hidden: true,
)]
class CacheClearCommand implements CommandInterface, CompletionHandlerInterface
{
    /**
     * @inheritDoc
     */
    public function configure(Command $command): void
    {
        $command->addArgument(
            'folders',
            InputArgument::IS_ARRAY,
            'Clear this folders, if not provided, will clear all cache folder.'
        );
    }

    /**
     * @inheritDoc
     */
    public function execute(IOInterface $io): int
    {
        $folders = $io->getArgument('folders');

        if (!count($folders)) {
            $this->clearCacheRoot($io);
        } else {
            foreach ($folders as $folder) {
                $this->clearCacheFolder($folder, $io);
            }
        }

        $io->writeln('Cache cleared.');

        return 0;
    }

    /**
     * clearCacheRoot
     *
     * @param  IOInterface  $io
     *
     * @return  void
     *
     * @since  3.4.6
     */
    protected function clearCacheRoot(IOInterface $io): void
    {
        /** @var SplFileInfo $file */
        foreach ($this->listFolders() as $file) {
            Filesystem::delete($file->getPathname());

            $io->writeln(sprintf('[Deleted] <info>%s</info>', $file->getPathname()));
        }
    }

    protected function listFolders(): \Generator
    {
        /** @var SplFileInfo $file */
        foreach (Filesystem::items(WINDWALKER_CACHE, false) as $file) {
            if (in_array($file->getBasename(), ['.gitignore', '.htaccess', 'web.config'])) {
                continue;
            }

            yield $file;
        }
    }

    /**
     * clearCacheFolder
     *
     * @param  string       $folder
     * @param  IOInterface  $io
     *
     * @return  void
     */
    protected function clearCacheFolder(string $folder, IOInterface $io): void
    {
        $path = WINDWALKER_CACHE . '/' . $folder;

        if (file_exists($path)) {
            Filesystem::delete($path);
        }

        $io->writeln(sprintf('[Deleted] <info>%s</info>', $path));
    }

    public function handleCompletions(CompletionContext $context): ?array
    {
        if ($context->isArgument()) {
            if ($context->name === 'folders') {
                $folders = [];

                foreach ($this->listFolders() as $file) {
                    $folders[] = $file->getBasename();
                }

                return $folders;
            }
        }

        return null;
    }
}
