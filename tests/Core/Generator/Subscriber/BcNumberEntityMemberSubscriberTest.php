<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Generator\Subscriber;

use BcMath\Number;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Generator\Builder\EntityMemberBuilder;
use Windwalker\Core\Generator\Event\BuildEntityPropertyEvent;
use Windwalker\Core\Generator\Subscriber\BcNumberEntityMemberSubscriber;
use Windwalker\Database\Schema\Ddl\Column as DbColumn;
use Windwalker\ORM\Metadata\EntityMetadata;

use function Windwalker\must_bc_number;
use function Windwalker\to_bc_number;
use function Windwalker\try_bc_number;

/**
 * Covers BcNumberEntityMemberSubscriber and the helper used by its set hook.
 */
#[RequiresPhpExtension('bcmath')]
class BcNumberEntityMemberSubscriberTest extends TestCase
{
    #[Test]
    public function buildPropertyCreatesNullableNumber(): void
    {
        $prop = new Node\Stmt\Property(Node\Stmt\Class_::MODIFIER_PUBLIC, [new Node\PropertyItem('total')]);
        $builder = new EntityMemberBuilder($this->createStub(EntityMetadata::class));

        new BcNumberEntityMemberSubscriber()->buildProperty(
            new BuildEntityPropertyEvent('total', $prop, new DbColumn('total', 'bigint', true), $builder)
        );

        self::assertSame('Number', $prop->type->type->toString());
        self::assertSame('CastNullable', $prop->attrGroups[0]->attrs[0]->name->toString());
        self::assertSame(Number::class, $prop->getAttribute('fullType'));
    }

    #[Test]
    public function bcNumberHelpersHandleNullAndInvalidValues(): void
    {
        self::assertSame('18446744073709551615', (string) must_bc_number('18446744073709551615'));
        self::assertNull(to_bc_number(null));
        self::assertNull(try_bc_number('abc'));
        self::assertNull(try_bc_number([]));

        foreach ([null, '', 'abc'] as $value) {
            try {
                must_bc_number($value);
                self::fail('Expected ValueError for ' . var_export($value, true));
            } catch (\ValueError) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
