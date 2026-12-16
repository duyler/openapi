# Discriminator Validation

Polymorphic payloads are validated through the OpenAPI `discriminator` object:
one property value selects the concrete subschema, and the validator resolves
that subschema instead of trying every composition branch. The example
specification in [getting-started.md](../getting-started.md) contains the
`Pet`/`Cat`/`Dog` discriminator family; the fragment below extends it with
`defaultMapping`. All builder options are listed in
[configuration.md](../reference/configuration.md).

## How Discriminators Are Resolved

The discriminator value is read from the payload and resolved in this order:

1. The `propertyName` property must be present in the payload and hold a
   string. Violations raise `DiscriminatorMismatchException` (non-object
   data), `MissingDiscriminatorPropertyException`, or
   `InvalidDiscriminatorValueException`; the error taxonomy is in
   [exceptions.md](../reference/exceptions.md).
2. An explicit `mapping` entry for the value is followed first.
3. Otherwise a candidate whose `$ref` last path segment equals the value is
   used. Candidates are collected from every declared composition keyword
   (`oneOf`, `anyOf`, `allOf`) following JSON Schema 2020-12, and nested
   composition candidates are tried recursively -- a non-matching nested
   candidate does not abort the search, the remaining candidates are tried
   before the validator gives up.
4. `defaultMapping` is the final fallback for any unresolved discriminator
   value, regardless of whether `propertyName` is set. A discriminator with
   neither `propertyName` nor `defaultMapping` validates nothing.
5. If nothing matches, `UnknownDiscriminatorValueException` is thrown.

```yaml
components:
  schemas:
    Pet:
      type: object
      required: [petType]
      discriminator:
        propertyName: petType
        mapping:
          cat: '#/components/schemas/Cat'
          dog: '#/components/schemas/Dog'
        defaultMapping: '#/components/schemas/Cat'
      oneOf:
        - $ref: '#/components/schemas/Cat'
        - $ref: '#/components/schemas/Dog'
```

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->build();

// Resolves through the mapping and validates against Cat
$validator->validateSchema(
    ['petType' => 'cat', 'name' => 'Fluffy'],
    '#/components/schemas/Pet',
);

// No mapping entry and no matching name: defaultMapping selects Cat
$validator->validateSchema(
    ['petType' => 'bird', 'name' => 'Sam'],
    '#/components/schemas/Pet',
);
```

## Decisive Discriminator

In OpenAPI 3.2 documents the discriminator is a hint by default: an unknown,
missing, or invalid discriminator value falls back to plain `oneOf` validation
instead of rejecting the payload. In 3.0/3.1 documents the discriminator is
always decisive.

`withDecisiveDiscriminator()` opts out of the hint semantics in 3.2: an
unresolved discriminator value then rejects the payload through the
discriminator exceptions listed above instead of falling back.

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->withDecisiveDiscriminator()
    ->build();
```
