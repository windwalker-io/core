<?php

declare(strict_types=1);

namespace Windwalker\Core\Command;

use Closure;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Router\Route;
use Windwalker\Core\Router\Router;
use Windwalker\DI\Definition\ObjectBuilderDefinition;

/**
 * The DebugRoutesCommand class.
 */
#[CommandWrapper(description: 'Print compiled routes for debugging.')]
class DebugRoutesCommand implements CommandInterface
{
    public function __construct(protected Router $router) {}

    /**
     * @inheritDoc
     */
    public function configure(Command $command): void
    {
        $command->addArgument(
            'filter',
            InputArgument::OPTIONAL,
            'Filter routes by name or pattern. All filters are case-insensitive substring matches.',
        );

        $command->addOption(
            'search',
            's',
            InputOption::VALUE_REQUIRED,
            'Search keyword in name, pattern, handlers, middlewares and groups.',
        );

        $command->addOption(
            'name',
            null,
            InputOption::VALUE_REQUIRED,
            'Filter by route name.',
        );

        $command->addOption(
            'pattern',
            null,
            InputOption::VALUE_REQUIRED,
            'Filter by route pattern.',
        );

        $command->addOption(
            'middleware',
            'm',
            InputOption::VALUE_REQUIRED,
            'Filter by middleware class name (short or full).',
        );

        $command->addOption(
            'group',
            'g',
            InputOption::VALUE_REQUIRED,
            'Filter by group name.',
        );

        $command->addOption(
            'stage',
            'S',
            InputOption::VALUE_REQUIRED,
            'Filter by stage (the name prefix before "::", e.g. front, admin).',
        );

        $command->addOption(
            'method',
            'M',
            InputOption::VALUE_REQUIRED,
            'Filter by HTTP method (e.g. GET, POST).',
        );

        $command->addOption(
            'handler',
            null,
            InputOption::VALUE_REQUIRED,
            'Filter by handler string.',
        );

        $command->addOption(
            'no-middleware',
            null,
            InputOption::VALUE_NONE,
            'Only routes without any middleware.',
        );

        $command->addOption(
            'detail',
            'd',
            InputOption::VALUE_NONE,
            'Print full compiled options of every route.',
        );

        $command->addOption(
            'table',
            't',
            InputOption::VALUE_NONE,
            'Print routes as a flat table instead of a group tree.',
        );

        $command->addOption(
            'json',
            null,
            InputOption::VALUE_NONE,
            'Print result as JSON.',
        );
    }

    /**
     * @inheritDoc
     */
    public function execute(IOInterface $io): int
    {
        $filter = (string) $io->getArgument('filter');

        $routes = array_filter(
            $this->router->getRoutes(),
            fn(Route $route, string $name) => $this->matches($io, $route, $name, $filter),
            ARRAY_FILTER_USE_BOTH
        );

        if ($routes === []) {
            $io->writeln('No routes.');

            return 0;
        }

        if ($io->getOption('json')) {
            $data = array_map(fn(Route $route) => $this->normalize($route->jsonSerialize()), $routes);

            $io->writeln(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return 0;
        }

        if ($io->getOption('detail')) {
            foreach ($routes as $name => $route) {
                $io->writeln("<fg=cyan>$name</>");
                $io->writeln(
                    json_encode(
                        $this->normalize($route->jsonSerialize()['options'] ?? []),
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                    )
                );
                $io->newLine();
            }

            return 0;
        }

        if (!$io->getOption('table')) {
            $this->renderTree($io, $routes);
            $io->writeln(count($routes) . ' routes.');

            return 0;
        }

        $table = new Table($io);
        $table->setHeaderTitle('Routes');
        $table->setHeaders(['Name', 'Methods', 'Pattern', 'Handlers', 'Middlewares', 'Groups']);

        foreach ($routes as $name => $route) {
            $handlers = [];

            foreach ($route->getHandlers() as $method => $handler) {
                $handlers[] = strtoupper((string) $method) . ': ' . $this->stringify($handler);
            }

            $table->addRow(
                [
                    '<fg=cyan>' . $name . '</>',
                    implode('|', array_map('strtoupper', $route->getMethods())) ?: '*',
                    $route->getPattern(),
                    implode("\n", $handlers),
                    implode("\n", $this->getMiddlewares($route)),
                    implode(', ', array_keys($route->getGroups())),
                ]
            );
        }

        $table->render();
        $io->writeln(count($routes) . ' routes.');

        return 0;
    }

    /**
     * @param  Route[]  $routes
     */
    protected function matches(IOInterface $io, Route $route, string $name, string $filter): bool
    {
        $has = static fn(string $haystack, string $needle): bool => stripos($haystack, $needle) !== false;
        $opt = static fn(string $key): string => (string) $io->getOption($key);

        $middlewares = array_map(
            fn($mw) => $this->stringify($mw),
            $route->getOptions()['middlewares'] ?? []
        );
        $groups = array_keys($route->getGroups());
        $handlers = array_map($this->stringify(...), $route->getHandlers());
        $methods = array_map('strtoupper', $route->getMethods());

        if ($filter !== '' && !$has($name, $filter) && !$has($route->getPattern(), $filter)) {
            return false;
        }

        if (($v = $opt('search')) !== '') {
            $all = implode("\n", [$name, $route->getPattern(), ...$handlers, ...$middlewares, ...$groups]);

            if (!$has($all, $v)) {
                return false;
            }
        }

        if (($v = $opt('name')) !== '' && !$has($name, $v)) {
            return false;
        }

        if (($v = $opt('pattern')) !== '' && !$has($route->getPattern(), $v)) {
            return false;
        }

        if (($v = $opt('middleware')) !== '' && !$has(implode("\n", $middlewares), $v)) {
            return false;
        }

        if ($io->getOption('no-middleware') && $middlewares !== []) {
            return false;
        }

        if (($v = $opt('group')) !== '' && !array_filter($groups, static fn($g) => $has((string) $g, $v))) {
            return false;
        }

        if (($v = $opt('stage')) !== '' && !$has(explode('::', $name, 2)[0], $v)) {
            return false;
        }

        if (($v = $opt('method')) !== '' && $methods !== [] && !in_array(strtoupper($v), $methods, true)) {
            return false;
        }

        if (($v = $opt('handler')) !== '' && !$has(implode("\n", $handlers), $v)) {
            return false;
        }

        return true;
    }

    protected function renderTree(IOInterface $io, array $routes): void
    {
        $root = ['label' => '', 'children' => [], 'routes' => []];

        foreach ($routes as $name => $route) {
            $node = &$root;

            foreach ($route->getGroups() as $groupName => $group) {
                if (!isset($node['children'][$groupName])) {
                    $label = '<fg=yellow>' . $groupName . '</>';

                    if (($group['prefix'] ?? '') !== '') {
                        $label .= ' <fg=gray>' . $group['prefix'] . '</>';
                    }

                    $mws = array_map($this->shortName(...), $group['middlewares'] ?? []);

                    if ($mws !== []) {
                        $label .= ' <fg=magenta>[' . implode(', ', $mws) . ']</>';
                    }

                    $node['children'][$groupName] = ['label' => $label, 'children' => [], 'routes' => []];
                }

                $node = &$node['children'][$groupName];
            }

            $node['routes'][$name] = $route;
            unset($node);
        }

        $this->renderNode($io, $root, '');
    }

    protected function renderNode(IOInterface $io, array $node, string $indent): void
    {
        $items = [];

        foreach ($node['children'] as $child) {
            $items[] = ['group', $child];
        }

        foreach ($node['routes'] as $name => $route) {
            $items[] = ['route', [$name, $route]];
        }

        $last = count($items) - 1;

        foreach ($items as $i => [$type, $item]) {
            $branch = $i === $last ? '└── ' : '├── ';
            $nextIndent = $indent . ($i === $last ? '    ' : '│   ');

            if ($type === 'group') {
                $io->writeln($indent . $branch . $item['label']);
                $this->renderNode($io, $item, $nextIndent);

                continue;
            }

            [$name, $route] = $item;

            $methods = implode('|', array_map('strtoupper', $route->getMethods())) ?: '*';
            $handlers = [];

            foreach ($route->getHandlers() as $method => $handler) {
                $handlers[] = strtoupper((string) $method) . ': ' . $this->stringify($handler);
            }

            $line = sprintf(
                '<fg=cyan>%s</> <info>%s</info> %s',
                $name,
                $methods,
                $route->getPattern()
            );

            $inherited = [];

            foreach ($route->getGroups() as $group) {
                foreach ($group['middlewares'] ?? [] as $mw) {
                    $inherited[] = $this->shortName($mw);
                }
            }

            $own = array_diff(
                array_map($this->shortName(...), $route->getOptions()['middlewares'] ?? []),
                $inherited
            );

            if ($own !== []) {
                $line .= ' <fg=magenta>[' . implode(', ', $own) . ']</>';
            }

            $io->writeln($indent . $branch . $line);

            foreach ($handlers as $handler) {
                $io->writeln($nextIndent . '    <fg=gray>' . $handler . '</>');
            }
        }
    }

    protected function shortName(mixed $middleware): string
    {
        $name = $middleware instanceof ObjectBuilderDefinition
            ? $middleware->getClass()
            : ($middleware instanceof Closure ? 'Closure' : (is_string($middleware) ? $middleware : get_debug_type($middleware)));

        return ltrim(strrchr('\\' . $name, '\\'), '\\');
    }

    /**
     * @return  string[]
     */
    protected function getMiddlewares(Route $route): array
    {
        $middlewares = [];

        foreach ($route->getGroups() as $group) {
            foreach ($group['middlewares'] ?? [] as $middleware) {
                $middlewares[] = $middleware;
            }
        }

        foreach ($route->getOptions()['middlewares'] ?? [] as $middleware) {
            $middlewares[] = $middleware;
        }

        $names = array_map(
            static function ($middleware): string {
                $name = $middleware instanceof ObjectBuilderDefinition
                    ? $middleware->getClass()
                    : (is_string($middleware) ? $middleware : ($middleware instanceof Closure ? 'Closure' : get_debug_type($middleware)));

                return ltrim(strrchr('\\' . $name, '\\'), '\\');
            },
            $middlewares
        );

        return array_values(array_unique($names));
    }

    protected function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->normalize(...), $value);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return $this->stringify($value);
    }

    protected function stringify(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            return implode('::', array_map($this->stringify(...), $value));
        }

        if ($value instanceof ObjectBuilderDefinition) {
            return $value->getClass();
        }

        if ($value instanceof Closure) {
            return 'Closure';
        }

        if (is_object($value)) {
            return $value::class;
        }

        return get_debug_type($value);
    }
}
