# Performance

Reuse a single validator instance across requests: building it (spec parsing
and validator construction) is far more expensive than validating. Per-request
validation cost is dominated by body size and schema complexity; for production
sizing, measure against your own specs, hardware, and PHP version rather than
relying on generic figures.

## Caching

Enable PSR-6 caching when the OpenAPI specification does not change between
requests. This skips YAML/JSON parsing and schema construction on every build
(the `withCache()` builder method is covered in
[configuration.md](../reference/configuration.md)):

```php
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Duyler\OpenApi\Cache\SchemaCache;
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$cachePool = new FilesystemAdapter();
$schemaCache = new SchemaCache($cachePool, 3600); // TTL in seconds, default 3600

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withCache($schemaCache)
    ->build();
```

`SchemaCache` wraps any PSR-6 pool with a TTL and derives its keys from the
spec content plus the builder settings that affect validation (size/depth
caps, external-ref configuration), so a changed spec or configuration
automatically produces a new key. The external-`$ref` confinement verdict for
string-loaded specs is cached alongside the document under the same pool and
TTL; a failing verdict is never cached. Entries can also be managed directly
via `get()` / `set()` / `delete()` / `clear()` -- useful for cache warming at
deploy time or selective invalidation after a hot reload. Any PSR-6
implementation works; `symfony/cache` is listed in the `suggest` section of
`composer.json`.

## Long-Running Processes

The validator instance is safe to reuse across requests in long-running
processes that use the **prefork execution model** (PHP-FPM, RoadRunner,
FrankenPHP non-threaded) -- no extra configuration needed. Under **Swoole
coroutines** or **FrankenPHP threaded workers**, shared mutable state
requires care -- see the [validator pool](../advanced/validator-pool.md) for
the lock-per-pool prescription. XML body validation uses libxml global state,
and functions like `json_last_error()` and `DateTime::getLastErrors()` are
process-global, so these code paths are not coroutine-safe. If the OpenAPI
specification changes at runtime, rebuild the validator; old instances are
garbage-collected when no longer referenced.
