<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Http;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Http\CoreResponse;
use Windwalker\Http\HeadersBag;
use Windwalker\Http\Response\JsonResponse;
use Windwalker\Http\Response\Response;
use Windwalker\Http\Response\TextResponse;

class CoreResponseTest extends TestCase
{
    #[Test]
    public function jsonMergesBaseAndSuppliedHeaders(): void
    {
        $response = CoreResponse::fromString('', 200, ['X-Base' => 'a'])
            ->json(['ok' => true], 201, ['X-Extra' => 'b']);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('a', $response->getHeaderLine('X-Base'));
        self::assertSame('b', $response->getHeaderLine('X-Extra'));
        self::assertSame('{"ok":true}', (string) $response->getBody());
    }

    #[Test]
    public function suppliedHeaderOverridesBaseHeaderCaseInsensitively(): void
    {
        $response = CoreResponse::fromString('', 200, ['X-Name' => 'old'])
            ->text('hi', null, ['x-name' => 'new']);

        self::assertInstanceOf(TextResponse::class, $response);
        self::assertSame('new', $response->getHeaderLine('X-Name'));
    }

    #[Test]
    public function responseReturnsRequestedResponseForStringBody(): void
    {
        $response = CoreResponse::fromString('', 200)
            ->response('hello', 202, ['X-R' => '1']);

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(202, $response->getStatusCode());
        self::assertSame('1', $response->getHeaderLine('X-R'));
        self::assertSame('hello', (string) $response->getBody());
    }

    #[Test]
    public function emptyKeepsBaseHeaders(): void
    {
        $response = CoreResponse::fromString('', 200, ['X-Base' => 'a'])->empty();

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('a', $response->getHeaderLine('X-Base'));
    }

    #[Test]
    public function headersBagInputMergesWithBaseHeaders(): void
    {
        $bag = new HeadersBag(['X-Name' => 'new'])->withAddedHeader('X-Multi', '1')->withAddedHeader('X-Multi', '2');

        $response = CoreResponse::fromString('', 200, ['X-Name' => 'old', 'X-Base' => 'a'])
            ->json(['ok' => true], 200, $bag);

        self::assertSame('new', $response->getHeaderLine('X-Name'));
        self::assertSame('a', $response->getHeaderLine('X-Base'));
        self::assertSame(['1', '2'], $response->getHeader('X-Multi'));
    }
}
