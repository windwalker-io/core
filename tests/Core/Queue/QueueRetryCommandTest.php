<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Queue;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Windwalker\Console\IO;
use Windwalker\Core\Console\ConsoleApplication;
use Windwalker\Core\Queue\Command\QueueRetryCommand;
use Windwalker\Data\Collection;
use Windwalker\Queue\Driver\QueueDriverInterface;
use Windwalker\Queue\Failer\QueueFailerInterface;
use Windwalker\Queue\Queue;
use Windwalker\Queue\QueueMessage;

#[CoversClass(QueueRetryCommand::class)]
class QueueRetryCommandTest extends TestCase
{
    #[Test]
    public function collectsNumericRangeWithoutLookingItUpAsAnId(): void
    {
        $jobs = [
            ['id' => 122],
            ['id' => 123],
            ['id' => 456],
            ['id' => 457],
        ];
        $failer = $this->createMock(QueueFailerInterface::class);
        $failer->expects($this->never())->method('get');
        $failer->expects($this->once())->method('all')->willReturn($jobs);
        $command = new class ($this->createStub(ConsoleApplication::class)) extends QueueRetryCommand {
            public function collectJobs(QueueFailerInterface $failer, array $idArgs): array
            {
                return $this->collect($failer, $idArgs);
            }
        };

        $matched = $command->collectJobs($failer, ['123-456']);

        self::assertSame([123, 456], array_column($matched, 'id'));
    }

    #[Test]
    public function allDryRunReadsCollectionAndArrayRecords(): void
    {
        $failer = $this->createMock(QueueFailerInterface::class);
        $failer->method('all')->willReturn((static function () {
            yield new Collection([
                'id' => 123,
                'connection' => 'database',
                'channel' => 'mail',
                'body' => '{}',
                'created' => '2026-01-01 10:00:00',
            ]);
            yield [
                'id' => 456,
                'connection' => 'database',
                'channel' => 'mail',
                'body' => '{}',
                'created' => '2026-01-01 11:00:00',
            ];
        })());
        $failer->expects($this->never())->method('remove');
        $app = $this->createStub(ConsoleApplication::class);
        $app->method('retrieve')->willReturn($failer);
        $command = new QueueRetryCommand($app);
        $definition = new Command('queue:retry');
        $command->configure($definition);
        $output = new BufferedOutput();
        $io = new IO(
            new ArrayInput(['--all' => true, '--dry-run' => true], $definition->getDefinition()),
            $output,
            $definition
        );

        self::assertSame(0, $command->execute($io));
        $text = $output->fetch();
        self::assertStringContainsString('Matched failed-job: 123', $text);
        self::assertStringContainsString('Matched failed-job: 456', $text);
        self::assertStringContainsString('Matched 2 job(s).', $text);
    }

    #[Test]
    public function rangeCollectsCollectionRowsAlongsideExactIdsWithoutDuplicates(): void
    {
        $failer = $this->createMock(QueueFailerInterface::class);
        $failer->expects($this->once())
            ->method('get')
            ->with('job-uuid')
            ->willReturn(['id' => 'job-uuid']);
        $failer->method('all')->willReturn([
            new Collection(['id' => 122]),
            new Collection(['id' => 123]),
            new Collection(['id' => 456]),
            new Collection(['id' => 457]),
            new Collection(['id' => 'job-uuid']),
        ]);
        $command = new class ($this->createStub(ConsoleApplication::class)) extends QueueRetryCommand {
            public function collectJobs(QueueFailerInterface $failer, array $idArgs): array
            {
                return $this->collect($failer, $idArgs);
            }
        };

        $matched = $command->collectJobs($failer, ['job-uuid', '456-123', '123-200']);

        self::assertSame(['job-uuid', 123, 456], array_column($matched, 'id'));
    }

    #[Test]
    public function retryPassesRawBodyToQueueAndRemovesTheFailedJob(): void
    {
        $failer = $this->createMock(QueueFailerInterface::class);
        $failer->method('all')->willReturn([
            new Collection([
                'id' => 123,
                'connection' => 'database',
                'channel' => 'mail',
                'body' => '{"class":"MailJob"}',
            ]),
        ]);
        $failer->expects($this->once())->method('remove')->with(123)->willReturn(true);
        $driver = $this->createMock(QueueDriverInterface::class);
        $driver->expects($this->once())
            ->method('push')
            ->with(self::callback(static function (QueueMessage $message): bool {
                return $message->getBody()['class'] === 'MailJob'
                    && $message->getDelay() === 5
                    && $message->getChannel() === 'mail';
            }))
            ->willReturn('1');
        $queue = new Queue($driver);
        $app = $this->createStub(ConsoleApplication::class);
        $app->method('retrieve')->willReturnCallback(
            static fn(string $id) => $id === QueueFailerInterface::class ? $failer : $queue
        );
        $command = new QueueRetryCommand($app);
        $definition = new Command('queue:retry');
        $command->configure($definition);
        $output = new BufferedOutput();
        $io = new IO(
            new ArrayInput(['--all' => true, '--delay' => '5'], $definition->getDefinition()),
            $output,
            $definition
        );

        self::assertSame(0, $command->execute($io));
        self::assertStringContainsString('Retried 1 job(s).', $output->fetch());
    }

    #[Test]
    public function invalidBodyThrowsWithoutRemovingTheFailedJob(): void
    {
        $failer = $this->createMock(QueueFailerInterface::class);
        $failer->method('all')->willReturn([
            new Collection([
                'id' => 123,
                'connection' => 'database',
                'channel' => 'mail',
                'body' => '{',
            ]),
        ]);
        $failer->expects($this->never())->method('remove');
        $driver = $this->createMock(QueueDriverInterface::class);
        $driver->expects($this->never())->method('push');
        $queue = new Queue($driver);
        $app = $this->createStub(ConsoleApplication::class);
        $app->method('retrieve')->willReturnCallback(
            static fn(string $id) => $id === QueueFailerInterface::class ? $failer : $queue
        );
        $command = new QueueRetryCommand($app);
        $definition = new Command('queue:retry');
        $command->configure($definition);
        $io = new IO(
            new ArrayInput(['--all' => true], $definition->getDefinition()),
            new BufferedOutput(),
            $definition
        );

        $this->expectException(\JsonException::class);
        $command->execute($io);
    }
}
