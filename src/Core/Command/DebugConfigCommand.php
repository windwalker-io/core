<?php

declare(strict_types=1);

namespace Windwalker\Core\Command;

use Closure;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\CompletionContext;
use Windwalker\Console\CompletionHandlerInterface;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Runtime\Config;
use Windwalker\DI\Container;
use Windwalker\DI\Definition\ObjectBuilderDefinition;
use Windwalker\Utilities\Arr;

/**
 * The DebugConfigCommand class.
 */
#[CommandWrapper(description: 'Print compiled config for debugging.')]
class DebugConfigCommand implements CommandInterface, CompletionHandlerInterface
{
    protected const string SECRET_PATTERN = '/(password|passwd|secret|token|private|api_?key|salt|dsn)/i';

    public function __construct(protected Container $container) {}

    protected function getConfig(?string $app): Config
    {
        $app = $app ?: 'main';

        if ($app === 'console') {
            return $this->container->getParameters();
        }

        $instance = $this->container->getParam('factories.apps.' . $app);

        if (!$instance instanceof ApplicationInterface) {
            $instance = $this->container->resolve('factories.apps.' . $app);
        }

        return $instance->getContainer()->getParameters();
    }

    /**
     * @inheritDoc
     */
    public function configure(Command $command): void
    {
        $command->addArgument(
            'path',
            InputArgument::OPTIONAL,
            'Config path in dot notation, e.g. database.connections.local. Print all if omitted.',
        );

        $command->addOption(
            'app',
            'a',
            InputOption::VALUE_REQUIRED,
            'App whose config to print: main (default), console, or any name in factories.apps.',
            'main',
        );

        $command->addOption(
            'search',
            's',
            InputOption::VALUE_REQUIRED,
            'Only show entries whose path or scalar value contains this keyword (case-insensitive).',
        );

        $command->addOption(
            'depth',
            'D',
            InputOption::VALUE_REQUIRED,
            'Max depth to expand. Deeper values are collapsed.',
        );

        $command->addOption(
            'flat',
            'f',
            InputOption::VALUE_NONE,
            'Print as "dot.path = value" lines instead of a tree.',
        );

        $command->addOption(
            'json',
            null,
            InputOption::VALUE_NONE,
            'Print result as JSON.',
        );

        $command->addOption(
            'reveal',
            null,
            InputOption::VALUE_NONE,
            'Show values of sensitive keys (password, secret, token...) instead of masking them.',
        );
    }

    /**
     * @inheritDoc
     */
    public function execute(IOInterface $io): int
    {
        $path = (string) $io->getArgument('path');
        $config = $this->getConfig($io->getOption('app'))->dump();

        $data = $this->normalize($config);

        if ($path !== '') {
            if (!Arr::has($data, $path)) {
                $io->errorStyle()->error("Config path \"$path\" not found.");

                return 1;
            }

            $data = Arr::get($data, $path);
        }

        if (!$io->getOption('reveal')) {
            $data = $this->mask($data);
        }

        $flat = $this->flatten($data, $path);

        if ($search = (string) $io->getOption('search')) {
            $flat = array_filter(
                $flat,
                fn(mixed $value, string $key) => stripos($key, $search) !== false
                    || stripos($this->format($value), $search) !== false,
                ARRAY_FILTER_USE_BOTH
            );

            if ($flat === []) {
                $io->writeln('No config.');

                return 0;
            }

            $data = [];

            foreach ($flat as $key => $value) {
                $relative = $path !== '' && str_starts_with($key, $path . '.')
                    ? substr($key, strlen($path) + 1)
                    : $key;

                Arr::set($data, $relative, $value);
            }
        }

        if ($io->getOption('json')) {
            $io->writeln(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return 0;
        }

        $depth = $io->getOption('depth');
        $depth = $depth === null ? null : (int) $depth;

        if ($io->getOption('flat')) {
            foreach ($flat as $key => $value) {
                $io->writeln("<fg=cyan>$key</> = " . $this->format($value));
            }

            return 0;
        }

        if (!is_array($data)) {
            $io->writeln($this->format($data));

            return 0;
        }

        $this->renderTree($io, $data, '', 1, $depth);

        return 0;
    }

    public function handleCompletions(CompletionContext $context): ?array
    {
        if (!$context->isArgument() || $context->name !== 'path') {
            return null;
        }

        $current = $context->currentWord;

        $pos = strrpos($current, '.');
        $parent = $pos === false ? '' : substr($current, 0, $pos);
        $data = $this->getConfig($context->getOption('app'))->dump();

        if ($parent !== '') {
            $data = Arr::get($data, $parent);
        }

        if (!is_array($data)) {
            return [];
        }

        $paths = $this->collectPaths($data, $parent === '' ? '' : $parent . '.', 2);

        return array_values(
            array_filter($paths, static fn(string $path) => str_starts_with($path, $current))
        );
    }

    /**
     * Flatten branch and leaf nodes into dot paths, up to $levels levels deep.
     *
     * @return  string[]
     */
    protected function collectPaths(array $data, string $prefix = '', int $levels = 2): array
    {
        $paths = [];

        foreach ($data as $key => $value) {
            $path = $prefix . $key;
            $paths[] = $path;

            if ($levels > 1 && is_array($value) && $value !== []) {
                array_push($paths, ...$this->collectPaths($value, $path . '.', $levels - 1));
            }
        }

        return $paths;
    }

    protected function renderTree(IOInterface $io, array $data, string $prefix, int $level, ?int $maxDepth): void
    {
        $keys = array_keys($data);
        $last = array_key_last($keys);

        foreach ($keys as $i => $key) {
            $value = $data[$key];
            $isLast = $i === $last;
            $branch = $prefix . ($isLast ? '└─ ' : '├─ ');
            $child = $prefix . ($isLast ? '   ' : '│  ');

            if (is_array($value) && $value !== []) {
                if ($maxDepth !== null && $level >= $maxDepth) {
                    $io->writeln("$branch<fg=cyan>$key</> <fg=gray>[" . count($value) . ' items]</>');

                    continue;
                }

                $io->writeln("$branch<fg=cyan>$key</>");
                $this->renderTree($io, $value, $child, $level + 1, $maxDepth);

                continue;
            }

            $io->writeln("$branch<fg=cyan>$key</>: " . $this->format($value));
        }
    }

    protected function flatten(mixed $data, string $prefix = ''): array
    {
        if (!is_array($data) || $data === []) {
            return $prefix === '' ? [] : [$prefix => $data];
        }

        $result = [];

        foreach ($data as $key => $value) {
            $result += $this->flatten($value, $prefix === '' ? (string) $key : "$prefix.$key");
        }

        return $result;
    }

    protected function mask(mixed $data, bool $masked = false): mixed
    {
        if (is_array($data)) {
            $result = [];

            foreach ($data as $key => $value) {
                $result[$key] = $this->mask(
                    $value,
                    $masked || (is_string($key) && preg_match(self::SECRET_PATTERN, $key) === 1)
                );
            }

            return $result;
        }

        return $masked && $data !== null && $data !== '' ? '******' : $data;
    }

    protected function format(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_string($value) => '"' . $value . '"',
            is_array($value) => '[]',
            default => (string) $value,
        };
    }

    protected function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->normalize(...), $value);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if ($value instanceof ObjectBuilderDefinition) {
            return $value->getClass();
        }

        if ($value instanceof Closure) {
            $ref = new \ReflectionFunction($value);
            $file = $ref->getFileName();

            return $file
                ? sprintf('Closure @ %s:%d', $file, $ref->getStartLine())
                : 'Closure';
        }

        if (is_object($value)) {
            return $value::class;
        }

        return get_debug_type($value);
    }
}
