<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Auth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Auth\NullUserAuthAdapter;

class NullUserAuthAdapterTest extends TestCase
{
    #[Test]
    public function nullAdapterBehavesAsGuest(): void
    {
        $adapter = new NullUserAuthAdapter();

        $this->assertFalse($adapter->isLogin());
        $this->assertFalse($adapter->isExists(['id' => 1]));
        $this->assertFalse($adapter->can('foo'));
        $this->assertNull($adapter->load(1));
        $this->assertIsObject($adapter->getCurrent());
    }
}
