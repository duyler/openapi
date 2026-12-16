# Security Scheme Validation

Security scheme validation is opt-in (`enableSecurityValidation()`) and checks
the security requirements declared by an operation. The media types of request
and response bodies are covered in [media-types.md](media-types.md); all builder
options are listed in
[configuration.md](../reference/configuration.md).

## Presence and Format Checks

The checks stay at presence and format depth: the validator verifies that
required credentials are present in the request and well-formed, but credential
correctness is not verified -- tokens are not introspected, JWTs are not
verified, JWKS is not resolved, and OAuth flows are not executed. Passing
validation never means the caller is authenticated.

The `security` keyword is a list of OR-alternatives, each an AND-dict of
schemes. An AND list containing a scheme with no handler fails closed with
`UnsupportedSecuritySchemeException`, even when a supported sibling in the same
dict would have passed. In an OR list, supported alternatives are still tried;
if none succeeds, the unsupported-scheme error is re-thrown.

By default, credential failures return a generic message
(`'Authentication required: missing or invalid credentials'`) that does not
reveal which scheme was checked or where the credential was expected. Provide a
PSR-3 logger via `withSecurityVerboseLogging()` to get scheme details at debug
level (declared OAuth2 scopes are logged there as well), or read them
programmatically via the opt-in `reveal: true` getters of
`MissingSecurityCredentialsError` (see
[exceptions.md](../reference/exceptions.md)).

## Supported Scheme Types

Every scheme type of the OpenAPI 3.2 model has a built-in handler:

| Scheme | Check |
|--------|-------|
| `http` / `basic` | `Authorization: Basic <base64 token>` prefix and token shape (RFC 7617), case-insensitive prefix |
| `http` / `digest` | `Authorization: Digest` with a well-formed `key=value` parameter list (RFC 7616) |
| `http` / `bearer` (and any other `http` subscheme without its own handler) | `Authorization: Bearer <token>` prefix, case-insensitive |
| `apiKey` (`query`, `header`, `cookie`) | Named parameter present in the declared location |
| `mutualTLS` | Presence heuristic over request headers (`SSL_CLIENT_CERT`, `X-SSL-CERT`, `X-Client-Cert`) |
| `oauth2` | `Authorization: Bearer <token>` presence; declared scopes logged at debug level; `oauth2MetadataUrl` format-checked when declared |
| `openIdConnect` | `Authorization: Bearer <token>` presence; `openIdConnectUrl` format-checked when declared |

The handlers are tried in the order above, so a subscheme with a dedicated
handler wins over the generic bearer fallback. A scheme type no handler claims
(an unknown type such as `fooAuth`) raises
`UnsupportedSecuritySchemeException` at request-validation time; its message
names the type and points to the registration entry point below. The exception
extends `\RuntimeException` and is not wrapped into `ValidationException`, so
catch it separately in your middleware (see
[psr15-middleware.md](../usage/psr15-middleware.md)).

The metadata URI bounds behind the `oauth2MetadataUrl` / `openIdConnectUrl`
format checks are described in [formats.md](../reference/formats.md).

## Mutual TLS Disclaimer

The validator does not set client TLS headers and cannot see the TLS layer: the
client certificate must be presented by the client and injected into headers by
the terminating proxy, which is why the handler can only check for header
presence.

> **mTLS trust disclaimer**: the mutualTLS handler reads client-certificate
> headers that any client can set. When a reverse proxy terminates TLS,
> presence of these headers is trusted proxy configuration, never proof of
> authentication -- make sure the proxy strips and rewrites `X-SSL-*` headers
> from client traffic, or register a custom handler with your platform's actual
> certificate identity.

## Custom Handlers

Custom handlers replace built-ins for the schemes they claim. Implement
`SecuritySchemeHandlerInterface` and register it through the fluent, repeatable
`withSecuritySchemeHandler()`; the first handler whose `supports()` returns
true wins, so a user handler overrides every built-in one for those schemes,
and the last `with()` call wins between two competing handlers:

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Schema\Model\SecurityScheme;
use Duyler\OpenApi\Validator\Exception\MissingSecurityCredentialsError;
use Duyler\OpenApi\Validator\Security\SchemeCredentialReporter;
use Duyler\OpenApi\Validator\Security\SecuritySchemeHandlerInterface;
use Psr\Http\Message\ServerRequestInterface;

use function preg_match;
use function sprintf;

final class IntrospectionBearerHandler implements SecuritySchemeHandlerInterface
{
    public function __construct(
        private readonly string $activeToken,
    ) {}

    public function supports(SecurityScheme $scheme): bool
    {
        return 'http' === $scheme->type && 'bearer' === $scheme->scheme;
    }

    public function validate(
        ServerRequestInterface $request,
        SecurityScheme $scheme,
        SchemeCredentialReporter $reporter,
    ): ?MissingSecurityCredentialsError {
        $header = $request->getHeaderLine('Authorization');

        if (1 !== preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)
            || $matches[1] !== $this->activeToken) {
            return $reporter->reportMissing(
                sprintf('%s/%s', $scheme->type, $scheme->scheme),
                'Authorization header',
            );
        }

        return null;
    }
}

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->enableSecurityValidation()
    ->withSecuritySchemeHandler(new IntrospectionBearerHandler($activeToken))
    ->build();
```

A production handler would call the introspection endpoint or the JWKS
verifier in `validate()`; returning `null` means the credentials passed,
returning `MissingSecurityCredentialsError` from `reportMissing()` fails the
check with the same sanitized error shape the built-ins use.

Handler implementations must stay stateless between calls to remain safe under
concurrent request validation. Credentials are sensitive: never log them. A
handler receives `SchemeCredentialReporter` bound to the validated scheme name;
`reportMissing()` describes where the credentials were expected, the produced
error never carries request data, and the verbose log entry stays limited to
the scheme name, scheme type, and location. The sanitization rules for
validation messages are covered in
[exceptions.md](../reference/exceptions.md).
