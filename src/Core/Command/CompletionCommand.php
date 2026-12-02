<?php

declare(strict_types=1);

namespace Windwalker\Core\Command;

use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Filesystem\FileObject;

use function Windwalker\str;
use function Windwalker\uid;

/**
 * The CompletionCommand class.
 */
#[CommandWrapper(
    description: 'Create completion script.'
)]
class CompletionCommand implements CommandInterface
{
    protected IOInterface $io;

    public function configure(Command $command): void
    {
        // $command->addArgument(
        //     'task',
        //     InputArgument::OPTIONAL,
        //     'Task to run.',
        //     'register'
        // );
        $command->addOption(
            'shell-type',
            's',
            InputOption::VALUE_REQUIRED,
            'The shell type.'
        );
        $command->addOption(
            'force',
            'f',
            InputOption::VALUE_NONE,
            'Force override.'
        );
    }

    public function execute(IOInterface $io): int
    {
        $this->io = $io;

        $shell = $this->io->getOption('shell-type') ?? $this->getShellType();

        return $this->register($shell);
    }

    protected function register(string $shell): int
    {
        $shell = strtolower($shell);

        if (!in_array($shell, ['zsh', 'bash'], true)) {
            throw new RuntimeException('No support for <info>' . $shell . '</info> now.');
        }

        $home = getenv('HOME') ?: getenv('USERPROFILE');

        if (!$home || !is_dir($home)) {
            throw new RuntimeException('Could not locate the home directory. Check HOME or USERPROFILE.');
        }

        $hookName = '.windwalker_completion_' . $shell;
        $hookFile = $home . '/' . $hookName;
        $force = $this->io->getOption('force');

        if (!is_file($hookFile) || $force) {
            $this->io->writeln('Write hook file to: ' . $hookFile);

            if (file_put_contents($hookFile, $this->hook($shell)) === false) {
                throw new RuntimeException('Could not write completion hook: ' . $hookFile);
            }
        } else {
            $this->io->writeln('File: <info>' . $hookFile . '</info> has exists.');
        }

        $profiles = $shell === 'bash'
            ? [$home . '/.bashrc', $this->getBashProfile($home)]
            : [$home . '/.zshrc'];

        foreach ($profiles as $profileFile) {
            $this->registerProfile($profileFile, $hookName);
        }

        $this->io->writeln('Please restart your terminal to refresh.');

        return 0;
    }

    protected function registerProfile(string $profileFile, string $hookName): void
    {
        $file = new FileObject($profileFile);

        $content = $file->exists() ? $file->read() : str();

        if ($content->contains($hookName)) {
            $this->io->writeln('File: <info>' . $file->getPathname() . '</info> already registered');

            return;
        }

        $source = '. "$HOME/' . $hookName . '"';

        if (basename($profileFile) === '.profile') {
            $source = 'if [ -n "${BASH_VERSION:-}" ]; then ' . $source . '; fi';
        }

        $content = $content->append("\n$source\n");
        $file->write((string) $content);

        $this->io->writeln(
            sprintf(
                'Register source <comment>~/%s</comment> to <info>%s</info>',
                $hookName,
                $profileFile
            )
        );
    }

    protected function getBashProfile(string $home): string
    {
        foreach (['.bash_profile', '.bash_login', '.profile'] as $profile) {
            $path = $home . '/' . $profile;

            if (is_file($path)) {
                return $path;
            }
        }

        return $home . '/.bash_profile';
    }

    protected function hook(string $shell): string
    {
        $template = file_get_contents(__DIR__ . '/../../../resources/shell/autocomplete/' . $shell);

        if ($template === false) {
            throw new RuntimeException('Could not read completion template for ' . $shell . '.');
        }

        return str_replace(
            '{name}',
            'windwalker_completion_' . uid(),
            str_replace("\r\n", "\n", $template)
        );
    }

    protected function genZshHook(): string
    {
        return str_replace(
            '{name}',
            'windwalker_completion_' . uid(),
            file_get_contents(__DIR__ . '/../../../resources/shell/autocomplete/zsh')
        );
    }

    /**
     * Determine the shell type for use with HookFactory
     *
     * @return  string
     */
    protected function getShellType(): string
    {
        $shell = getenv('SHELL');

        if (!$shell) {
            throw new RuntimeException(
                'Could not read SHELL environment variable. '
                . 'Please specify your shell type using the --shell-type option.'
            );
        }

        $shell = basename(str_replace('\\', '/', $shell));

        return str_ends_with(strtolower($shell), '.exe') ? substr($shell, 0, -4) : $shell;
    }
}
