<?php

declare(strict_types=1);

namespace Windwalker\Core\Generator\Subscriber;

use BcMath\Number;
use PhpParser\Node;
use Windwalker\Core\Generator\Event\BuildEntityHookEvent;
use Windwalker\Core\Generator\Event\BuildEntityPropertyEvent;
use Windwalker\Database\Schema\Ddl\Column;
use Windwalker\Event\Attributes\EventSubscriber;
use Windwalker\Event\Attributes\ListenTo;
use Windwalker\ORM\Attributes\Cast;
use Windwalker\ORM\Attributes\CastNullable;

/**
 * Generates BcMath\Number properties for `bigint` columns when building entities.
 *
 * This is an alternative to BigIntegerEntityMemberSubscriber, register only one of them.
 */
#[EventSubscriber]
class BcNumberEntityMemberSubscriber
{
    #[ListenTo(BuildEntityPropertyEvent::class)]
    public function buildProperty(BuildEntityPropertyEvent $event): void
    {
        if (!self::isBigIntColumn($event->column)) {
            return;
        }

        $builder = $event->entityMemberBuilder;
        $nullable = $event->column->getIsNullable();
        $prop = $event->prop;

        $builder->addUse(Number::class);

        $typeNode = new Node\Name('Number');
        $prop->type = $nullable ? new Node\NullableType($typeNode) : $typeNode;
        $prop->props[0]->default = $nullable ? new Node\Expr\ConstFetch(new Node\Name('null')) : null;

        if ($nullable) {
            $builder->addUse(CastNullable::class);
            $attr = $builder->attribute(
                'CastNullable',
                new Node\Expr\ClassConstFetch(new Node\Name('Number'), 'class')
            );
        } else {
            $builder->addUse(Cast::class);
            $attr = $builder->attribute(
                'Cast',
                new Node\Expr\ClassConstFetch(new Node\Name('Number'), 'class')
            );
        }

        $prop->attrGroups[] = $builder->attributeGroup($attr);
        $prop->setAttribute('fullType', Number::class);
    }

    #[ListenTo(BuildEntityHookEvent::class)]
    public function buildSetHook(BuildEntityHookEvent $event): void
    {
        if (!$event->isSet || $event->hook || !self::isBigIntColumn($event->column)) {
            return;
        }

        $builder = $event->entityMemberBuilder;

        $builder->addUse(Number::class);

        // The hook must accept null so it stays compatible with nullable properties.
        $types = [
            new Node\Name('Number'),
            new Node\Identifier('string'),
            new Node\Identifier('float'),
            new Node\Identifier('int'),
            new Node\Identifier('null'),
        ];

        $value = new Node\Expr\Variable('value');
        $convert = new Node\Expr\FuncCall(
            new Node\Name\FullyQualified('Windwalker\to_bc_number'),
            [new Node\Arg($value)]
        );

        $assign = new Node\Expr\Assign(
            new Node\Expr\PropertyFetch(new Node\Expr\Variable('this'), $event->propName),
            $convert
        );

        $event->hook = $builder->createHookNode(new Node\UnionType($types), $assign);
    }

    private static function isBigIntColumn(?Column $column): bool
    {
        if ($column === null || $column->getDataType() !== 'bigint') {
            return false;
        }

        self::requireBcmath();

        return true;
    }

    private static function requireBcmath(): void
    {
        if (!class_exists(Number::class)) {
            throw new \RuntimeException(
                'Please enable `ext-bcmath` to support BcMath\Number columns.'
            );
        }
    }
}
