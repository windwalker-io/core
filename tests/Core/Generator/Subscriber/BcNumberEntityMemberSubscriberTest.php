<?php

declare(strict_types=1);

namespace Windwalker\Tests\Core\Generator\Subscriber;

use BcMath\Number;
use PhpParser\Node;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Windwalker\Core\Generator\Builder\EntityMemberBuilder;
use Windwalker\Core\Generator\Event\BuildEntityHookEvent;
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
        self::assertSame('BcNumberCast', $prop->attrGroups[0]->attrs[0]->name->toString());
        self::assertSame('nullable', $prop->attrGroups[0]->attrs[0]->args[0]->name->toString());
        self::assertSame(Number::class, $prop->getAttribute('fullType'));
    }

    #[Test]
    public function buildSetHookRoundsDecimalColumnsToColumnScale(): void
    {
        $prop = new Node\Stmt\Property(Node\Stmt\Class_::MODIFIER_PUBLIC, [new Node\PropertyItem('amount')]);
        $event = new BuildEntityHookEvent(
            \PropertyHookType::Set,
            'amount',
            $prop,
            new DbColumn('amount', 'decimal(12,2)', false),
            new Node\Name('Number'),
            new EntityMemberBuilder($this->createStub(EntityMetadata::class)),
        );

        new BcNumberEntityMemberSubscriber()->buildSetHook($event);

        self::assertInstanceOf(Node\Expr\NullsafeMethodCall::class, $event->hook->body->expr);
        self::assertSame(2, $event->hook->body->expr->args[0]->value->value);
    }

    #[Test]
    public function supportsCanBeConfiguredByArrayOrCallback(): void
    {
        $build = function (array|\Closure $supports, string $type): bool {
            $prop = new Node\Stmt\Property(Node\Stmt\Class_::MODIFIER_PUBLIC, [new Node\PropertyItem('total')]);
            $builder = new EntityMemberBuilder($this->createStub(EntityMetadata::class));

            new BcNumberEntityMemberSubscriber(supports: $supports)->buildProperty(
                new BuildEntityPropertyEvent('total', $prop, new DbColumn('total', $type, false), $builder)
            );

            return $prop->type !== null;
        };

        self::assertTrue($build(['int'], 'int'));
        self::assertFalse($build(['int'], 'bigint'));
        self::assertTrue($build(fn(DbColumn $column) => $column->getColumnName() === 'total', 'int'));
        self::assertFalse($build(fn(DbColumn $column) => false, 'bigint'));
    }

    #[Test]
    public function toBcNumberExpandsScientificNotationFloats(): void
    {
        self::assertSame('0.000000015', (string) to_bc_number(1.5E-8));
        self::assertSame('-12500000000000000000', (string) to_bc_number(-1.25E+19));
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
