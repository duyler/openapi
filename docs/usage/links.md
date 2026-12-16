# Link Resolution

Resolve OpenAPI Link parameters from response data with the two resolution
methods of the validator interface: `resolveLink()` and
`resolveLinkWithContext()` (the full validator interface is covered in
[getting-started.md](../getting-started.md)). Both return a `ResolvedLink`
DTO exposing resolved `parameters`, `requestBody`, and the optional `server`
override declared by the link; both throw `UnknownLinkException` when the link
name is not found in the spec's `components/links`.

## resolveLink vs resolveLinkWithContext

```php
use Duyler\OpenApi\Validator\Link\LinkContext;

// Simple resolution (response body only)
$result = $validator->resolveLink('GetUserById', ['id' => 42, 'name' => 'John']);
$result->parameters;   // array<string, mixed>
$result->requestBody;  // mixed
$result->server;      // Server|null

// Full resolution with Runtime Expression support
$context = new LinkContext(
    body: ['id' => 42, 'name' => 'John'],
    headers: ['X-Request-Id' => 'abc123'],
    queryParams: ['page' => 1],
    url: 'https://api.example.com/users/42',
    method: 'GET',
    statusCode: 200,
    pathParams: ['userId' => 42],
    requestHeaders: ['X-Request-Id' => 'req-789'],
    requestBody: ['extra' => 'payload'],
);
$result = $validator->resolveLinkWithContext('GetUserById', $context);
```

`resolveLink()` populates only the response body context, so it can resolve
`$response.body` expressions. Use `resolveLinkWithContext()` to supply the
full request and response state through a `LinkContext` and unlock all
OpenAPI 3.2 No.6.19.2 runtime expressions.

## Runtime Expressions (OpenAPI 3.2 No.6.19.2)

| Expression | Resolves from LinkContext |
|------------|---------------------------|
| `$url` | `url` |
| `$method` | `method` |
| `$statusCode` | `statusCode` |
| `$request.path.{name}` | `pathParams[{name}]` |
| `$request.query.{name}` | `queryParams[{name}]` |
| `$request.header.{name}` | `requestHeaders[{name}]` (case-insensitive, RFC 9110) |
| `$request.body` | `requestBody` (whole value) |
| `$request.body#/{pointer}` | `requestBody` navigated by JSON Pointer |
| `$response.body` | `body` (whole value) |
| `$response.body#/{pointer}` | `body` navigated by JSON Pointer |
| `$response.header` | `headers` (whole map) |
| `$response.header[.{name}\|#/{name}]` | `headers` by name or JSON Pointer |
| `$response.query` | `queryParams` (whole map) |
| `$response.query[.{name}\|#/{name}]` | `queryParams` by name or JSON Pointer |

Unsupported expressions are returned as the literal string so callers can
distinguish them from values that legitimately resolve to null.
