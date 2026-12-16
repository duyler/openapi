# Error Handling

## Validation Exceptions

All validation errors throw `ValidationException`; the failed assertions are available through `getErrors()`:

```php
use Duyler\OpenApi\Validator\Error\Formatter\SimpleFormatter;
use Duyler\OpenApi\Validator\Exception\ValidationException;

try {
    $operation = $validator->validateRequest($request);
} catch (ValidationException $e) {
    // Get array of validation errors
    $errors = $e->getErrors();

    foreach ($errors as $error) {
        printf(
            "Path: %s\nMessage: %s\nKeyword: %s\n\n",
            $error->dataPath(),
            $error->message(),
            $error->keyword()
        );
    }

    // Format errors via a formatter
    $formatted = (new SimpleFormatter())->formatException($e);
    echo $formatted;
}
```

## Sanitization

Every validation error overrides `__toString()`: `(string) $e` returns only the message -- no file paths or stack traces -- making error messages safe to render into HTTP responses and logs. `ValidationException` itself and every other exception listed in this reference apply the same override, except `DuplicateSchemaIdException`, `InvalidAnchorException`, `SchemaIdFragmentException`, and `InvalidEncodingConfigurationException`. These four inherit PHP's standard rendering: `Exception::__toString()` returns the message followed by the full stack trace with file paths, so they are not safe to render into HTTP responses and logs without prior handling.

Attacker-influenced values (the `InvalidFormatException` value, security scheme details, external `$ref` targets, parameter names) are stored non-public and exposed only through opt-in getters with a `bool $reveal = false` parameter; the default return is the literal string `'<redacted>'`. For example, `InvalidFormatException::value(reveal: true)` returns the raw value, and `MissingSecurityCredentialsError` exposes `schemeName(reveal: true)`, `schemeType(reveal: true)`, `location(reveal: true)`:

```php
use Duyler\OpenApi\Validator\Exception\InvalidFormatException;

try {
    $validator->validateSchema(['email' => 'not-an-email'], '#/components/schemas/User');
} catch (ValidationException $e) {
    /** @var InvalidFormatException $formatError */
    $formatError = $e->getErrors()[0];

    echo $formatError->message();           // safe to log or surface
    echo $formatError->value();             // '<redacted>' (default)
    echo $formatError->value(reveal: true); // 'not-an-email' (trusted operator only)
}
```

`enum` and `const` values from external documents are masked by default (fail-closed): the masked `EnumError` message reads `Value "%s" is not in %d allowed values (values from an external document are hidden) at %s` and carries only the count of allowed values in `params['allowed']`, while the masked `ConstError` omits the expected value from message, params, and suggestion. The actual value submitted in the request is never masked. Masking applies only to schemas resolved from external documents -- values from the main spec and registered documents are never masked -- and can only be disabled through `withUnmaskedExternalEnumValues()`.

Error formatters omit sensitive values unless configured otherwise -- see [Error Formatters](#error-formatters).

## Validation Error Reference

All errors implement `ValidationErrorInterface` and provide `dataPath()`, `schemaPath()`, `keyword()`, `message()`, `params()`, `suggestion()` methods.

### Type and Value Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `TypeMismatchError` | `type` | Data type doesn't match schema type |
| `EnumError` | `enum` | Value not in allowed enum |
| `ConstError` | `const` | Value doesn't match constant |
| `InvalidDataTypeException` | `invalid` | Invalid data type encountered |

### Format Validation Errors

`InvalidFormatException` extends `AbstractValidationError` and is thrown by format validators rather than the schema validator.

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `InvalidFormatException` | `format` | Format validation failed (email, URI, etc.) |
| `InvalidContentRangeException` | `format` | Part `Content-Range` header (3.2 No.4.15.4.9) is not a valid `bytes <first>-<last>/<complete>` range |

### Content Errors

Thrown by the content pipelines; assertions run only under `enableContentAssertions()` -- in annotation mode these keywords never fail validation.

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `InvalidContentMediaTypeException` | `contentMediaType` | Value does not match the declared `contentMediaType` (e.g. not parseable JSON) |
| `InvalidContentEncodingException` | `contentEncoding` | Value is not a valid `contentEncoding`-encoded string |

### String Validation Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `MinLengthError` | `minLength` | String length below minimum |
| `MaxLengthError` | `maxLength` | String length exceeds maximum |
| `PatternMismatchError` | `pattern` | Regular expression pattern violation |

### Numeric Validation Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `MinimumError` | `minimum` / `exclusiveMinimum` | Value below minimum (inclusive/exclusive) |
| `MaximumError` | `maximum` / `exclusiveMaximum` | Value exceeds maximum (inclusive/exclusive) |
| `MultipleOfKeywordError` | `multipleOf` | Value is not a multiple of the specified number |

> Note: `MinimumError::keyword()` always returns `'minimum'` for both `minimum` and `exclusiveMinimum` violations. Similarly, `MaximumError::keyword()` always returns `'maximum'`. Use `schemaPath()` to distinguish between inclusive (`/minimum`, `/maximum`) and exclusive (`/exclusiveMinimum`, `/exclusiveMaximum`) constraints.

### Array Validation Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `MinItemsError` | `minItems` | Array has fewer items than required |
| `MaxItemsError` | `maxItems` | Array has more items than allowed |
| `DuplicateItemsError` | `uniqueItems` | Array contains duplicate items |
| `ContainsMatchError` | `contains` | Array has no matching items for `contains` |
| `MinContainsError` | `minContains` | Too few items match `contains` |
| `MaxContainsError` | `maxContains` | Too many items match `contains` |

### Object Validation Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `RequiredError` | `required` | Required property is missing |
| `DependentRequiredError` | `dependentRequired` | Property required by a present `dependentRequired` trigger property is missing |
| `MinPropertiesError` | `minProperties` | Object has fewer properties than required |
| `MaxPropertiesError` | `maxProperties` | Object has more properties than allowed |
| `AdditionalPropertyError` | `additionalProperties` | Additional property present despite additionalProperties: false |
| `UnevaluatedPropertyError` | `unevaluatedProperties` | Property not allowed and not evaluated by any keyword |
| `ReadOnlyPropertyError` | `readOnly` | Read-only property was sent in a request payload |
| `WriteOnlyPropertyError` | `writeOnly` | Write-only property was returned in a response payload |

### Composition Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `OneOfError` | `oneOf` | Data matches multiple schemas (should match exactly one) |
| `NotValidationError` | `not` | Data matches the schema forbidden by `not` |
| `DiscriminatorDataError` | `oneOf` | Discriminator validation received non-object data |

### Discriminator Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `DiscriminatorMismatchException` | `discriminator` | Discriminator type doesn't match expected |
| `InvalidDiscriminatorValueException` | `discriminator` | Discriminator property has wrong type |
| `UnknownDiscriminatorValueException` | `discriminator` | Discriminator value not in mapping |
| `MissingDiscriminatorPropertyException` | `discriminator` | Required discriminator property is missing |

### Security Errors

| Error Type | Keyword | Description |
|------------|---------|-------------|
| `MissingSecurityCredentialsError` | `security` | Required security credentials missing from request |

### HTTP, Request, and Schema Errors

These exceptions extend `RuntimeException`, `Exception`, `InvalidArgumentException`, or `AbstractValidationError` directly:

| Exception | Description |
|-----------|-------------|
| `BodyTooLargeException` | Request or response body exceeded the configured body-size cap; rejected before full materialisation |
| `BuilderException` | Builder precondition failure: spec file unreadable, `withExternalRefAllowedRoot` path does not exist, or other builder-state violation |
| `DecodedContentTooLargeException` | Content payload decoded by the assertion pipeline (`enableContentAssertions()`) exceeds `withMaxJsonBodySize()` before parsing |
| `DocumentParseException` | Document registered via `withDocument()` failed to parse; carries the retrieval URI, never the document content |
| `DuplicateSchemaIdException` | Duplicate schema `$id`: the same absolute `$id` URI is already registered by a different schema instance (the same instance reached through different `$ref` paths is not a duplicate); rejected by the resource registry at `build()` |
| `ExternalRefSecurityException` | External `$ref` violates builtin resolver security policy (non-allowlisted scheme, path traversal outside the allowed root). Surfaced by the `RefResolver` as `UnresolvableRefException` |
| `ExternalRefTooLargeException` | External `$ref` file exceeds the configured size limit (default 10 MB); extends `\RuntimeException` |
| `InvalidAnchorException` | `$anchor` or `$dynamicAnchor` does not match `^[A-Za-z_][-A-Za-z0-9._]*\z` (JSON Schema 2020-12 core No.8.2.3); rejected by the resource registry at `build()` |
| `InvalidContentTypeException` | Encoding Object `contentType` is neither a string nor a non-empty list of strings; rejected at parse time by `ComponentTreeBuilder` |
| `InvalidEncodingConfigurationException` | Multipart Media Type Object combines `encoding` with `prefixEncoding`/`itemEncoding`, or declares positional encoding without an array schema / `itemSchema` |
| `InvalidMultipleOfSchemaException` | Schema declares `multipleOf` <= 0 (mathematically unsatisfiable) |
| `InvalidNumericStringException` | Numeric string cannot be canonicalised during strict type coercion (e.g. scientific-notation exponent beyond the double-precision boundary) |
| `InvalidParameterException` | Parameter value is malformed or invalid |
| `InvalidPatternException` | Invalid regex pattern in schema definition |
| `InvalidSchemaException` | Spec parsing failed (malformed OpenAPI document) |
| `InvalidUtf8Exception` | Input is not valid UTF-8 (RFC 8259 No.8.1) |
| `MalformedStreamRecordException` | Streaming response record (NDJSON / SSE / JSON Text Sequence) failed to parse AND `enableStrictStreaming()` is on; under default fail-open streaming the record is logged and skipped instead |
| `MissingParameterException` | Required parameter is missing from request |
| `MissingPartHeaderError` | Part header declared `required` in an Encoding Object is missing on the part |
| `MissingRequestBodyException` | Request body is required but missing or empty |
| `MultipartBodyTooLargeException` | Multipart request yielded more than 1000 parts (part-count cap); extends `\RuntimeException` |
| `MultipartNestingDepthException` | Multipart payload nests deeper than the one nested level below the outer body |
| `NestedValidationError` | Validation failure nested inside a composition branch whose specific cause could not be narrowed to a single keyword (composition fallback) |
| `OperationNotFoundException` | Request path or method does not match any operation in the specification |
| `PartContentTypeMismatchError` | Part `Content-Type` does not match the `contentType` declared by the resolved Encoding Object |
| `PathMismatchException` | Request path doesn't match any operation template |
| `PregRuntimeException` | PCRE runtime failure (backtrack limit, recursion limit, or JIT stack exhaustion) while evaluating a JSON Schema `pattern` |
| `RefResolutionException` | Failed to resolve `$ref` reference |
| `SchemaAlreadyRegisteredException` | Schema name+version pair is already registered (thrown by `SchemaRegistry::register()`; use `registerOrReplace()` for explicit overwrite) |
| `SchemaDepthExceededException` | Maximum schema nesting depth exceeded |
| `SchemaIdFragmentException` | Schema `$id` contains a non-empty URI fragment (JSON Schema 2020-12 core No.8.2.1); rejected by the resource registry at `build()` |
| `ServerVariableException` | Server URL template substitution failed: a required `{var}` was missing from the merged map of server variable defaults and `ServerVariableOverride` overrides (thrown by `ServerUrlResolver`; caught during server base-path resolution, where the failing server is skipped) |
| `SpecTooLargeException` | Spec payload exceeded `maxSpecSize` / `maxSpecDepth`, or YAML anchor/alias caps were tripped. Carries only the metric, actual count, and cap -- never the payload |
| `StreamRecordTooLargeException` | Streaming line or record exceeded the internal length cap; extends `\RuntimeException` |
| `TooManyContainsValidationsError` | `contains` keyword evaluated more matching items than the internal cap (DoS defence on attacker-controlled arrays) |
| `TooManyErrorsError` | Composition validator (`oneOf` / `anyOf` / `allOf`) accumulated more errors than the internal cap (DoS defence on deeply-nested schemas) |
| `TooManyItemsForUniqueCheckError` | `uniqueItems: true` evaluated on an array larger than 100 000 items; guards against quadratic uniqueness scans |
| `TooManyRecordsException` | Streaming response (NDJSON / SSE / JSON Text Sequence) yielded more records than `maxStreamingRecords` (default 100 000) |
| `TypeArrayNotSupportedException` | OpenAPI 3.0 document declares `type` as an array (3.0.3 requires a string); build refuses the document. 3.1+ keeps array types |
| `UndefinedResponseException` | Response status code not defined in spec |
| `UnknownCallbackException` | `validateCallback()` invoked with a callback name not declared in the spec; extends `\InvalidArgumentException` |
| `UnknownLinkException` | `resolveLink()` / `resolveLinkWithContext()` invoked with a link name not declared under `components/links`; extends `\InvalidArgumentException` |
| `UnknownWebhookException` | `validateWebhook()` invoked with a webhook name not declared in the spec; extends `\InvalidArgumentException` |
| `UnresolvableCallbackPathException` | Callback runtime template (e.g. `{$request.body#/callback_url}`) cannot be resolved in strict mode |
| `UnresolvableRefException` | `$ref` cannot be resolved against the spec, the registered documents, or the allowed external-ref root. `ExternalRefSecurityException` is surfaced through this class |
| `UnsupportedMediaTypeException` | Content-Type not supported by the operation (requests: always; responses: by default, see `withLenientResponses()`) |
| `UnsupportedSecuritySchemeException` | Spec declares a security scheme type or `http` subscheme with no built-in or registered handler (for example `http/negotiate` or an unknown type). The message points to `withSecuritySchemeHandler()`. Extends `\RuntimeException`, **not** wrapped into the `ValidationException` |
| `ValidationException` | Root validation failure thrown by the `validateRequest()` / `validateResponse()` / `validateSchema()` / `validateCallback()` / `validateWebhook()` entry points; carries the list of `ValidationErrorInterface` errors via `getErrors()`, and `(string) $e` renders only the message; `@api` -- consumers may subclass it to attach domain context |
| `VersionNotFoundException` | Requested schema name or version is not registered (thrown by `SchemaRegistry::getOrFail()`) |
| `VocabularyNotSupportedException` | Document declares `$vocabulary: true` for a vocabulary the validator does not support (core No.8.1.2 refuse semantics) |

## Error Formatters

Choose the appropriate error formatter for your use case:

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Validator\Error\Formatter\SimpleFormatter;    // default
use Duyler\OpenApi\Validator\Error\Formatter\DetailedFormatter;  // with suggestions
use Duyler\OpenApi\Validator\Error\Formatter\JsonFormatter;      // for API responses

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withErrorFormatter(new DetailedFormatter())
    ->build();
```

To format a `ValidationException` without holding a reference to the validator, call `ErrorFormatterInterface::formatException()` directly -- see the example in [Validation Exceptions](#validation-exceptions).

`ErrorFormatterInterface` exposes three methods; `formatException()` is the canonical entry point (the others are useful when you hold individual errors rather than a full exception):

| Method | Signature | Purpose |
|--------|-----------|---------|
| `format` | `(ValidationErrorInterface $error): string` | Render a single validation error |
| `formatMultiple` | `(array $errors): string` | Render a list of `ValidationErrorInterface` instances |
| `formatException` | `(ValidationException $exception): string` | Render every error carried by a `ValidationException` |

By default, `DetailedFormatter` and `JsonFormatter` omit the raw user-supplied value from `InvalidFormatException` errors to prevent accidental disclosure of secrets (passwords, tokens) through error messages into logs and API responses. The value remains accessible via `$exception->value(reveal: true)` for trusted programmatic access (see [Sanitization](#sanitization)). To include the raw value in formatted output (for debugging), construct the formatter with `includeSensitiveValues: true` or use `withDetailedErrors(includeSensitive: true)` on the builder.
