<?php

declare(strict_types=1);

namespace Windwalker\Core\Schedule;

use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Component\Lock\LockFactory;

/**
 * Scheduled-minute claim backed by a Symfony LockFactory.
 *
 * The store must support TTL and keep locks after the Lock object is destroyed, such as Redis or PDO stores.
 * Do not use FlockStore or connection-bound stores.
 */
class SchedulerClaim implements SchedulerClaimInterface
{
    /**
     * @param  string  $namespace  Must be identical on every host of the same application.
     *                             Set it if other applications or environments share the store.
     */
    public function __construct(
        private LockFactory $factory,
        private string $namespace = '',
        private int $retention = 86400
    ) {
        if ($retention <= 0) {
            throw new InvalidArgumentException('Scheduler claim retention must be positive.');
        }
    }

    public function claim(ScheduleEvent $event, DateTimeImmutable $scheduledAt): bool
    {
        $minute = (int) floor($scheduledAt->getTimestamp() / 60);

        // Never released: the claim lives until the TTL expires.
        return $this->factory->createLock(
            'scheduler:claim:' . $this->namespace . ':' . $event->getName() . ':' . $minute,
            ttl: $this->retention,
            autoRelease: false
        )
            ->acquire(blocking: false);
    }
}
