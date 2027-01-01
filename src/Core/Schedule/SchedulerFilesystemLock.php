<?php

declare(strict_types=1);

namespace Windwalker\Core\Schedule;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Windwalker\Core\Application\PathResolver;

/**
 * Single-host scheduler lock using files under `@temp`.
 */
class SchedulerFilesystemLock extends SchedulerLock
{
    public function __construct(PathResolver $paths, ?string $namespace = null)
    {
        parent::__construct(
            new LockFactory(new FlockStore($paths->resolve('@temp') . DIRECTORY_SEPARATOR . 'scheduler-locks')),
            $namespace ?? hash('sha256', $paths->resolve('@root'))
        );
    }
}
