# Media Types

The validator classifies every request and response media type per OpenAPI 3.2
No.4.14 and routes the body to the matching pipeline; the security requirements
of an operation are validated separately (see
[security-schemes.md](security-schemes.md)). All builder options are listed in
[configuration.md](../reference/configuration.md).

## Classification (OpenAPI 3.2 No.4.14)

Response media types are classified per No.4.14.3:

- **Complete content** (`application/json`, `application/xml`, `text/*`, form
  media types) is buffered within the body-size caps and validated as one
  document.
- **Sequential media types** (`application/jsonl` / `application/x-ndjson`,
  `application/json-seq`, `text/event-stream`) are validated record by record
  against `itemSchema` (see [streaming.md](../usage/streaming.md)).
- **Binary streams** (for example `application/octet-stream`) are pass-through
  bodies bounded by the body-size caps; their schema (if any) is asserted
  against the raw value.

Multipart requests route through the streaming entry point
(`RequestBodyValidatorInterface::validateStream()`) and are split part by part
straight from the PSR-7 stream; bodies without positional encodings
(`prefixEncoding`/`itemEncoding`) fall back to the buffered pipeline
(`MultipartBodyParser`) after a limit-checked read. Integrators implementing
`RequestBodyValidatorInterface` directly must provide `validateStream()`.

## Multipart Request Bodies

Multipart bodies (OAS 3.2 No.4.15) are mapped onto the declared schema:

- Object schemas populate properties from `Content-Disposition` names; repeated
  names collect into arrays.
- Ordered (unnamed) multipart bodies with an array schema map parts to
  `prefixItems`/`items` and `prefixEncoding`/`itemEncoding` by position;
  `Content-Disposition` names do not participate.
- Encoding Objects reached through `prefixEncoding`/`itemEncoding`/`encoding`
  apply one level deep to nested parts, including wire-splitting of nested
  `multipart/mixed` (deeper nesting raises `MultipartNestingDepthException`).
- Part headers in Encoding Objects carry full Header Object semantics:
  referenced headers resolve from `#/components/headers/...` (external or
  malformed header `$ref` values stay unresolved and are treated as
  declarations without a schema), required headers raise
  `MissingPartHeaderError`, and content-based headers
  (`content.<media type>.schema`) are value-validated with coercion. A `$ref`
  nested inside a `content` schema is not resolved; such headers keep
  presence-only semantics. Byte-range headers parse strictly per RFC 9110
  (`InvalidContentRangeException` otherwise).
- Encoding `contentType` accepts the string or list form, and media type keys
  with parameters match by media type proper.

Streaming-path limitations: whole-array keywords (`minItems`, `maxItems`) and
media-type-level example warnings are not applied on the streaming
ordered-multipart path (part-level assertions are); a whitespace-only body
against `required: true` is not rejected there (a zero-byte stream still is); a
body whose media type has no declared schema is skipped silently on the
streaming path, matching the buffered pass-through semantics. XML leaves inside
multipart keep the 1 MiB XML byte cap and raise `BodyTooLargeException` beyond
it (the error reference is [exceptions.md](../reference/exceptions.md)).

## XML Object

XML request bodies (`application/xml`, `text/xml`) are projected through the
XML Object model (OAS 3.2 No.4.26) with `XmlValueReader` reading the SimpleXML
values for the mapping: element/attribute matching by
`name`/`namespace`/`prefix`, `nodeType` handling including `none` (subschemas
inline under the parent node), unwrapped and `wrapped` arrays, positional
`prefixItems`, and No.4.26.5 null handling (`xsi:nil="true"` maps to `null`;
an omitted nullable attribute maps to `null`; an absent element never infers
`null`). An empty element maps to a value typed by its schema (`''` for
scalars, `[]`/`{}` for composite types), never to `null`. Whitespace-only leaf
text stays untrimmed. Schemas carrying `$ref`/`$dynamicRef` default to
`nodeType: none`, and `$ref` nested inside `properties` subschemas is not
resolved by the XML mapper: such properties are omitted from the projected
value (required properties then fail closed, optional ones pass through
untouched). The mapping is schema-driven projection only -- it is not XML
Schema validation.

## Content Negotiation

Request and response body validation share one matcher and honour RFC 7231
No.3.1.1.1 wildcard patterns declared in the OpenAPI specification. The most
specific declaration wins:

1. Exact match (e.g., `application/json`)
2. Subtype wildcard (e.g., `application/*`)
3. Universal wildcard (`*/*`)

When a wildcard declaration matches, the body is parsed according to the
concrete `Content-Type` sent by the client, so a spec `application/*` with a
`Content-Type: application/json` body is decoded as JSON. The negotiation is
symmetric: a request or a response whose `Content-Type` does not match any
declared media type is rejected with `UnsupportedMediaTypeException`
(fail-closed). `withLenientResponses()` restores the permissive response
behavior and makes every skip observable: each skipped response body dispatches
an `UnsupportedResponseMediaTypeWarningEvent` (PSR-14, see
[events.md](events.md)) carrying the unmatched media type.
