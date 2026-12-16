# PSR-15 Middleware

The package does not ship a middleware class; the example below is a
reference implementation. Copy it into your project and adapt it to your
framework. The PSR-15 interfaces (`psr/http-server-middleware`) are required
by your framework, not by this library.

## Example Middleware

Wrap the validator in a PSR-15 middleware to validate incoming requests
before they reach your handlers. On validation failure, the middleware
returns a `400 Bad Request` response with error details:

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final class ValidationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly OpenApiValidatorInterface $validator,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $operation = $this->validator->validateRequest($request);
        } catch (ValidationException $e) {
            return new Response(
                status: 400,
                headers: ['Content-Type' => 'application/json'],
                body: json_encode([
                    'error' => 'Validation failed',
                    'details' => array_map(fn ($error) => [
                        'path' => $error->dataPath(),
                        'message' => $error->message(),
                    ], $e->getErrors()),
                ], JSON_PRETTY_PRINT),
            );
        } catch (Throwable $e) {
            return new Response(
                status: 400,
                headers: ['Content-Type' => 'application/json'],
                body: json_encode(['error' => 'Internal validation error'], JSON_PRETTY_PRINT),
            );
        }

        return $handler->handle($request->withAttribute('operation', $operation));
    }
}
```

## Wiring the Validator

Register the middleware with your framework's middleware pipeline:

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$middleware = new ValidationMiddleware($validator);

// Register with any PSR-15 compatible framework or dispatcher
// Example with Mezzio:
// $pipeline->pipe(new ValidationMiddleware($validator));
```

The matched `Operation` is passed to the handler as the `operation` request
attribute. Loading specifications with the `from*` methods is covered in
[loading-specs.md](loading-specs.md); the full validator interface is in
[getting-started.md](../getting-started.md) -- `validateWebhook()` and
`validateCallback()` are separate entry points that this middleware does not
wrap (see [webhooks-and-callbacks.md](webhooks-and-callbacks.md)). Response
validation, including [streaming](streaming.md) responses, happens through
`validateResponse()` outside this middleware. The exception taxonomy behind
`ValidationException` and its `getErrors()` details is in
[exceptions.md](../reference/exceptions.md).
