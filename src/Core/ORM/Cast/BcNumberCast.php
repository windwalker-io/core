<?php

declare(strict_types=1);

namespace Windwalker\Core\ORM\Cast;

use BcMath\Number;
use Windwalker\ORM\Cast\CastInterface;

use function Windwalker\to_bc_number;

/**
 * Cast a numeric column to BcMath\Number and back.
 */
class BcNumberCast implements CastInterface
{
    public function hydrate(mixed $value): ?Number
    {
        return to_bc_number($value);
    }

    public function extract(mixed $value): ?string
    {
        $number = to_bc_number($value);

        return $number === null ? null : (string) $number;
    }
}
