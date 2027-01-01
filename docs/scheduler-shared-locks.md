> Draft: to be merged into the official docs, in the Schedule page.

## Running the Scheduler on Multiple Servers

By default, the scheduler protects tasks with files under `@temp`, which only works on a single host. If several
servers run `schedule:worker` or `schedule:run` for the same application, each of them runs every task.

`SchedulerLock` and `SchedulerClaim` accept your own Symfony `LockFactory`, so all servers can share one store.
They solve different problems, and you usually need both:

| Class            | Protects against                                                     |
|------------------|----------------------------------------------------------------------|
| `SchedulerLock`  | Running a task while its previous execution is still in progress.    |
| `SchedulerClaim` | Running a task again in the same scheduled minute, even if finished. |

Replacing only the lock does not prevent a second server from running a short task in the same minute.

### Usage

Override both bindings in `di.config.php`. This example uses Redis through Predis:

```php
use Predis\Client;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\RedisStore;
use Windwalker\Core\Schedule\SchedulerClaim;
use Windwalker\Core\Schedule\SchedulerClaimInterface;
use Windwalker\Core\Schedule\SchedulerLock;
use Windwalker\Core\Schedule\SchedulerLockInterface;

return [
    'bindings' => [
        SchedulerLockInterface::class => fn() => new SchedulerLock(
            new LockFactory(
                new RedisStore(new Client('tcp://10.0.0.10:6379'), 3600)
            ),
            namespace: 'my-app'
        ),
        SchedulerClaimInterface::class => fn() => new SchedulerClaim(
            new LockFactory(
                new RedisStore(new Client('tcp://10.0.0.10:6379'))
            ),
            namespace: 'my-app',
            retention: 86400
        ),
    ],
];
```

### Options

| Argument    | Classes          | Default | Description                                          |
|-------------|------------------|---------|------------------------------------------------------|
| `factory`   | Both             | -       | The `LockFactory` which owns the store.              |
| `namespace` | Both             | `''`    | Separates applications which share the same store.   |
| `retention` | `SchedulerClaim` | `86400` | Seconds to keep a claimed minute. Must be positive.  |

The `namespace` must be identical on every server of the same application. Set it if other applications or
environments, such as staging and production, share the store. Otherwise, tasks with the same name block each other.

### Choosing the Lock TTL

`SchedulerLock` does not set or renew a TTL itself. With an expiring store, the TTL of the store applies (`3600`
seconds in the example above, while `RedisStore` defaults to `300`). Set it longer than your longest task, or another
server may start the task while it is still running. If a process is killed, the lock remains until the TTL expires.

### Supported Claim Stores

`SchedulerClaim` acquires one lock per task and minute, and never releases it. The store must expire keys by TTL and
keep them after the PHP process ends, such as `RedisStore` or `PdoStore`.

Do not use `FlockStore`, `SemaphoreStore`, `MysqlStore`, `PostgreSqlStore` or `ZookeeperStore` for claims. They cannot
retain a claim, so a task may run twice and no error is reported.

A claim remains even if the task fails, so it is not retried in the same minute. Keep server clocks synchronized.

### Upgrading

The single-host classes are renamed, and remain the default bindings:

| Before                                 | After                      |
|----------------------------------------|----------------------------|
| `SchedulerLock` (`PathResolver`)       | `SchedulerFilesystemLock`  |
| `SchedulerClaim` (`PathResolver`)      | `SchedulerFilesystemClaim` |

No change is required unless you create, extend or bind these classes directly. Replace those references with the
new names, because `SchedulerLock` and `SchedulerClaim` now require a `LockFactory`.
