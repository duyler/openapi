# Schema Registry

`SchemaRegistry` keeps named, versioned OpenAPI documents in one process -- the
building block for serving several API versions side by side. Documents come
from built validators via `getDocument()` (see
[getting-started.md](../getting-started.md)); a shared
[validator pool](validator-pool.md) can reuse validator instances across the
builds.

## Registering Documents

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Registry\SchemaRegistry;

$validatorV1 = OpenApiValidatorBuilder::create()
    ->fromYamlFile('api-v1.yaml')
    ->build();
$validatorV2 = OpenApiValidatorBuilder::create()
    ->fromYamlFile('api-v2.yaml')
    ->build();

$registry = (new SchemaRegistry())
    ->register('api', '1.0.0', $validatorV1->getDocument())
    ->register('api', '2.0.0', $validatorV2->getDocument());
```

The registry is immutable: `register()` returns a new instance and throws
`SchemaAlreadyRegisteredException` on a duplicate name+version pair (its
message points at `registerOrReplace()`). `registerOrReplace()` is the
explicit-overwrite counterpart, e.g. for hot reload.

## Retrieving Documents

`get()` returns null for a missing name or version; `getOrFail()` throws
`VersionNotFoundException` instead. A call without a version returns the
latest registered version, sorted by semantic version:

```php
$schema = $registry->get('api', '1.0.0');
$latest = $registry->get('api');           // 2.0.0
$versions = $registry->getVersions('api'); // ['1.0.0', '2.0.0']
```

Introspection helpers: `has()` (with an optional version), `getNames()`,
`countNames()`, `countSchemas()`, and `countVersions()`.
