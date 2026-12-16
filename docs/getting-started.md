# Getting Started

Install the package with `composer require duyler/openapi`; PHP and extension
requirements are listed in [requirements.md](reference/requirements.md).

## Basic Usage

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$operation = $validator->validateRequest($request);
$validator->validateResponse($response, $operation);
```

The builder is immutable: every configuration method returns a new builder
with the option applied; the full list of methods is covered in
[configuration.md](reference/configuration.md). A request or response that
violates the specification throws `ValidationException`; the error taxonomy is
described in [exceptions.md](reference/exceptions.md).

## Example Specification

The examples on this page run against the following `openapi.yaml`. It
consolidates the features used throughout the documentation: user paths with
an external `$ref`, a discriminator schema family, and a streaming endpoint.

```yaml
openapi: '3.2.0'
info:
  title: User Service API
  version: '1.0.0'
paths:
  /users:
    post:
      operationId: createUser
      requestBody:
        required: true
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/NewUser'
      responses:
        '201':
          description: User created
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/User'
  /users/{id}:
    get:
      operationId: getUser
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: string
      responses:
        '200':
          description: User details
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/User'
  /logs:
    get:
      operationId: getLogs
      responses:
        '200':
          description: Log stream
          content:
            application/jsonl:
              itemSchema:
                type: object
                properties:
                  timestamp:
                    type: string
                    format: date-time
                  level:
                    type: string
                    enum: [debug, info, warn, error]
                  message:
                    type: string
                required: [timestamp, level, message]
components:
  schemas:
    NewUser:
      type: object
      required: [name]
      properties:
        name:
          type: string
    User:
      $ref: 'components/user.yaml#/UserSchema'
    Pet:
      type: object
      required: [petType]
      discriminator:
        propertyName: petType
        mapping:
          cat: '#/components/schemas/Cat'
          dog: '#/components/schemas/Dog'
      oneOf:
        - $ref: '#/components/schemas/Cat'
        - $ref: '#/components/schemas/Dog'
    Cat:
      type: object
      required: [petType, name]
      properties:
        petType: { type: string, enum: [cat] }
        name: { type: string }
    Dog:
      type: object
      required: [petType, name, breed]
      properties:
        petType: { type: string, enum: [dog] }
        name: { type: string }
        breed: { type: string }
```

The `User` schema is resolved from the external file `components/user.yaml`;
`#/UserSchema` is a JSON Pointer fragment into that file. The builtin resolver
follows `file://` URIs and scheme-less relative paths only; every other scheme
is rejected with `ExternalRefSecurityException`. A document known at deploy
time can be registered with `withDocument()` instead of being fetched from
disk. External `$ref` resolution is covered in [external-refs.md](usage/external-refs.md).

The `Pet` schema family demonstrates discriminator validation:
`validateSchema(['petType' => 'cat', 'name' => 'Fluffy'], '#/components/schemas/Pet')`
validates against the `Cat` schema through the `mapping`. Discriminator
semantics are covered in [discriminator.md](advanced/discriminator.md).

The `/logs` endpoint demonstrates streaming response validation: `itemSchema`
declares the record schema of a streaming media type; `application/jsonl`
(NDJSON), `text/event-stream` (SSE), and `application/json-seq` (RFC 7464)
are supported. Streaming validation is covered in [streaming.md](usage/streaming.md).

The supported JSON Schema keywords are listed in
[keywords.md](reference/keywords.md); the built-in format validators used by
`format: date-time` are listed in [formats.md](reference/formats.md).

## Using the Validator Interface

The builder returns an `OpenApiValidatorInterface` instance. Use this
interface for type-hinting in your services:

```php
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;

class UserService
{
    public function __construct(
        private readonly OpenApiValidatorInterface $validator,
    ) {}

    public function handleRequest(ServerRequestInterface $request): void
    {
        $operation = $this->validator->validateRequest($request);
        $userId = $operation->pathParameters['id'] ?? null;
    }
}
```

The interface exposes the following methods:

| Method | Description |
|--------|-------------|
| `validateRequest(ServerRequestInterface $request): Operation` | Validate and return matched operation |
| `validateResponse(ResponseInterface $response, Operation $operation): void` | Validate response against operation |
| `validateSchema(mixed $data, string $schemaRef): void` | Validate data against a schema reference |
| `validateWebhook(ServerRequestInterface $request, string $name): Operation` | Validate webhook request |
| `validateCallback(ServerRequestInterface $request, string $name, ?CallbackContext $context = null): Operation` | Validate callback request; with a `CallbackContext` the runtime expressions in the callback path are evaluated against the triggering request |
| `getDocument(): OpenApiDocument` | Returns the loaded OpenAPI document for introspection or routing maps (available after `build()`) |
| `resolveLink(string $linkName, array $responseData): ResolvedLink` | Resolve link parameters from response data (response body only) |
| `resolveLinkWithContext(string $linkName, LinkContext $context): ResolvedLink` | Resolve link parameters with full Runtime Expression support |
| `reset(): void` | Reset validator state for reuse |

Link resolution and runtime expressions are covered in
[links.md](usage/links.md); webhooks and callbacks in
[webhooks-and-callbacks.md](usage/webhooks-and-callbacks.md).

## The Operation Value Object

`validateRequest()` and the other validating methods return an `Operation` --
a `final readonly` value object implementing `Stringable`:

- `$operation->path` -- the matched path template, e.g. `"/users/{id}"`;
- `$operation->method` -- the matched HTTP method;
- `$operation->operationId` -- the `operationId` from the spec (nullable);
- `$operation->pathParameters` -- resolved path values, e.g. `['id' => '42']`;
- `$operation->schemaOperation` -- the `Schema\Model\Operation` reference
  (nullable).

`(string) $operation` yields the template form, e.g. `'GET /users/{id}'` (the
path is the route template, not the concrete request URI), and
`Operation::countPlaceholders(): int` returns the number of `{...}`
placeholders.

## Introspection with getDocument

`getDocument()` returns an immutable `OpenApiDocument` value object
implementing `JsonSerializable` (use `json_encode()` for the canonical JSON).
Its top-level fields mirror the OpenAPI 3.2 document structure (`info`,
`servers`, `paths`, `webhooks`, `components`, `security`, `tags`,
`externalDocs`), making it useful for routing maps and `SchemaRegistry`
registration. The document is loaded at `build()` time and remains immutable
for the lifetime of the validator instance.

## PSR-7 Integration

The validator works with any PSR-7 implementation. The examples in this
document use `nyholm/psr7` (installed as a dev dependency of this package);
substitute your preferred implementation (Guzzle PSR-7, Laminas Diactoros) in
production:

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$factory = new Psr17Factory();
$request = $factory->createServerRequest('POST', '/users')
    ->withHeader('Content-Type', 'application/json')
    ->withBody($factory->createStream('{"name": "John"}'));

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$operation = $validator->validateRequest($request);
```

Against the [example specification](#example-specification) above, this
request matches `POST /users`, and the body `{"name": "John"}` satisfies the
`NewUser` schema.
