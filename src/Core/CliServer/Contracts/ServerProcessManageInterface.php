<?php

declare(strict_types=1);

namespace Windwalker\Core\CliServer\Contracts;

interface ServerProcessManageInterface
{
    public function isRunning(): bool;

    public function stopServer(bool $graceful = false, int $timeout = 30): bool;

    public function reloadServer(): bool;

    public function clearStateFile(): bool;
}
