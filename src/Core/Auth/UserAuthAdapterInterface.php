<?php

declare(strict_types=1);

namespace Windwalker\Core\Auth;

interface UserAuthAdapterInterface
{
    public function isLogin(): bool;

    public function load(mixed $conditions = null): ?object;

    public function getCurrent(): ?object;

    public function setCurrent(?object $user): static;

    public function isExists(mixed $conditions): bool;

    public function can(string|\UnitEnum $policy, mixed $user = null, ...$args): bool;
}
