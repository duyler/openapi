# Supported JSON Schema Keywords

The validator dispatches the following draft 2020-12 keywords:

## Type

| Keyword | Description |
|---------|-------------|
| `type` | Type name: string, number, integer, boolean, array, object, null |
| `enum` | Enumerated values |
| `const` | Constant value |
| `deprecated` | Reports deprecated elements; see Annotation Keywords |
| `readOnly` | Directional enforcement; see Annotation Keywords |
| `writeOnly` | Directional enforcement; see Annotation Keywords |

The OpenAPI `nullable` keyword allows null values and is enabled by default; call `disableNullableAsType()` to treat `nullable: true` as not allowing null values.

## String

| Keyword | Description |
|---------|-------------|
| `minLength` | Minimum string length |
| `maxLength` | Maximum string length |
| `pattern` | Regular expression pattern; see Pattern Validation |
| `format` | Format validation; the registered format validators are listed in [formats](formats.md) |
| `contentEncoding` | Content annotation; asserted with `enableContentAssertions()` |
| `contentMediaType` | Content annotation; asserted with `enableContentAssertions()` |

String length is counted in Unicode code points: a supplementary character outside the BMP counts as one, so a four-byte UTF-8 character satisfies `maxLength: 1`. This differs from UTF-16 code-unit counting, where supplementary characters count as 2.

## Numeric

| Keyword | Description |
|---------|-------------|
| `minimum` | Inclusive lower bound |
| `maximum` | Inclusive upper bound |
| `exclusiveMinimum` | Exclusive lower bound |
| `exclusiveMaximum` | Exclusive upper bound |
| `multipleOf` | Numeric multiple |

`multipleOf` for int64 values (e.g. snowflake IDs up to `PHP_INT_MAX`) is computed exactly through the bcmath extension, which is a required dependency.

## Array

| Keyword | Description |
|---------|-------------|
| `items` | Validates array items |
| `prefixItems` | Validates items by position |
| `minItems` | Minimum item count |
| `maxItems` | Maximum item count |
| `uniqueItems` | Requires unique items |
| `contains` | Requires at least one item matching the subschema |
| `unevaluatedItems` | Validates items not evaluated by other keywords |

The `minContains` and `maxContains` bounds qualify `contains`: `minContains` defaults to 1, and `maxContains` rejects arrays with more matching items than the bound.

`uniqueItems`, `enum`, and `const` use JSON instance equality: `1` and `1.0` are equal, object key order is irrelevant, and `bool` is distinct from `int`. Numeric comparison goes through an internal scalar key codec, so an integer above the IEEE-754 double safe-integer boundary (2^53) and its mathematically equal float spelling are **not** considered equal -- comparisons above that boundary stay per-type (int vs float). Arrays larger than 100 000 items are rejected for `uniqueItems` instead of being scanned for duplicates.

## Object

| Keyword | Description |
|---------|-------------|
| `properties` | Property definitions |
| `required` | Required properties |
| `additionalProperties` | Rules for properties not listed in `properties` |
| `minProperties` | Minimum property count |
| `maxProperties` | Maximum property count |
| `patternProperties` | Pattern-based property validation |
| `propertyNames` | Property name validation |
| `dependentRequired` | Conditionally required properties |
| `dependentSchemas` | Conditionally applied schemas |
| `unevaluatedProperties` | Validates properties not evaluated by other keywords |

Both unevaluated keywords are honoured -- including across `allOf` / `anyOf` / `oneOf`, `if`/`then`/`else`, `$ref`, `contains`, and discriminator-routed branches -- through the canonical validator path returned by `OpenApiValidatorBuilder::build()`.

## Composition

| Keyword | Description |
|---------|-------------|
| `allOf` | Must match all schemas |
| `anyOf` | Must match at least one schema |
| `oneOf` | Must match exactly one schema |
| `not` | Must not match the schema |
| `if` | Conditional validation together with `then` / `else` |
| `dynamicRef` | Dynamic scoping; resolves the `$dynamicRef` target per encounter |

The OpenAPI `discriminator` keyword routes polymorphic schemas; it is not part of the dispatch table above.

## Core Keywords

- `$schema` - Stored as the document dialect (`jsonSchemaDialect`)
- `$id` / `$anchor` - Schema identification and plain-name fragments
- `$defs` - Schema definitions referenced by `$ref`
- `$ref` - Schema references
- `$dynamicAnchor` / `$dynamicRef` - Dynamic scoping (outermost anchor, per-encounter resolution)
- `$vocabulary` - Vocabulary declaration guard
- `$comment` - Ignored annotation

The dispatch table uses the registry key `dynamicRef` verbatim, without the dollar prefix of the documented core form `$dynamicRef`.

## Annotation Keywords

- `title` / `description` / `summary` - Documentation annotations (`summary` is the 3.2 `$ref` sibling)
- `default` - Default value annotation
- `example` / `examples` - Example annotations
- `contentSchema` - Content annotation; asserted with `enableContentAssertions()`
- `deprecated` - Deprecated elements are reported via PSR-14 warning and PSR-3 logger (see `enableReportDeprecated()`)
- `readOnly` / `writeOnly` - Directional enforcement: `readOnly` properties are rejected in request payloads, `writeOnly` in response payloads
- `externalDocs` / `xml` - OpenAPI base-vocabulary annotations

## Pattern Validation

All regular expressions in schemas are validated at parse time; an invalid pattern throws `InvalidPatternException`. Patterns are honoured on the `pattern`, `patternProperties`, and `propertyNames` keywords. Delimiters are added automatically, so both `^test$` and `/^test$/` work identically -- whether the pattern comes from a spec or from a `new Schema(pattern: ...)` value object. Both regex surfaces -- the `pattern` keyword family and `format: regex` -- share one hard limit: a raw pattern longer than 1024 bytes is rejected (`InvalidPatternException` / `InvalidFormatException` respectively), and the limit counts bytes, not characters.
