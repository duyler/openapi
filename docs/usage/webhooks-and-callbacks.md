# Webhooks and Callbacks

The validator interface has two entry points for event-driven validation:
`validateWebhook()` for incoming webhook requests declared in the top-level
`webhooks` section of the spec, and `validateCallback()` for the callback
requests triggered by an operation. Both return the matched `Operation`; the
full interface table is in [getting-started.md](../getting-started.md). The
`from*` builder methods used below are covered in
[loading-specs.md](loading-specs.md).

## Validating Webhooks

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$operation = $validator->validateWebhook($request, 'payment.webhook');
```

The webhook name must match an entry of the spec's top-level `webhooks`
section. An unknown name -- or a request whose method has no operation in the
webhook's Path Item -- throws `UnknownWebhookException`; a request that
violates the webhook operation throws `ValidationException`.

## Validating Callbacks

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$operation = $validator->validateCallback($request, 'myCallback');
```

The callback name must be declared in the spec, either inline under an
operation or in `components/callbacks`; an unknown name throws
`UnknownCallbackException`. Callback path templates may contain runtime
expressions; their resolution follows the strict/lax rules of the
[next section](#strict-vs-lax-runtime-templates).

## Strict vs Lax Runtime Templates

Callback runtime expressions like `{$request.body#/callback_url}` reference
the original triggering request body and cannot be resolved by the validator
on its own. The builder therefore fails closed by default: any callback
expression that contains a runtime template throws
`UnresolvableCallbackPathException` instead of being treated as a wildcard
that accepts any URL. This prevents attacker-controlled runtime templates
from bypassing path validation.

To opt back into the legacy wildcard behaviour, call
`disableStrictCallbackRuntimeTemplate()`:

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->disableStrictCallbackRuntimeTemplate()
    ->build();
```

> **SECURITY WARNING**: `disableStrictCallbackRuntimeTemplate()` disables the
> protection against SSRF via attacker-controlled callback URLs: declared
> security checks still pass against an arbitrary URL when the runtime
> template is unresolvable. Use it only when callback URLs are validated at
> the application level (an allowlist of permitted outbound hosts, signed
> callback URLs, or destination validation before any outbound request is
> issued).

## Runtime Expressions with a Callback Context

Supplying a `CallbackContext` as the third argument of `validateCallback()`
makes the validator evaluate runtime expressions in the callback path
template against the triggering request data instead of applying the
strict/lax fallback rules above. Every `{...}` insertion --
`{$request.body#/id}`, `{$method}`, `{$url}`, `{$request.path.{name}}`,
`{$request.query.{name}}`, `{$request.header.{name}}` -- is resolved, and the
resolved path is compared with the request path (full URLs compare by their
path part). An unresolvable expression -- an unknown mapping value, a missing
body pointer, or a `$response.*`/`$statusCode` expression, which cannot exist
for a triggering request -- raises `UnresolvableCallbackPathException` even
in lax mode.

```php
use Duyler\OpenApi\Validator\Callback\CallbackContext;

$context = new CallbackContext(
    requestBody: ['id' => 'abc'],
    method: 'POST',
    url: 'https://hooks.example/abc',
);

$operation = $validator->validateCallback($request, 'onEvent', $context);
```

For a callback path template `/items/{$request.body#/id}/done` and the
context above, the request must target `/items/abc/done`. Without the context
the same expression follows the strict/lax rules described above.

`CallbackContext` is a `final readonly` value object constructed with named
arguments `requestBody`, `requestHeaders`, `queryParams`, `pathParams`,
`method`, and `url`, all defaulting to empty values: an empty context is
legal, and every expression evaluated against it is unresolvable.

> **SENSITIVE CONTEXT WARNING**: `CallbackContext` carries
> triggering-request data that may contain sensitive values --
> `Authorization` headers, cookies, tokens inside the body. Do not log the
> whole object, do not embed it (or its individual values) into exception
> messages or error responses, and restrict access to
> `requestHeaders`/`requestBody` to the code paths that need them.

The runtime expression grammar is shared with link resolution: the full
expression table lives in [links.md](links.md). The complete exception
reference is in [exceptions.md](../reference/exceptions.md); all builder
options, including `disableStrictCallbackRuntimeTemplate()`, are listed in
[configuration.md](../reference/configuration.md).
