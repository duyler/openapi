# Feature Coverage

| Feature | Status | Notes |
|---------|--------|-------|
| Serialization (requests, responses, parameters) | Complete | Path, query, header, and cookie parameters; request and response bodies; status codes and headers; works with any PSR-7 implementation |
| JSON Schema Validation (draft 2020-12 keywords) | Complete | Core (`$ref` chains with sibling application, `$id`, `$anchor`, `$defs`, `$dynamicAnchor`, `$dynamicRef`, `$vocabulary` guard), applicators, validation, composition, and `unevaluated*` keywords with per-location evaluation tracking; see [keywords.md](keywords.md). `pattern` and `format: regex`: PCRE dialect; ECMA-262 conformance not provided |
| Format vocabulary | Complete | 26 built-in validators conforming to the draft 2020-12 format test suite except `ecmascript-regex` (PCRE/ECMA-262 engine boundary); see [formats.md](formats.md). Asserted by default; `withFormatAssertionMode(FormatAssertionMode::Annotation)`, `enableStrictFormats()` |
| Webhooks and callbacks | Complete | Incoming webhook requests are validated as operations; callback runtime expressions (`{$request.body#/{pointer}}`, `{$method}`, `{$url}`) are evaluated from a `CallbackContext`, strict fail-closed without a context (complete since 0.11.0); `disableStrictCallbackRuntimeTemplate()` opts out |
| Streaming response validation | Complete | NDJSON, SSE, and JSON Text Sequences (RFC 7464) responses are validated record by record against `itemSchema` |
| Media types | Complete | Complete vs streaming content, sequential media types, binary streams (OAS 3.2 No.4.14); details: [docs/advanced/media-types.md](../advanced/media-types.md) |
| Multipart request bodies | Complete | Named parts, ordered parts, nested encoding, nested `multipart/mixed`, byte ranges, streaming part-by-part validation (OAS 3.2 No.4.15); details: [docs/advanced/media-types.md](../advanced/media-types.md) |
| XML Object | Complete (projection, not XML Schema validation) | Schema-driven projection of XML request bodies (OAS 3.2 No.4.26); details: [docs/advanced/media-types.md](../advanced/media-types.md) |
| Content negotiation | Complete | Request and response, RFC 7231 wildcard matching; fail-closed on unmatched media types (both directions); `withLenientResponses()` opts out; details: [docs/advanced/media-types.md](../advanced/media-types.md) |
| Security scheme validation | Complete at presence/format depth (no token verification) | All five scheme types of the OpenAPI 3.2 model, `deprecated`, `deviceAuthorization` flow, case-insensitive `scheme`, `oauth2MetadataUrl` / `openIdConnectUrl`; runtime checks are opt-in via `enableSecurityValidation()`; `withSecuritySchemeHandler()` registers custom schemes; details: [docs/advanced/security-schemes.md](../advanced/security-schemes.md) |
| Boolean schemas | Complete | `true` / `false` everywhere a schema is expected |
| Unknown schema keywords (strict keywords) | Complete | Unknown keywords are rejected at build time; `disableStrictKeywords()`, `withAllowedUnknownKeywords()` |
| Annotation results | Complete | Unknown keywords, `content*`, and `format` are collected as annotations; `enableContentAssertions()`, `withFormatAssertionMode()` |
| `contentEncoding` / `contentMediaType` / `contentSchema` | Complete | Annotations by default; the opt-in pipeline decodes RFC 4648 encodings and quoted-printable, checks media syntax, and validates `contentSchema` via `enableContentAssertions()` |
| OpenAPI dialect branching | Complete | Derived from the document `openapi` version; 3.0: string `type` only, `$ref` siblings ignored, `nullable` requires explicit `type`; 3.1+: 2020-12 semantics |
| Multi-document descriptions | Complete | OAS 3.2 No.4.1.2: user-supplied documents with retrieval URIs, full parsing before ref resolution; `file://` jail resolver only; `withDocument()`, `withExternalRefResolver()` |
| Custom schema keywords | Complete | An unregistered keyword stays an extras annotation; `withKeywordValidator()` |
| Canonical `explode` default | Complete since 0.11.0 | OAS form semantics: a `form`-style parameter explodes by default, explicit `explode` wins; exploded for `form`/`cookie`; `withLegacyExplodeDefaults()` |
| Parameter `content` validation | Complete since 0.11.0 | Every location (`query`/`header`/`path`/`cookie`): JSON media types decoded, malformed JSON rejected, value validated by the media schema |
| Discriminator semantics | Complete since 0.11.0 | Per dialect: hint with `oneOf` fallback in 3.2, decisive in 3.0/3.1; `withDecisiveDiscriminator()` |
| `readOnly` + `required` relaxation | Complete since 0.11.0 | Relaxed in 3.0 requests (OAS 3.0.3); `enforceRequiredForReadOnly()` |
| Build-time `$id` / `$anchor` diagnostics | Complete since 0.11.0 | Duplicate `$id`, `$id` fragments, and invalid anchor names are enforced at build |
| Numeric formats | Complete since 0.11.0 | `int32`/`int64` under `type: number`, integer-valued floats for `int32`/`int64`, integer acceptance for `float`/`double`; see [formats.md](formats.md) |
| `uniqueItems` / `const` / `enum` numeric equality boundary | Complete (documented boundary; no fix planned) | Integers above 2^53 and their mathematically equal float spellings are not equal |

The feature coverage above is backed by the official JSON-Schema-Test-Suite for draft 2020-12, vendored in the repository and pinned to a specific commit sha. The pin is refreshed as a planned step before a minor release and, additionally, whenever a conformance bug is suspected; it is never refreshed in CI. An update is verified by the rewritten fixture `VERSION` file and a green full test run. The complete update procedure, including the manual metaschema pin, is described in [CONTRIBUTING.md](../../CONTRIBUTING.md#vendored-test-fixtures).
