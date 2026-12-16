# Documentation

Thematic map of the package documentation.

## Getting Started
- [Getting started](getting-started.md) -- full quick start: complete openapi.yaml example,
  validator interface, Operation, getDocument, PSR-7.

## Usage
- [Loading specifications](usage/loading-specs.md) -- from* methods, YAML anchor/alias caps.
- [External `$ref` resolution](usage/external-refs.md) -- builtin resolver, allowedRoot,
  custom resolvers, withDocument.
- [Webhooks and callbacks](usage/webhooks-and-callbacks.md) -- CallbackContext, runtime
  expressions, strict/lax fail-closed.
- [Link resolution](usage/links.md) -- resolveLink, LinkContext, runtime expression table.
- [Streaming](usage/streaming.md) -- NDJSON, SSE, JSON Text Sequences.
- [PSR-15 middleware](usage/psr15-middleware.md) -- middleware example.

## Advanced
- [Extensibility](advanced/extensibility.md) -- custom formats/keywords, overriding,
  strict keywords.
- [Type coercion](advanced/coercion.md) -- strict/lax coercion.
- [Discriminator](advanced/discriminator.md) -- polymorphic schemas, defaultMapping.
- [Events](advanced/events.md) -- PSR-14 events, dispatcher.
- [Schema registry](advanced/schema-registry.md) -- named documents, versioning.
- [Validator pool](advanced/validator-pool.md) -- LRU, concurrency, locks.
- [Security schemes](advanced/security-schemes.md) -- scheme validation, mTLS, handlers.
- [Media types](advanced/media-types.md) -- multipart, XML, content negotiation.

## Reference
- [Configuration](reference/configuration.md) -- all 47 builder methods, EmptyArrayStrategy.
- [Keywords](reference/keywords.md) -- 40 dispatched keywords, core/annotation lists.
- [Formats](reference/formats.md) -- 26 built-in formats, regex boundary.
- [Exceptions](reference/exceptions.md) -- error reference, sanitization, formatters.
- [Requirements](reference/requirements.md) -- PHP 8.4+, six ext-*, PSR packages.
- [Feature coverage](reference/feature-coverage.md) -- coverage table, fixture pin policy.

## Guides
- [Performance](guides/performance.md) -- PSR-6 cache, long-running processes.
- [Migration](guides/migration.md) -- from league/openapi-psr7-validator.
