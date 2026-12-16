# Requirements

- **PHP 8.4 or higher** - uses modern PHP features (readonly classes, match expressions, etc.)

## PHP Extensions

All six extensions are mandatory, with no fallback: an environment missing any of them
cannot install the package (composer enforces the requirement at install time).

| Extension | Role |
|-----------|------|
| `ext-bcmath` | Exact `multipleOf` arithmetic for large numbers (int64, snowflake IDs) |
| `ext-ctype` | Character-type checks in pattern validation and parsing paths |
| `ext-intl` | IDNA/UTS#46 mapping and validation for `hostname` and `idn-hostname` |
| `ext-libxml` | Secure parsing of XML request bodies |
| `ext-mbstring` | UTF-8 string handling |
| `ext-simplexml` | XML document representation for XML request bodies |

## Dependencies

The package requires the following PSR interfaces and the YAML parser; concrete
implementations are chosen by the consumer (composer `suggest` lists reference
implementations).

| Package | Purpose |
|---------|---------|
| `psr/http-message` ^2.0 | PSR-7 HTTP messages; use any PSR-7 implementation (`nyholm/psr7`, `guzzle/psr7`, `laminas/laminas-diactoros`) |
| `psr/cache` ^3.0 | PSR-6 cache pool for schema caching (e.g., `symfony/cache`) |
| `psr/event-dispatcher` ^1.0 | PSR-14 event dispatcher (e.g., `symfony/event-dispatcher`) |
| `psr/log` ^3.0 | PSR-3 logger interface; a logger can be passed via `withLogger()` |
| `duyler/yaml` ^1.1 | YAML parsing of OpenAPI documents |

Note that this repository's CI installs dependencies with `--ignore-platform-reqs`, so the
platform requirements above are verified by composer when a consumer installs the package,
not by CI.
