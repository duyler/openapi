# Extensibility

Validation is extended through two interfaces registered on the builder before
`build()`: format validators add or replace checks behind the `format` keyword,
and keyword validators attach validators to schema keywords, including custom
ones. The full list of builder methods is in
[configuration.md](../reference/configuration.md); type conversion of validated
values is configured separately in [coercion.md](coercion.md).

## Custom Format Validators

Implement `Duyler\OpenApi\Validator\Format\FormatValidatorInterface` and
register the instance for a `(type, format)` pair with `withFormat()`:

```php
use Duyler\OpenApi\Validator\Format\FormatValidatorInterface;
use Duyler\OpenApi\Validator\Exception\InvalidFormatException;

class PhoneNumberValidator implements FormatValidatorInterface
{
    public function validate(mixed $data): void
    {
        if (!is_string($data) || !preg_match('/^\+?[1-9]\d{1,14}$/', $data)) {
            throw new InvalidFormatException(
                'phone',
                $data,
                'Value must be a valid E.164 phone number'
            );
        }
    }
}

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withFormat('string', 'phone', new PhoneNumberValidator())
    ->build();
```

A validator rejects a value by throwing `InvalidFormatException`; the raw value
is omitted from formatted messages and is only available through
`value(reveal: true)` (see [exceptions.md](../reference/exceptions.md)).

Formats registered via `withFormat()` override built-in validators whenever
both target the same `(type, format)` pair -- the same mechanism is used to
replace built-ins (see
[Overriding Built-in Validators](#overriding-built-in-validators)). The full
table of built-in formats is in [formats.md](../reference/formats.md).

## Custom Keyword Validators

Implement `Duyler\OpenApi\Validator\Schema\KeywordValidatorInterface` and
register it under a keyword name with `withKeywordValidator()`:

```php
use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\AbstractValidationError;
use Duyler\OpenApi\Validator\Schema\KeywordValidatorInterface;

final class EvenNumberError extends AbstractValidationError
{
    public function __construct(mixed $data, string $dataPath)
    {
        parent::__construct(
            message: sprintf('Value must be an even number at %s', $dataPath),
            keyword: 'x-even',
            dataPath: $dataPath,
            schemaPath: '/x-even',
            params: ['value' => $data],
        );
    }
}

class EvenNumberKeywordValidator implements KeywordValidatorInterface
{
    public function appliesTo(Schema $schema): bool
    {
        return null !== ($schema->extras['x-even'] ?? null);
    }

    public function validate(mixed $data, Schema $schema, ValidationContext $context): void
    {
        if (0 !== $data % 2) {
            throw new EvenNumberError($data, $context->path());
        }
    }
}

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withKeywordValidator('x-even', new EvenNumberKeywordValidator())
    ->build();
```

The keyword value is read from the schema `extras` collected by the parser;
custom keywords are never added to the schema model. Multiple
`withKeywordValidator()` calls accumulate, and re-registering a keyword
replaces its validator while keeping its dispatch slot. The replacement is
complete for stateless-dispatched keywords only: the built-in `items`,
`properties`, and `oneOf` keywords are additionally dispatched by the context
path, which always runs its unconditional built-in handling, so a validator
registered under them runs in addition to it and cannot fully replace it.
Registered keywords run after the whole built-in set (including
`unevaluatedItems`/`unevaluatedProperties`), so applicator-style custom
keywords cannot place themselves ahead of them. A keyword without a
registration stays an extras annotation (see `ValidationContext::annotations()`)
and does not affect the validation outcome.

Unknown schema keywords are rejected at `build()` time by default; registering
a validator for a keyword doubles as legalizing it. See
[Strict Keywords and Unknown Keyword Handling](#strict-keywords-and-unknown-keyword-handling)
for the legal set and the opt-out methods. The full dispatch table of supported
keywords is in [keywords.md](../reference/keywords.md).

## Overriding Built-in Validators

Any built-in format validator can be replaced with a custom implementation,
because custom and built-in registrations share the `withFormat()` mechanism:

```php
$customEmailValidator = new class implements FormatValidatorInterface {
    public function validate(mixed $data): void
    {
        if (!filter_var($data, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidFormatException('email', $data, 'Invalid email');
        }
    }
};

$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withFormat('string', 'email', $customEmailValidator)
    ->build();
```

The documented guarantees of the built-in `regex` validator belong to that
implementation: it validates the PCRE dialect without ECMA-262 conformance,
rejects raw patterns longer than 1024 bytes before compilation, and never
reveals the validated value in its error messages (see
[formats.md](../reference/formats.md) and
[exceptions.md](../reference/exceptions.md)). Replacing it does not add an
ECMA-262 engine -- the package does not provide one in any configuration.

## Strict Keywords and Unknown Keyword Handling

Unknown schema keywords are rejected at `build()` time by default: any keyword
outside the legal set -- JSON Schema 2020-12 and OAS base-vocabulary keywords,
vendor `x-` extensions, legacy `$recursiveRef`/`$recursiveAnchor`, keywords
registered through `withKeywordValidator()`, and the
`withAllowedUnknownKeywords()` allow-list -- raises `InvalidSchemaException`
naming the keyword, so typos such as `requird` fail fast.
`disableStrictKeywords()` restores annotation mode, and registering a keyword
validator doubles as legalizing that keyword. The guard covers the main spec
only; documents registered with `withDocument()` are not traversed. See
[Custom Keyword Validators](#custom-keyword-validators) for the registration
semantics.
