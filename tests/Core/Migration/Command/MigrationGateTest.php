<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Migration\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command as ConsoleCommand;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Windwalker\Console\IO;
use Windwalker\Console\IOInterface;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Migration\Command\AbstractMigrationCommand;

#[CoversClass(AbstractMigrationCommand::class)]
class MigrationGateTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['DB_MIGRATION_GATE'], $_SERVER['DB_MIGRATION_PASSCODE']);
    }

    public static function gateProvider(): array
    {
        // gate, custom passcode, options, typed answer, expected
        return [
            'default asks and accepts y' => ['', null, [], 'y', true],
            'default asks and rejects' => ['', null, [], 'n', false],
            'allow' => ['allow', null, [], '', true],
            'ask with force' => ['ask', null, ['--force' => true], '', true],
            'passcode typed app name' => ['passcode', null, [], 'Acme', true],
            'passcode typed wrong' => ['passcode', null, [], 'y', false],
            'passcode ignores force' => ['passcode', null, ['--force' => true], '', false],
            'passcode option' => ['passcode', null, ['--passcode' => 'Acme'], '', true],
            'passcode wrong option' => ['passcode', null, ['--passcode' => 'foo'], 'Acme', false],
            'custom passcode' => ['passcode', 'GO', [], 'GO', true],
            'custom passcode replaces app name' => ['passcode', 'GO', [], 'Acme', false],
            'deny ignores force and passcode' => ['deny', null, ['--force' => true, '--passcode' => 'Acme'], 'y', false],
            'invalid value' => ['alow', null, ['--force' => true], 'y', false],
        ];
    }

    #[Test]
    #[DataProvider('gateProvider')]
    public function gate(string $gate, ?string $passcode, array $options, string $answer, bool $expected): void
    {
        $_SERVER['DB_MIGRATION_GATE'] = $gate;
        $_SERVER['DB_MIGRATION_PASSCODE'] = (string) $passcode;

        $app = $this->createStub(ApplicationInterface::class);
        $app->method('getAppName')->willReturn('Acme');

        $command = new class () extends AbstractMigrationCommand {
            public function check(ApplicationInterface $app, IOInterface $io): bool
            {
                $this->app = $app;

                return $this->confirm($io);
            }

            public function execute(IOInterface $io): int
            {
                return 0;
            }
        };

        $consoleCommand = new ConsoleCommand('mig:test');
        $consoleCommand->setHelperSet(new HelperSet([new QuestionHelper()]));
        $command->configure($consoleCommand);

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $answer . "\n");
        rewind($stream);

        $input = new ArrayInput($options, $consoleCommand->getDefinition());
        $input->setStream($stream);

        $io = new IO($input, new BufferedOutput(), $consoleCommand);

        self::assertSame($expected, $command->check($app, $io));
    }
}
