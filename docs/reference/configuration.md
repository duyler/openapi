# Configuration

The builder is immutable: every configuration method returns a builder with the option applied.

## Builder Methods

| Method | Description | Default |
|--------|-------------|---------|
| `create()` | Static factory entry point; returns a fresh builder instance. | - |
| `build()` | Terminal method -- materialises the spec, wires dependencies, and returns an `OpenApiValidatorInterface`. | - |
| `fromYamlFile()` | Load spec from YAML file | - |
| `fromJsonFile()` | Load spec from JSON file | - |
| `fromYamlString()` | Load spec from YAML string | - |
| `fromJsonString()` | Load spec from JSON string | - |
| `withCache()` | Enable PSR-6 caching | `null` |
| `withEventDispatcher()` | Set PSR-14 event dispatcher | `null` |
| `withErrorFormatter()` | Set error formatter | `SimpleFormatter` |
| `withDetailedErrors()` | Use `DetailedFormatter`; passing `true` includes sensitive values in output | `DetailedFormatter` (sensitive values omitted) |
| `withSecurityVerboseLogging()` | Debug-level logging of security validation details and external ref paths | `null` |
| `withFormat()` | Register custom format | - |
| `withKeywordValidator()` | Register a validator for a custom schema keyword; the keyword value is read from schema `extras`, registered keywords dispatch after the built-in set | - |
| `withAllowedUnknownKeywords()` | Legalize individual unknown schema keywords point-wise under the default strict-keywords mode | `[]` |
| `disableStrictKeywords()` | Restore the annotation mode for unknown schema keywords: they stay in `extras` and produce annotations instead of failing the build | `false` (strict rejection is the default) |
| `withFormatAssertionMode()` | Select the format keyword semantics: `FormatAssertionMode::Assertion` (assert, default) or `FormatAssertionMode::Annotation` (collect as annotations only, matching the JSON Schema 2020-12 default) | `FormatAssertionMode::Assertion` |
| `withLenientResponses()` | Restore permissive response content negotiation: a response media type matching no declared media type skips body validation and dispatches `UnsupportedResponseMediaTypeWarningEvent` instead of throwing `UnsupportedMediaTypeException` | `false` (fail-closed default) |
| `withSecuritySchemeHandler()` | Register a custom security scheme handler (repeatable; the last registration wins for schemes its `supports()` claims) | built-in handler set |
| `withExternalRefResolver()` | Replace the builtin `file://`-only external `$ref` resolver (for example with an HTTP resolver); covered in [external-refs.md](../usage/external-refs.md) | `null` (builtin `FileExternalRefResolver`) |
| `withDocument()` | Register a companion OpenAPI document by intended retrieval URI for external `$ref` resolution; parsed in full at registration time | - |
| `withValidatorPool()` | Set custom validator pool | `new ValidatorPool()` |
| `withLogger()` | Set PSR-3 logger | `null` |
| `withEmptyArrayStrategy()` | Set empty array validation strategy | `AllowBoth` |
| `enableCoercion()` | Enable type coercion | `false` |
| `disableStrictCoercion()` | Restore legacy lax type coercion (loose boolean/integer/number casting) | `true` (strict default) |
| `enableNullableAsType()` | Enable nullable validation | `true` |
| `disableNullableAsType()` | Disable nullable validation | `false` |
| `enableSecurityValidation()` | Enable security scheme validation for requests | `false` |
| `enableStrictFormats()` | Reject unknown format values instead of skipping | `false` |
| `enableReportDeprecated()` | Log deprecated schema elements via PSR-3 logger | `true` |
| `enableServerPathResolution()` | Strip server base path from request path before matching | `false` |
| `disableStrictCallbackRuntimeTemplate()` | Opt out of strict callback runtime template resolution. **SECURITY WARNING**: unresolvable callback expressions like `{$request.body#/callback_url}` are treated as wildcards that accept any URL, enabling SSRF via attacker-controlled callback URLs. Use only when callback URLs are validated at the application level. | `false` (opt-in legacy mode) |
| `withLegacyExplodeDefaults()` | Restore the 0.10 `explode` default: `form`-style parameters no longer explode by default (the 0.11 canonical default explodes `form`-style parameters, explicit `explode` in the spec always wins) | `false` (canonical explode default since 0.11) |
| `enforceRequiredForReadOnly()` | Enforce `required` for `readOnly` properties during request validation even in OpenAPI 3.0 documents (OAS 3.0.3 defers `required` for `readOnly` to the response; sending a `readOnly` property stays rejected either way) | `false` (request relaxation is the 3.0 default since 0.11) |
| `withDecisiveDiscriminator()` | Make the discriminator decisive in OpenAPI 3.2 documents: an unknown or invalid discriminator value rejects the payload instead of falling back to plain `oneOf` validation; 3.0/3.1 keep decisive semantics | `false` (hint semantics in 3.2 since 0.11) |
| `withUnmaskedExternalEnumValues()` | Disables masking of enum/const values from external documents in validation messages | `masked` |
| `withExternalRefAllowedRoot()` | Directory that external `file://` `$ref` references must stay inside | `null` (auto-derived from spec path for file-loaded specs) |
| `withExternalRefMaxBytes()` | Set max external ref file size | `10485760` (10 MB) |
| `withMaxSpecSize()` | Max allowed spec payload size in bytes (YAML and JSON) | `1048576` (1 MB) |
| `withMaxSpecDepth()` | Max allowed spec nesting depth | `100` |
| `withMaxJsonBodySize()` | Max size for non-multipart request and response bodies (JSON, XML, text); larger bodies are rejected before being fully materialised | `10485760` (10 MB) |
| `withMaxMultipartBodySize()` | Max size for multipart request and response bodies (typically larger uploads) | `52428800` (50 MB) |
| `withMaxRegexBacktracks()` | Defensive `pcre.backtrack_limit` applied to schema `pattern` evaluation (ReDoS defence) | `10_000` |
| `withMaxStreamingRecords()` | Max number of records accepted from a single streaming response | `100000` |
| `enableStrictStreaming()` | Malformed stream records throw `MalformedStreamRecordException` instead of being logged and skipped | `false` |
| `disableStrictStreaming()` | Restore default fail-open streaming behaviour (malformed records logged and skipped) | `false` |
| `enableContentAssertions()` | Assert content keywords instead of collecting them as annotations: decode by `contentEncoding`, check `contentMediaType` syntax, validate `contentSchema` through the pipeline (decoded values over `withMaxJsonBodySize()` raise `DecodedContentTooLargeException`); the outcome is exposed as `ContentValidationResult` via `ValidationContext::contentResult()` / `contentResults()` / `contentResultAtPath()` -- see below | `false` (annotation-only; the lazy result never affects the outcome) |

Deprecated reporting is enabled by default; without a PSR-3 logger the warnings go to `NullLogger` and produce no output. To suppress them, omit the logger (there is no `disableReportDeprecated()` method).

The content assertion result is exposed per validation run through `ValidationContext::contentResult()` (the first instance in traversal order). Every content instance of the run -- array items, object properties, nested instances, merged branch results -- is addressable through `ValidationContext::contentResults()` keyed by data path (for example `/0`, `/props/payload`) and through `ValidationContext::contentResultAtPath(string $path)`. Deferred results compute lazily on the first read after the run finishes and stay memoized. Failed branch results never enter the list; when several results reach the same data path (matching `oneOf`/`anyOf` branches), the first attach in traversal/merge order wins. Instances carrying only `contentEncoding` (without `contentMediaType`) join the list in annotation mode only; with content assertions enabled the encoding validator asserts without attaching a result.

## EmptyArrayStrategy

When a schema expects `type: array` and the value is an empty array `[]`, JSON does not distinguish an empty array from an empty object; this strategy controls how the validator treats empty arrays:

| Strategy | Behavior |
|----------|----------|
| `AllowBoth` (default) | Empty arrays pass validation for both `array` and `object` types |
| `PreferArray` | Empty arrays are treated as arrays, not objects |
| `PreferObject` | Empty arrays are treated as objects, not arrays |
| `Reject` | Empty arrays are rejected for both `array` and `object` types |

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Validator\EmptyArrayStrategy;

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withEmptyArrayStrategy(EmptyArrayStrategy::PreferArray)
    ->build();
```

## Example Configuration

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Cache\SchemaCache;
use Duyler\OpenApi\Validator\Error\Formatter\DetailedFormatter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

$cachePool = new FilesystemAdapter();
$schemaCache = new SchemaCache($cachePool, 3600);

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withCache($schemaCache)
    ->withErrorFormatter(new DetailedFormatter())
    ->enableCoercion()
    ->build();
```
