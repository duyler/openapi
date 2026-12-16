# Loading Specifications

A validator is built from an OpenAPI specification with one of the four
`from*` methods of the builder: `fromYamlFile()`, `fromJsonFile()`,
`fromYamlString()`, and `fromJsonString()`. The full list of builder methods
is covered in [configuration.md](../reference/configuration.md); a complete
example specification is given in [getting-started.md](../getting-started.md).

## Loading from a String

```php
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;

$yaml = file_get_contents('openapi.yaml');
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlString($yaml)
    ->build();

$json = file_get_contents('openapi.json');
$validator = OpenApiValidatorBuilder::create()
    ->fromJsonString($json)
    ->build();
```

Spec content is untrusted input and is treated fail-closed: the raw YAML
content is scanned before parsing, and a spec that violates any cap below is
rejected with `SpecTooLargeException` instead of being guessed into a valid
document. A spec loaded from a string also has no directory to derive an
external `$ref` allowed root from; it fails closed at `build()` time when it
contains an external `$ref` and no explicit root was set -- see
[external-refs.md](external-refs.md).

## Loading from a File

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

$validator = OpenApiValidatorBuilder::create()
    ->fromJsonFile('openapi.json')
    ->build();
```

Both methods resolve the real path of the spec file. When the spec contains
external `$ref` references, the builder automatically derives the
`allowedRoot` from the spec file's directory; override it with
`withExternalRefAllowedRoot()` when refs must reach outside the spec
directory -- see [external-refs.md](external-refs.md).

## YAML Anchors and Aliases

Before parsing, the validator scans the raw YAML and enforces the following
caps (constants of `UntrustedYamlGuard`):

| Cap | Limit |
|-----|-------|
| Anchors (`&name`) | 100 |
| Aliases (`*name`) | 1000 |
| Alias chain depth | 10 |
| Alias expansion | 1_000_000 |
| Inline flow nesting depth | 512 |
| Flow indicators (`[` and `{`) | 20_000 |

Exceeding any cap throws `SpecTooLargeException`. The anchor and alias caps
block "billion laughs" expansion bombs before the YAML parser materialises
them. The scanner is conservative and may count a literal `&Word` sequence
inside a double-quoted string as an anchor; treat such specs as trusted or
pre-process them before parsing.
