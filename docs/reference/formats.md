# Built-in Format Validators

The package registers the following built-in format validators.

## String Formats

| Format | Validation |
|--------|------------|
| `date-time` | ISO 8601 date-time |
| `date` | ISO 8601 date |
| `time` | ISO 8601 time |
| `email` | Email address (RFC 5321 + RFC 6531 SMTPUTF8) |
| `uri` | URI (RFC 3986 generic syntax) |
| `uuid` | UUID |
| `hostname` | Hostname |
| `ipv4` | IPv4 address |
| `ipv6` | IPv6 address |
| `byte` | Base64-encoded data |
| `duration` | ISO 8601 duration |
| `json-pointer` | JSON Pointer |
| `relative-json-pointer` | Relative JSON Pointer |
| `binary` | Binary file data hint (pass-through, OAS 3.2 No.5.x) |
| `password` | Password hint (pass-through, OAS 3.2 No.5.x) |
| `idn-email` | Internationalized email (RFC 6531 SMTPUTF8) |
| `idn-hostname` | Internationalized hostname (RFC 5890 IDNA2008) |
| `iri` | Internationalized Resource Identifier (RFC 3987) |
| `iri-reference` | Absolute or relative IRI (RFC 3987) |
| `uri-reference` | Absolute or relative URI (RFC 3986 No.4.1) |
| `uri-template` | URI Template (RFC 6570, balanced expressions) |
| `regex` | Regular expression pattern (PCRE dialect; ECMA-262 conformance not provided) |

Valid example values, in table order:

```text
date-time: 2026-01-15T10:30:00Z
date: 2026-01-15
time: 10:30:00Z
email: user@example.com, 用户@例子.广告, user@[127.0.0.1]
uri: https://example.com
uuid: 550e8400-e29b-41d4-a716-446655440000
hostname: example.com
ipv4: 192.168.1.1
ipv6: 2001:db8::1
byte: SGVsbG8gd29ybGQ=
duration: P3Y6M4DT12H30M5S
json-pointer: /path/to/value
relative-json-pointer: 1/property
binary: <file content>
password: secret123!
idn-email: 用户@例子.广告
idn-hostname: 例え.テスト
iri: http://例え.テスト/path
iri-reference: /path, //host/path, ?q=1
uri-reference: /path, //host/path, ?q=1, #frag
uri-template: https://api.example.com/users/{userId}
regex: ^[a-z]+$
```

> The `time` format requires a UTC offset per RFC 3339 No.5.6 (`Z`, `+HH:MM`, or `-HH:MM`). Time strings without an offset (e.g., `10:30:00`) are rejected with `InvalidFormatException`.

## Numeric Formats

| Format | Validation |
|--------|------------|
| `float` | Floating-point number |
| `double` | Double-precision number |
| `int32` | Signed 32-bit integer (range `[-2147483648, 2147483647]`) |
| `int64` | Signed 64-bit integer (range `[PHP_INT_MIN, PHP_INT_MAX]`) |

Valid example values, in table order:

```text
float: 3.14
double: 3.14159265359
int32: 42
int64: 9223372036854775807
```

The `int32` and `int64` formats are registered for both the `integer` and `number` types. Integer values are valid `float` and `double` instances; `INF` and `NAN` are rejected per RFC 8259 No.6.

## Format Assertion Modes

`withFormatAssertionMode()` selects between `FormatAssertionMode::Assertion` (formats are asserted; the package default) and `FormatAssertionMode::Annotation` (formats are collected as validation annotations and never asserted, matching the JSON Schema 2020-12 annotation default of No.7.2.2). The Assertion default is a deliberate package profile for an HTTP contract validator -- it deviates from the spec's annotation-by-default recommendation, and `Annotation` is available when strict conformance is required. In both modes the applied format is recorded in the run annotations, and `enableStrictFormats()` additionally rejects unknown format tokens (assertion mode only).

The builtin format validators conform to the official draft 2020-12 format test suite (all twenty vendored `optional/format/*` sections except `ecmascript-regex` (PCRE/ECMA-262 engine boundary)), and the suite's `format.json` annotation profile is fully green under `FormatAssertionMode::Annotation`.

See [configuration.md](configuration.md) for the full list of builder methods.

## hostname A-label Verification

The `hostname` and `idn-hostname` formats delegate UTS#46 IDNA2008 mapping and validity checks to ICU (ext-intl, a required dependency) via `IdnProcessor`.

A-label verification (`xn--` labels) in `hostname`/`idn-hostname` checks the decoded U-label against a frozen RFC 5892 Appendix B.1 PVALID table derived from Unicode 5.2 -- the version the RFC was published with -- while ICU (ext-intl) validates U-labels against the current Unicode version. Code points assigned after Unicode 5.2 are therefore treated as DISALLOWED by the A-label check, even when modern ICU accepts the corresponding U-label: an A-label whose U-label contains such a newer code point is rejected while the equivalent U-label form may pass. This asymmetry is deliberate conservatism (fail closed) -- trusting the ICU verdict over the frozen table would require overriding a spec-frozen table at runtime and was considered riskier than rejecting rarely used recently assigned code points. Domains composed of pre-Unicode-5.2 code points validate identically in both forms.

## URI Validation Bounds

`oauth2MetadataUrl` (and `openIdConnectUrl`) are format-checked at parse time and at request time as absolute URIs using the ASCII RFC 3986 `FILTER_VALIDATE_URL` predicate; IRI (non-ASCII) metadata URIs are rejected. This is narrower than the IRI forms the `iri` format accepts and is deliberate: metadata URLs are validated without ICU dependency. Schemas asserting `format: iri` are unaffected.
