<?php

declare(strict_types=1);

namespace Windwalker\Core\ORM\Cast;

use BcMath\Number;
use Windwalker\ORM\Attributes\CastAttributeInterface;
use Windwalker\ORM\Cast\CompositeCastInterface;
use Windwalker\ORM\Cast\CompositeCastTrait;

use function Windwalker\to_bc_number;

/**
 * Cast a numeric column to BcMath\Number and back.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class BcNumberCast implements CompositeCastInterface
{
    use CompositeCastTrait;

    public function __construct(public bool $nullable = false)
    {
        //
    }

    public function getOptions(): int
    {
        return $this->nullable
            ? CastAttributeInterface::NULLABLE | CastAttributeInterface::EMPTY_STRING_TO_NULL
            : 0;
    }

    public function hydrate(mixed $value): ?Number
    {
        return to_bc_number($value);
    }

    public function extract(mixed $value): ?string
    {
        $number = to_bc_number($value);

        return $number === null ? null : (string) $number;
    }

    public function serialize(mixed $data): ?string
    {
        if ($this->nullable && $data === '') {
            return null;
        }

        return $this->extract($data);
    }
}
