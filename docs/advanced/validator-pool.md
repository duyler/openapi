# Validator Pool

`ValidatorPool` reuses validator instances through an LRU cache with a default
capacity of 128 entries; the least recently used entry is evicted when the pool
is full. Events are configured alongside it as an independent option (see
[events.md](events.md)), versioned documents are managed by the
[schema registry](schema-registry.md), and the full builder option list is in
[configuration.md](../reference/configuration.md).

## Pool Semantics

`getOrCreate()` returns the cached instance for a key, or invokes the factory
callable once and caches its result; every access refreshes the recency of the
key. The whole check-then-act sequence runs under the pool lock when one is
configured, so the factory callable must be non-blocking (no I/O) and
non-recursive -- the lock is held for its entire duration, and suspending or
recursing inside it deadlocks. Calling `reset()` on a built validator clears
its pool.

Without a lock, the pool is safe to share in prefork models (PHP-FPM,
RoadRunner, FrankenPHP non-threaded): each worker process holds its own
instances. Under Swoole coroutines or threaded FrankenPHP workers, concurrent
`getOrCreate()` calls race on the check-then-act sequence -- pass a lock or
give each worker its own pool.

## Configuring the Pool

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Validator\ValidatorPool;

$pool = new ValidatorPool();            // default: 128 entries
$pool = new ValidatorPool(maxSize: 64); // custom capacity, at least 1

// Swoole / threaded runtimes: pass a lock to serialize access
$pool = new ValidatorPool(maxSize: 128, lock: new \Swoole\Lock());

// Or use the named constructor to make the concurrency contract explicit
$pool = ValidatorPool::forCoroutineRuntime(new \Swoole\Lock(), maxSize: 128);

// Validators are automatically reused and evicted when capacity is exceeded
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withValidatorPool($pool)
    ->build();
```

A lock is any object exposing both `lock()` and `unlock()` methods, such as
`Swoole\Lock`; anything else is rejected with `InvalidArgumentException` at
construction.
