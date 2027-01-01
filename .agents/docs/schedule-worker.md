# Schedule worker

`Windwalker\Core\Schedule\SchedulerRunner` runs the configured `schedules` routes
in a resident process without requiring system CRON or `windwalker/queue`.
The host application must install `dragonmantank/cron-expression ^3.1`, as
required by `schedule:run`.

```sh
php windwalker schedule:worker
php windwalker schedule:worker cleanup reports --tags=maintenance --tz=UTC
php windwalker schedule:worker --once
php windwalker schedule:worker --lifetime=3600 --max-runs=60
php windwalker schedule:worker -v
php windwalker schedule:worker -vv
```

On startup, the command displays its PID, stop instruction and a table of
names, tags, timezone, polling interval, run/lifetime limits and single-run mode,
even without `-v`. Normal operation afterward is silent by default.
`-v` shows lifecycle messages, event dispatch and completion with elapsed time. `-vv` additionally
shows each minute tick and the shutdown reason and tick count. Errors remain
visible without verbosity flags; logging and lifecycle events are unaffected.
Standard `--quiet` and `--silent` options still suppress startup information.

The worker checks the current minute immediately on startup, then polls once
per second and dispatches due events once per observed minute. Names and tags
use the same filtering rules as `schedule:run`. `--once` still checks CRON
expressions; it does not force events to run.

Events execute sequentially through the application container. Exceptions are
logged and reported, and the event's `catch()` callback receives the exception.
An unhandled event failure does not prevent subsequent events from running;
an exception thrown by the error callback stops the worker.

Resident `schedule:worker` and `queue:worker` terminate with exit code **1**
after connection timeouts, lost connections, server shutdowns, or
communication failures (including MySQL 2002/2006/2013 and SQLSTATE connection
errors) escape the database driver's existing single reconnect/retry.
The error is logged and a warning is displayed before immediate process shutdown.
The workers do not call `disconnectAll()`, reset adapters, sleep, or retry in-process.
Syntax errors, constraint failures, deadlocks and authentication errors are not
shutdown triggers. `--once` retains its existing failure behavior.

Shutdown does not settle the current queue job through the failed connection;
its reservation timeout and existing retry/attempt rules determine redelivery.
Schedule tasks are not replayed: existing minute claims remain, and subsequent
tasks in that process do not run. Immediate `exit(1)` does not unwind PHP `finally`
blocks or emit remaining lifecycle events; OS-owned locks are released on exit.
Database connection failures in polling, task handlers, initialization and
tick/error callbacks also trigger shutdown. Other errors retain their original handling.

Supervisor or another external process manager must restart the process.
For Supervisor, use `autorestart=unexpected` with `exitcodes=0`, or `autorestart=true`.
Configure `startsecs` and `startretries` for database outages during startup;
repeated startup failures can enter `FATAL` rather than retry forever.

`--max-runs` counts minute ticks, including ticks with no matching events.
`--lifetime` uses elapsed monotonic time. Both limits default to unlimited and
must be non-negative integers. They are checked between ticks, not during a
running event.

On platforms with `pcntl`, SIGINT and SIGTERM request a graceful stop after
the current event. Without `pcntl`, use the limits or process-manager shutdown.
PHP callers can use `$worker->stop()` and forward output with
`$worker->setMessageOutput($output)`.

Use a process manager such as Supervisor or systemd to keep the command running
in the background and restart it after failures or deployments. The command
does not daemonize itself. Schedule definitions are loaded once; restart the
process after changing routes or code. Multiple workers and system CRON's
`schedule:run` share task locks and minute claims when configured with the
same application namespace and storage.

If a task spans multiple minutes, intervening minutes are skipped rather than
replayed. The worker is not a durable job queue and does not guarantee delivery
of events missed while stopped.

If the wall clock moves backwards, dispatch waits until it passes the last
processed minute, so previously processed minutes are not repeated.

## Task locks

`ScheduleService::runEvent()` creates a fresh Symfony lock for each invocation
through `SchedulerLockInterface`, calls `acquire(blocking: false)`, and releases
it in `finally`. This protects both `schedule:worker` and `schedule:run`.
Handler return values are preserved; acquisition and release errors propagate.
The lock covers the handler, not the subsequent lifecycle listeners or `catch()`.
Lock contention skips the task instead of waiting or invoking its `catch()`.

The default `SchedulerFilesystemLock` uses Symfony `FlockStore` under
`@temp/scheduler-locks`, with an application-root namespace and the schedule name
as resource identity. All processes must use the same root and lock directory.
Files must remain in place while workers are running; do not purge this directory.
Flock locks do not expire and are released by the OS when the process exits.
This is a local-host default, not a distributed lock.

As with other synchronous handlers, background work dispatched by the handler
requires its own job-level protection.

To use another Symfony store, bind `SchedulerLock` with your own `LockFactory`
in the host application's `di.config.php`:

```php
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\RedisStore;
use Windwalker\Core\Schedule\SchedulerLock;
use Windwalker\Core\Schedule\SchedulerLockInterface;

'bindings' => [
    SchedulerLockInterface::class => fn() => new SchedulerLock(
        new LockFactory(new RedisStore($redis, 3600)),
        namespace: 'my-app' // Must be identical on every host.
    ),
],
```

To customize each lock, implement
`SchedulerLockInterface::createLock(ScheduleEvent $event): LockInterface` and
override its binding:

```php
'bindings' => [
    \Windwalker\Core\Schedule\SchedulerLockInterface::class => \App\Schedule\CustomSchedulerLock::class,
],
```

The implementation owns its Symfony `LockFactory`, store, resource namespace,
TTL and logger. Return a new, unacquired lock per call; Core manages non-blocking
acquisition and release. For expiring distributed stores, choose a TTL longer
than the handler runtime; the synchronous runner does not automatically renew it.
The `namespace` of `SchedulerLock` and `SchedulerClaim` defaults to an empty
string. Set it when other applications or environments share the same store,
otherwise tasks with the same name block each other. The filesystem classes
default to a hash of the application root path.

## Scheduled-minute claims

After acquiring the task lock, `ScheduleService` calls
`SchedulerClaimInterface::claim(ScheduleEvent $event, DateTimeImmutable $scheduledAt): bool`.
Only the winner executes the handler. An existing claim skips this invocation;
backend exceptions are failures, not skips. Claims remain after success or failure.
The task lock is released even when the claim is already taken or its store fails.

The identity is application namespace, unique schedule name and the scheduled
UTC minute (`floor(timestamp / 60)`). The worker passes its tick time to every
task, so long handlers cannot change later tasks' claim identity.
`schedule:run` likewise snapshots one time for both filtering and claiming;
`--clock` (or deprecated `--time`) supplies an explicit time.
`--test` bypasses CRON matching, not locks or claims.
Direct `runEvent()` calls may supply the scheduled time as their second argument;
otherwise the current Core clock is captured before acquisition.

The default `SchedulerFilesystemClaim` stores a per-task JSON ledger under
`@temp/scheduler-claims`, protected by a short blocking Flock guard and updated
via atomic file replacement. Expired entries are pruned on the next successful
claim. Retention defaults to 24 hours from acquisition, measured independently
of the scheduled time. Its constructor accepts `retention` (seconds) and
`namespace`; by default the namespace is derived from the application root.
Do not purge claim or guard files while workers are running. Removing claim
data permits previously claimed minutes to run again.

Both defaults are single-host. Replacing **only** `SchedulerLockInterface`
with Redis/database locks does not provide cross-host minute deduplication:
replace `SchedulerClaimInterface` with a shared atomic store too.

`SchedulerClaim` accepts your own `LockFactory`. It acquires a lock per minute
with `retention` as TTL and never releases it. The store must therefore expire
by TTL and survive the Lock object, such as `RedisStore` or `PdoStore`. Do not
use `FlockStore`, `SemaphoreStore` or connection-bound stores (`MysqlStore`,
`PostgreSqlStore`, `ZookeeperStore`); they cannot retain claims.

```php
'bindings' => [
    SchedulerClaimInterface::class => fn() => new SchedulerClaim(
        new LockFactory(new RedisStore($redis)),
        namespace: 'my-app' // Must be identical on every host.
    ),
],
```

Custom implementations must return `false` only for a duplicate claim, and
throw on backend errors. All hosts must use identical application/task
identities and a common store, regardless of deployment paths. Keep host clocks
synchronized.
Retention must cover the supported delay/retry window; after expiration,
an old minute can be claimed again.

This guarantees at most one execution attempt per minute **within retention**,
not exactly-once delivery. A process crash after claiming can lose that attempt.
Use durable dispatch, retries and idempotent handlers when delivery matters.
Direct PHP construction of `ScheduleService` requires both lock and claim
dependencies.

## PHP runner options

`SchedulerRunner::run()` accepts a `SchedulerOptions` object instead of
individual arguments. Like queue options, its typed public properties can be
set through named constructor arguments or assigned before calling the runner.

```php
use Windwalker\Core\Schedule\SchedulerOptions;

$options = new SchedulerOptions(
    lifetime: 3600,
    names: ['cleanup'],
    tags: ['maintenance'],
    timezone: 'UTC',
    once: false,
    maxRuns: 60
);
$runner->run($options);
```

`$runner->run()` creates fresh default options (unlimited lifetime/runs, all
names/tags, default timezone, resident mode). The runner snapshots options at
startup; changes to the options object during execution apply only to later runs.
CLI options and startup information are built from the same options object.

## Lifecycle events

Events live in `Windwalker\Core\Schedule\Event` and can be observed with
`$runner->on(EventClass::class, $listener)` or `$runner->subscribe($subscriber)`.
`schedule:worker` also forwards them to the application's event dispatcher.
Existing message-output events remain available.

| Event | Payload / timing |
|-------|------------------|
| `StartEvent` | `runner`, `schedule`; once per run after definitions are loaded |
| `LoopStartEvent` | `runner`, `time`, `run` (1-based); once per minute tick, including empty ticks |
| `BeforeScheduleRunEvent` | `runner`, `scheduleEvent`, `time`; only for selected due events |
| `AfterScheduleRunEvent` | Same context plus handler `result` and `duration` in seconds; success only |
| `ScheduleFailureEvent` | Same context plus `exception` and `duration`; after logging, before `catch()` |
| `ScheduleSkippedEvent` | `runner`, `scheduleEvent`, `time`, `reason` (`ScheduleSkipReason::LOCKED` or `CLAIMED`); no success/failure event or `catch()` |
| `LoopEndEvent` | `runner`, `time`, `run`, nullable `exception`; emitted even if the tick throws |
| `StopEvent` | `runner`, `reason`, attempted tick count `runs`, nullable `exception`; after cleanup |

```php
use Windwalker\Core\Schedule\Event\AfterScheduleRunEvent;

$runner->on(AfterScheduleRunEvent::class, static function (AfterScheduleRunEvent $event) use ($output) {
    $output->writeln(sprintf('%s completed in %.3fs', $event->scheduleEvent->getName(), $event->duration));
});
```

Payload properties are read-only observations, not handler replacement hooks.
Listeners may request shutdown with `$event->runner->stop('Custom reason.')`.
A before-run listener that requests shutdown prevents the handler from starting.
Listener exceptions normally propagate and stop the runner; they are not reported as
schedule-handler failures. Error-callback exceptions likewise propagate, with
the fatal exception available on `LoopEndEvent` and `StopEvent`. The resident
CLI command terminates on database connection failures as described above.
