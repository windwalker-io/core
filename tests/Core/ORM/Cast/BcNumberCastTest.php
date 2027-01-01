<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\ORM\Cast;

use BcMath\Number;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Attributes\AttributeType;
use Windwalker\Core\ORM\Cast\BcNumberCast;
use Windwalker\Database\DatabaseFactory;
use Windwalker\ORM\Attributes\CastNullable;
use Windwalker\ORM\Attributes\Column;
use Windwalker\ORM\Attributes\PK;
use Windwalker\ORM\Attributes\Table;

#[RequiresPhpExtension('bcmath')]
#[RequiresPhpExtension('pdo_sqlite')]
class BcNumberCastTest extends TestCase
{
    #[Test]
    public function ormRoundTripAcceptsNumberFloatAndNull(): void
    {
        $db = new DatabaseFactory()->create('pdo_sqlite', ['database' => ':memory:']);
        $db->execute('CREATE TABLE bc_numbers (id INTEGER PRIMARY KEY, amount decimal(12,2))');
        $orm = $db->orm();

        $orm->createOne(BcNumberCastStub::class, ['id' => 1, 'amount' => new Number('3.5')]);

        // SQLite returns decimals as float.
        $row = $db->prepare('SELECT * FROM bc_numbers')->get()->dump();
        $entity = $orm->hydrateEntity($row, new BcNumberCastStub());

        self::assertSame('3.5', (string) $entity->amount);

        $orm->updateOne(BcNumberCastStub::class, ['id' => 1, 'amount' => 4.25]);

        self::assertEquals(4.25, $db->prepare('SELECT amount FROM bc_numbers')->result());
        self::assertNull($orm->hydrateEntity(['id' => 1, 'amount' => null], new BcNumberCastStub())->amount);
    }

    #[Test]
    public function registeredAttributeCastsPropertyAndEmptyStringToNull(): void
    {
        $db = new DatabaseFactory()->create('pdo_sqlite', ['database' => ':memory:']);
        $orm = $db->orm();
        $orm->getAttributesResolver()->registerAttribute(BcNumberCast::class, AttributeType::PROPERTIES);

        $entity = $orm->hydrateEntity(['id' => 1, 'amount' => 3.5], new BcNumberAttributeStub());

        self::assertSame('3.5', (string) $entity->amount);
        self::assertSame('3.5', $orm->extractEntity($entity)['amount']);
        self::assertNull($orm->hydrateEntity(['id' => 1, 'amount' => ''], new BcNumberAttributeStub())->amount);
    }
}

#[Table('bc_numbers')]
class BcNumberAttributeStub
{
    #[Column('id'), PK]
    public ?int $id = null;

    #[Column('amount'), BcNumberCast(nullable: true)]
    public ?Number $amount = null;
}

#[Table('bc_numbers')]
class BcNumberCastStub
{
    #[Column('id'), PK]
    public ?int $id = null;

    #[Column('amount'), CastNullable(BcNumberCast::class)]
    public ?Number $amount = null;
}
