# External `$ref` Resolution

The validator resolves external `$ref` references with a builtin file resolver
(`FileExternalRefResolver`). It loads the referenced YAML/JSON file, follows an
optional JSON Pointer fragment (e.g. `components/user.yaml#/UserSchema`), and
returns the referenced schema:

```yaml
# openapi.yaml
components:
  schemas:
    User:
      $ref: 'components/user.yaml#/UserSchema'
```

## Built-in File Resolver

Only `file://` URIs and scheme-less relative paths are allowed; every other
scheme -- `http://`, `data://`, `phar://`, or any other PHP stream wrapper --
is rejected with `ExternalRefSecurityException`, surfaced as
`UnresolvableRefException`.

To defend against `../../../etc/passwd` style path traversal and symlink
escapes, the resolver confines every reference below an `allowedRoot`: both
the requested path and the root are resolved via `realpath()`, and any
reference outside the root is refused:

```php
use Duyler\OpenApi\Validator\Schema\FileExternalRefResolver;

$resolver = new FileExternalRefResolver(allowedRoot: '/var/specs');
```

The confinement check runs before any filesystem access: without an
`allowedRoot` the resolver refuses the reference before touching the
filesystem, so no information about the filesystem is leaked (fail-closed).
A resolver constructed without arguments rejects every external ref.

When the spec is loaded with `fromYamlFile()` or `fromJsonFile()`, the builder
automatically derives `allowedRoot` from the spec file's directory. Override
it with `withExternalRefAllowedRoot()` when refs must reach outside the spec
directory; the path must exist, otherwise the builder throws
`BuilderException`:

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('/var/specs/openapi.yaml')
    ->withExternalRefAllowedRoot('/var/shared-components')
    ->build();
```

External references are detected in `$ref`, `$dynamicRef`, and `$recursiveRef`
keys; a `#`-prefixed fragment-only reference is internal and does not count as
external. When no allowed root is set, the builder scans the spec for such
references at build time: a spec loaded from a string (`fromYamlString()` /
`fromJsonString()`) has no directory to derive a root from, so it **fails
closed** at `build()` time when it contains an external `$ref` and no explicit
root was set. The `from*` methods are covered in
[loading-specs.md](loading-specs.md); the builder methods are listed in
[configuration.md](../reference/configuration.md).

External ref files are read with a default size cap of 10 MB
(`withExternalRefMaxBytes()`); larger files throw
`ExternalRefTooLargeException`, and non-regular files (device files, FIFOs,
sockets) are rejected with `ExternalRefSecurityException`.

## Custom Resolvers

To enable other schemes, inject a custom `ExternalRefResolverInterface`
implementation through `withExternalRefResolver()`. The interface has a
single method, `resolve(string $ref): Schema`: an implementation is
responsible for fetching the referenced document, extracting the schema, and
applying security policies (allow-list, timeout, SSRF protection); it throws
on failure:

```php
use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Schema\Parser\ExternalSchemaBuilder;
use Duyler\OpenApi\Validator\Schema\ExternalRefResolverInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use RuntimeException;

use function json_decode;
use function json_last_error;
use function strlen;

use const JSON_ERROR_NONE;

final class HttpExternalRefResolver implements ExternalRefResolverInterface
{
    private const int MAX_RESPONSE_BYTES = 10_485_760;

    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly ExternalSchemaBuilder $schemaBuilder = new ExternalSchemaBuilder(),
    ) {}

    public function resolve(string $ref): Schema
    {
        $this->assertAllowedHost($ref);

        $response = $this->client->sendRequest(
            $this->requestFactory->createRequest('GET', $ref),
        );

        if (200 !== $response->getStatusCode()) {
            throw new RuntimeException(sprintf('External ref %s: HTTP %d', $ref, $response->getStatusCode()));
        }

        $body = (string) $response->getBody();

        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new RuntimeException(sprintf('External ref %s exceeds the %d byte cap', $ref, self::MAX_RESPONSE_BYTES));
        }

        $data = json_decode($body, true, 512);

        if (JSON_ERROR_NONE !== json_last_error() || !is_array($data)) {
            throw new RuntimeException(sprintf('External ref %s is not a JSON object', $ref));
        }

        return $this->schemaBuilder->buildSchemaFromData($data);
    }

    private function assertAllowedHost(string $ref): void
    {
        $host = parse_url($ref, PHP_URL_HOST);

        if (!is_string($host) || !in_array($host, ['specs.example.com'], true)) {
            throw new RuntimeException(sprintf('External ref host %s is not allowlisted', var_export($host, true)));
        }
    }
}

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withExternalRefResolver(new HttpExternalRefResolver($client, $requestFactory))
    ->build();
```

A custom resolver takes over the network and its security: keep a host
allowlist, a response size cap, and connection/response timeouts in the
implementation, and do not follow redirects across host boundaries -- the
validator performs no SSRF checks on custom resolvers.

## Preloaded Documents

When the referenced document is known at deploy time, prefer registering it
through `withDocument(string $retrievalUri, string $content)` instead:
registered documents are parsed in full at registration time, before
validation, and need no network access.
