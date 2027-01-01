<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Windwalker\Cache\CachePool;
use Windwalker\Cache\Storage\ArrayStorage;
use Windwalker\Cache\TaggedCachePool;
use Windwalker\Console\IO;
use Windwalker\Core\Application\ApplicationInterface;
use Windwalker\Core\Command\CachePurgeCommand;
use Windwalker\Filesystem\FileObject;

#[CoversClass(CachePurgeCommand::class)]
class CachePurgeCommandTest extends TestCase
{
    /** @var array<string, CachePool> */
    private array $pools;

    private string $root = '';

    protected function setUp(): void
    {
        $this->pools = [
            'plain' => new CachePool(new ArrayStorage(0)),
            'tagged' => new TaggedCachePool(new ArrayStorage(0)),
        ];
    }

    #[Test]
    public function deletesOnlyGivenKeys(): void
    {
        $this->pools['plain']->set('a', 1);
        $this->pools['plain']->set('b', 2);

        [$code] = $this->runCommand(['profiles' => ['plain'], '--key' => ['a']]);

        self::assertSame(0, $code);
        self::assertFalse($this->pools['plain']->has('a'));
        self::assertTrue($this->pools['plain']->has('b'));
    }

    #[Test]
    public function invalidatesTagsAndSkipsUntaggedPoolsWhenPurgingAll(): void
    {
        $this->pools['plain']->set('a', 1);
        $this->pools['tagged']->set('a', 1, tags: ['news']);
        $this->pools['tagged']->set('b', 2, tags: ['blog']);

        [$code] = $this->runCommand(['--tag' => ['news']]);

        self::assertSame(0, $code);
        self::assertTrue($this->pools['plain']->has('a'));
        self::assertFalse($this->pools['tagged']->has('a'));
        self::assertTrue($this->pools['tagged']->has('b'));

        [$code] = $this->runCommand(['profiles' => ['plain'], '--tag' => ['news']]);

        self::assertSame(1, $code);
    }

    #[Test]
    public function limitsKeyDeletionToGroup(): void
    {
        $this->pools['plain']->set('a', 1);
        $group = $this->pools['plain']->withGroup('menu');
        $group->set('a', 1);

        // ArrayStorage is copied on withGroup(), so inspect the output instead of the clone.
        [$code, $output] = $this->runCommand(['profiles' => ['plain'], '--group' => ['menu'], '--key' => ['a']]);

        self::assertSame(0, $code);
        self::assertStringContainsString('plain:menu', $output);
        self::assertTrue($this->pools['plain']->has('a'));
    }

    #[Test]
    public function rejectsGroupsWhichEscapeTheGroupScope(): void
    {
        $this->pools['plain']->set('a', 1);

        foreach (['', '/', '..', 'menu/../..', '..\\x', '.'] as $group) {
            [$code] = $this->runCommand(['profiles' => ['plain'], '--group' => [$group]]);

            self::assertSame(1, $code, $group);
        }

        self::assertTrue($this->pools['plain']->has('a'));
    }

    #[Test]
    public function unknownProfileDoesNotFallBackToDefault(): void
    {
        $this->pools['plain']->set('a', 1);

        [$code, $output] = $this->runCommand(['profiles' => ['typo']]);

        self::assertSame(1, $code);
        self::assertStringContainsString('Profile "typo" not found', $output);
        self::assertTrue($this->pools['plain']->has('a'));
    }

    #[Test]
    public function deletesCacheFoldersWithoutLeavingCacheRoot(): void
    {
        $base = sys_get_temp_dir() . '/ww-purge-' . bin2hex(random_bytes(4));
        $this->root = $base . '/cache';

        mkdir($this->root . '/renderer', recursive: true);
        mkdir($this->root . '/global/menu', recursive: true);
        mkdir($base . '/outside');
        touch($base . '/outside/keep');
        touch($this->root . '/.gitignore');
        symlink($base . '/missing', $this->root . '/renderer/dangling');
        symlink($base . '/outside', $this->root . '/link');

        try {
            [$code] = $this->runCommand(['--dir' => ['global/menu']]);

            self::assertSame(0, $code);
            self::assertDirectoryDoesNotExist($this->root . '/global/menu');
            self::assertDirectoryExists($this->root . '/renderer');

            foreach (['../outside', 'link/keep', '.gitignore', '.', ''] as $folder) {
                [$code] = $this->runCommand(['--dir' => [$folder]]);

                self::assertSame(1, $code, $folder);
            }

            [$code] = $this->runCommand(['--dir' => [null]]);

            self::assertSame(0, $code);
            self::assertSame(['.', '..', '.gitignore'], scandir($this->root));
            self::assertFileExists($base . '/outside/keep');
        } finally {
            new FileObject($base)->delete(followLinks: false);
        }
    }

    /**
     * @return  array{int, string}
     */
    private function runCommand(array $input): array
    {
        $app = $this->createStub(ApplicationInterface::class);
        $app->method('config')->willReturnCallback(
            fn(string $name) => $name === 'cache.factories.instances' ? $this->pools : []
        );
        $app->method('retrieve')->willReturnCallback(
            fn(string $id, bool $forceNew, ?string $tag) => $this->pools[$tag]
        );

        $command = new class ($app, $this->root) extends CachePurgeCommand {
            public function __construct(ApplicationInterface $app, private string $root)
            {
                parent::__construct($app);
            }

            protected function getCacheRoot(): string
            {
                return $this->root;
            }
        };
        $definition = new Command('cache:purge');
        $command->configure($definition);
        $output = new BufferedOutput();
        $code = $command->execute(
            new IO(new ArrayInput($input, $definition->getDefinition()), $output, $definition)
        );

        return [$code, $output->fetch()];
    }
}
