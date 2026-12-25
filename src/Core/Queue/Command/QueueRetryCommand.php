<?php

declare(strict_types=1);

namespace Windwalker\Core\Queue\Command;

use InvalidArgumentException;
use JsonException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Windwalker\Console\CommandInterface;
use Windwalker\Console\CommandWrapper;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Console\ConsoleApplication;
use Windwalker\Queue\Failer\QueueFailerInterface;
use Windwalker\Queue\Queue;
use Windwalker\Utilities\TypeCast;

/**
 * The QueueRestartCommand class.
 */
#[CommandWrapper(
    description: 'Retry failed jobs.'
)]
class QueueRetryCommand implements CommandInterface
{
    public function __construct(protected ConsoleApplication $app) {}

    /**
     * configure
     *
     * @param  Command  $command
     *
     * @return  void
     */
    public function configure(Command $command): void
    {
        $command->addArgument(
            'ids',
            InputArgument::IS_ARRAY,
            'Job IDs. Supports numeric ranges, e.g. "5" "10-20".'
        );
        $command->addOption(
            'delay',
            'd',
            InputOption::VALUE_REQUIRED,
            'Delay time for failed job to wait next run.',
            '0'
        );
        $command->addOption(
            'all',
            'a',
            InputOption::VALUE_NONE,
            'Retry all failed jobs (or all matched jobs if filters are given).',
        );
        $command->addOption(
            'failer',
            null,
            InputOption::VALUE_REQUIRED,
            'Failer connection.',
        );
        $command->addOption(
            'since',
            null,
            InputOption::VALUE_REQUIRED,
            'Only jobs failed at or after this time, e.g. "2026-01-01" or "-2 hours".',
        );
        $command->addOption(
            'until',
            null,
            InputOption::VALUE_REQUIRED,
            'Only jobs failed at or before this time.',
        );
        $command->addOption(
            'channel',
            'c',
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Only jobs of this channel (queue). Can be repeated.',
        );
        $command->addOption(
            'connection',
            'C',
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Only jobs of this queue connection. Can be repeated.',
        );
        $command->addOption(
            'exception',
            'e',
            InputOption::VALUE_REQUIRED,
            'Only jobs whose exception message contains this text.',
        );
        $command->addOption(
            'job',
            'j',
            InputOption::VALUE_REQUIRED,
            'Only jobs whose body contains this text (e.g. a job class name).',
        );
        $command->addOption(
            'limit',
            'l',
            InputOption::VALUE_REQUIRED,
            'Retry at most N jobs (oldest first).',
        );
        $command->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Only list matched jobs, do not retry them.',
        );
    }

    /**
     * Executes the current command.
     *
     * @param  IOInterface  $io
     *
     * @return  int                          Return 0 is success, 1-255 is failure.
     * @throws  JsonException
     * @throws  ContainerExceptionInterface
     * @throws  NotFoundExceptionInterface
     */
    public function execute(IOInterface $io): int
    {
        $failerName = $io->getOption('failer');
        $failer = $this->app->retrieve(QueueFailerInterface::class, tag: $failerName);

        $delay = (int) $io->getOption('delay');
        $dryRun = (bool) $io->getOption('dry-run');
        $idArgs = $io->getArgument('ids');

        $since = $this->parseTime($io->getOption('since'), '--since');
        $until = $this->parseTime($io->getOption('until'), '--until');
        $channels = $io->getOption('channel');
        $connections = $io->getOption('connection');
        $exception = $io->getOption('exception');
        $job = $io->getOption('job');
        $limit = $io->getOption('limit');

        $hasFilter = $since !== null || $until !== null || $channels !== [] || $connections !== []
            || $exception !== null || $job !== null || $limit !== null;

        if ($idArgs === [] && !$hasFilter && !$io->getOption('all')) {
            throw new InvalidArgumentException(
                'Please provide IDs, a filter option, or use --all option.'
            );
        }

        $items = $this->collect($failer, $idArgs);

        $matched = [];

        foreach ($items as $item) {
            $created = isset($item['created']) ? strtotime((string) $item['created']) : false;

            if ($since !== null && ($created === false || $created < $since)) {
                continue;
            }

            if ($until !== null && ($created === false || $created > $until)) {
                continue;
            }

            if ($channels !== [] && !in_array($item['channel'] ?? null, $channels, true)) {
                continue;
            }

            if ($connections !== [] && !in_array($item['connection'] ?? null, $connections, true)) {
                continue;
            }

            if ($exception !== null && !str_contains((string) ($item['exception'] ?? ''), $exception)) {
                continue;
            }

            if ($job !== null && !str_contains((string) ($item['body'] ?? ''), $job)) {
                continue;
            }

            $matched[] = $item;
        }

        usort(
            $matched,
            static fn($a, $b) => strcmp((string) ($a['created'] ?? ''), (string) ($b['created'] ?? ''))
        );

        if ($limit !== null) {
            $matched = array_slice($matched, 0, max(0, (int) $limit));
        }

        foreach ($matched as $item) {
            $id = $item['id'];
            $connection = $item['connection'] ?? null;

            if (!$dryRun) {
                $queue = $this->app->retrieve(Queue::class, tag: $connection);

                $queue->pushRaw($item['body'], $delay, $item['channel']);

                $failer->remove($id);
            }

            $io->writeln(
                sprintf(
                    '%s failed-job: <info>%s</info> to connection: <info>%s</info> '
                    . 'queue: <comment>%s</comment>',
                    $dryRun ? 'Matched' : 'Resend',
                    $id,
                    $connection,
                    $item['channel']
                )
            );
        }

        $io->writeln(sprintf('%s %d job(s).', $dryRun ? 'Matched' : 'Retried', count($matched)));

        return 0;
    }

    /**
     * @param  list<string>  $idArgs
     *
     * @return  list<array{id: int|string, channel: string, body: string, connection?: string|null, exception?: string|null, created?: string|null}>
     */
    protected function collect(QueueFailerInterface $failer, array $idArgs): array
    {
        if ($idArgs === []) {
            return array_map(
                static fn(array|object $item): array => TypeCast::toArray($item),
                iterator_to_array($failer->all(), false)
            );
        }

        $items = [];
        $ranges = [];

        foreach ($idArgs as $arg) {
            $arg = (string) $arg;

            if (preg_match('/^(\d+)-(\d+)$/', $arg, $m)) {
                $ranges[] = [(int) min($m[1], $m[2]), (int) max($m[1], $m[2])];
                continue;
            }

            // Non-numeric string/UUID ids may contain "-", so look them up exactly.
            $item = $failer->get($arg);

            if ($item !== null) {
                $items[(string) $item['id']] = $item;
            }
        }

        if ($ranges !== []) {
            foreach ($failer->all() as $item) {
                $item = TypeCast::toArray($item);
                $id = $item['id'];

                if (!is_numeric($id)) {
                    continue;
                }

                foreach ($ranges as [$min, $max]) {
                    if ($id >= $min && $id <= $max) {
                        $items[(string) $id] = $item;
                        break;
                    }
                }
            }
        }

        return array_values($items);
    }

    protected function parseTime(?string $time, string $option): ?int
    {
        if ($time === null) {
            return null;
        }

        $ts = strtotime($time);

        if ($ts === false) {
            throw new InvalidArgumentException("Invalid time for $option: $time");
        }

        return $ts;
    }
}
