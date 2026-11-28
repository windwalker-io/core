<?php

declare(strict_types=1);

namespace Windwalker\Core\Router\Exception;

use LogicException;

/**
 * The DuplicateRouteException class.
 */
class DuplicateRouteException extends LogicException
{
    public static function forName(string $name): static
    {
        return new static(sprintf('Route name "%s" is already registered.', $name));
    }
}
