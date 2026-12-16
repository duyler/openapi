# Duyler OpenAPI Validator

[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=duyler_openapi&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=duyler_openapi)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=duyler_openapi&metric=coverage)](https://sonarcloud.io/summary/new_code?id=duyler_openapi)
[![type-coverage](https://shepherd.dev/github/duyler/openapi/coverage.svg)](https://shepherd.dev/github/duyler/openapi)
[![psalm-level](https://shepherd.dev/github/duyler/openapi/level.svg)](https://shepherd.dev/github/duyler/openapi)
![PHP Version](https://img.shields.io/packagist/dependency-v/duyler/openapi/php?version=dev-main)

OpenAPI 3.2 validator for PHP 8.4+

## Features

- **OpenAPI 3.2 Support** - JSON Schema draft 2020-12 core keywords with dialect branching for 3.0 and 3.1 documents
- **JSON Schema Validation** - applicators, validation, composition, content, and `unevaluated*` keywords; the `pattern` keyword and `format: regex` are evaluated in the PCRE dialect, ECMA-262 conformance is not provided
- **PSR-7 Integration** - validates requests and responses with any PSR-7 implementation
- **Request and Response Validation** - path, query, header, and cookie parameters, request and response bodies, status codes, and headers
- **Content Negotiation** - RFC 7231 wildcard matching, fail-closed on unmatched media types in both directions
- **Multiple Content Types** - JSON, form-data, text, multipart validated part by part straight from the PSR-7 stream, and XML projected through the OpenAPI 3.2 XML Object
- **Streaming Validation** - NDJSON, SSE, and JSON Text Sequences responses validated record by record against `itemSchema`
- **Webhooks and Callbacks** - webhook operations plus callback runtime expressions evaluated from a `CallbackContext`, strict fail-closed by default
- **Security Scheme Validation** - presence and format checks for all five OpenAPI 3.2 scheme types plus a registry for custom handlers; token verification is out of scope
- **Built-in Format Validators** - 26 formats conforming to the draft 2020-12 format test suite except `ecmascript-regex` (PCRE/ECMA-262 engine boundary)
- **Extensibility** - custom format validators, custom keyword validators, strict unknown-keyword handling with per-keyword legalization, and opt-in type coercion
- **Discriminator Support** - polymorphic schemas with dialect-dependent decisive or hint semantics and `defaultMapping` fallback
- **Diagnostics and Integration** - sanitized validation exceptions with multiple error formatters, PSR-6 document caching, and PSR-14 lifecycle events

See the [feature coverage table](docs/reference/feature-coverage.md) for the complete scope.

## Installation

```bash
composer require duyler/openapi
```

Requirements: [docs/reference/requirements.md](docs/reference/requirements.md)

## Quick Start

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$operation = $validator->validateRequest($request);

$validator->validateResponse($response, $operation);
```

Full guide: [docs/getting-started.md](docs/getting-started.md)

## Documentation

Thematic documentation lives in [docs/README.md](docs/README.md):

- usage -- loading specifications, external `$ref` resolution, webhooks and callbacks, link resolution, streaming, PSR-15 middleware
- advanced -- extensibility, type coercion, discriminator, events, schema registry, validator pool, security schemes, media types
- reference -- configuration, keywords, formats, exceptions, requirements, feature coverage
- guides -- performance, migration from league/openapi-psr7-validator

## License

MIT
