<?php

declare(strict_types=1);

namespace Windwalker\Core\Schedule;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * Scheduler lock backed by any Symfony LockFactory.
 */
class SchedulerLock implements SchedulerLockInterface
{
    /**
     * @param  string  $namespace  Must be identical on every host of the same application.
     *                             Set it if other applications or environments share the store.
     */
    public function __construct(private LockFactory $factory, private string $namespace = '') {}

    public function createLock(ScheduleEvent $event): LockInterface
    {
        return $this->factory->createLock(
            'scheduler:' . $this->namespace . ':' . $event->getName(),
            ttl: null
        );
    }
}
