<?php

declare(strict_types=1);

namespace Windwalker\Core\Auth;

class NullUserAuthAdapter implements UserAuthAdapterInterface
{
    #[\Override]
    public function isLogin(): bool
    {
        return false;
    }

    #[\Override]
    public function load(mixed $conditions = null): ?object
    {
        return null;
    }

    #[\Override]
    public function getCurrent(): ?object
    {
        return null;
    }

    #[\Override]
    public function setCurrent(?object $user): static
    {
        return $this;
    }

    #[\Override]
    public function isExists(mixed $conditions): bool
    {
        return false;
    }

    #[\Override]
    public function can(\UnitEnum|string $policy, mixed $user = null, ...$args): bool
    {
        return false;
    }
}
