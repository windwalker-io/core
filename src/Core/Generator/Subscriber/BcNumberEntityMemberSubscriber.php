<?php

declare(strict_types=1);

namespace Windwalker\Core\Generator\Subscriber;

use BcMath\Number;
use PhpParser\Node;
use Windwalker\Core\Generator\Event\BuildEntityHookEvent;
use Windwalker\Core\Generator\Event\BuildEntityPropertyEvent;
use Windwalker\Core\ORM\Cast\BcNumberCast;
use Windwalker\Database\Schema\Ddl\Column;
use Windwalker\Event\Attributes\EventSubscriber;
use Windwalker\Event\Attributes\ListenTo;
use Windwalker\ORM\Attributes\Cast;
use Windwalker\ORM\Attributes\CastNullable;

/**
 * Generates BcMath\Number properties for `bigint` and `decimal` columns when building entities.
 *
 * This is an alternative to BigIntegerEntityMemberSubscriber and BigDecimalEntityMemberSubscriber,
 * do not register them together.
 */
#[EventSubscriber]
class BcNumberEntityMemberSubscriber
{
    /**
     * @param  int             $defaultScale         Scale used when the DB column does not report one.
     * @param  \RoundingMode   $defaultRoundingMode  Rounding mode passed to Number::round() for decimal columns.
     * @param  array|\Closure  $supports             Supported column data types,
     *                                               or a `fn(Column $column): bool` callback.
     */
    public function __construct(
        private int $defaultScale = 4,
        private \RoundingMode $defaultRoundingMode = \RoundingMode::HalfAwayFromZero,
        private array|\Closure $supports = ['bigint', 'decimal'],
    ) {
        if (!extension_loaded('bcmath')) {
            throw new \RuntimeException(
                'Please enable `ext-bcmath` to use BcNumberEntityMemberSubscriber.'
            );
        }
    }

    #[ListenTo(BuildEntityPropertyEvent::class)]
    public function buildProperty(BuildEntityPropertyEvent $event): void
    {
        if (!$this->isNumberColumn($event->column)) {
            return;
        }

        $builder = $event->entityMemberBuilder;
        $nullable = $event->column->getIsNullable();
        $prop = $event->prop;

        $builder->addUse(Number::class);
        $builder->addUse(BcNumberCast::class);

        $typeNode = new Node\Name('Number');
        $prop->type = $nullable ? new Node\NullableType($typeNode) : $typeNode;
        $prop->props[0]->default = $nullable ? new Node\Expr\ConstFetch(new Node\Name('null')) : null;

        if ($nullable) {
            $builder->addUse(CastNullable::class);
            $attr = $builder->attribute(
                'CastNullable',
                new Node\Expr\ClassConstFetch(new Node\Name('BcNumberCast'), 'class')
            );
        } else {
            $builder->addUse(Cast::class);
            $attr = $builder->attribute(
                'Cast',
                new Node\Expr\ClassConstFetch(new Node\Name('BcNumberCast'), 'class')
            );
        }

        $prop->attrGroups[] = $builder->attributeGroup($attr);
        $prop->setAttribute('fullType', Number::class);
    }

    #[ListenTo(BuildEntityHookEvent::class)]
    public function buildSetHook(BuildEntityHookEvent $event): void
    {
        if (!$event->isSet || $event->hook || !$this->isNumberColumn($event->column)) {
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

        if ($event->column->getDataType() === 'decimal') {
            $convert = new Node\Expr\NullsafeMethodCall(
                $convert,
                'round',
                [
                    new Node\Arg(
                        new Node\Scalar\LNumber($event->column->getNumericScale() ?? $this->defaultScale)
                    ),
                    new Node\Arg(
                        new Node\Expr\ClassConstFetch(
                            new Node\Name\FullyQualified(\RoundingMode::class),
                            $this->defaultRoundingMode->name
                        )
                    ),
                ]
            );
        }

        $assign = new Node\Expr\Assign(
            new Node\Expr\PropertyFetch(new Node\Expr\Variable('this'), $event->propName),
            $convert
        );

        $event->hook = $builder->createHookNode(new Node\UnionType($types), $assign);
    }

    private function isNumberColumn(?Column $column): bool
    {
        if ($column === null) {
            return false;
        }

        if ($this->supports instanceof \Closure) {
            return (bool) ($this->supports)($column);
        }

        return in_array($column->getDataType(), $this->supports, true);
    }
}
