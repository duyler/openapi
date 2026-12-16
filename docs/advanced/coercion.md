# Type Coercion

By default the validator is strict (fail-closed): no implicit type conversion
is performed, and a numeric string such as `"123"` stays a string until the
declared `type` rejects it. All builder options are listed in
[configuration.md](../reference/configuration.md); the extension interfaces
behind `withFormat()` and `withKeywordValidator()` are covered in
[extensibility.md](extensibility.md).

## Enabling Coercion

`enableCoercion()` turns on automatic type conversion for request parameters
(query, path, headers, cookies) and for JSON body values alike:

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->enableCoercion()
    ->build();
```

Strings are converted to their declared types, and non-string scalars produced
by `json_decode(..., true)` are normalised too (`bool true` -> `int 1` for
`type: integer`, `int 42` -> `"42"` for `type: string`). Union types such as
`type: [integer, string]` try each branch in order and use the first
successful coercion.

Coercion is strict once enabled. A string that does not form a valid numeric
value for `type: integer` or `type: number` is not coerced and fails with
`TypeMismatchError`. A string is accepted for `type: boolean` only from the
`true`, `false`, `1`, `0`, `yes`, `no`, `on`, `off` vocabulary
(case-insensitive). A float is converted to `type: integer` only when it is
integral, inside the int64 range, and below the 2^53 IEEE-754 safe-integer
boundary. Overflow and precision-loss guards remain active: a numeric string
that overflows the IEEE-754 double range, loses precision in the float
round-trip, or carries a scientific-notation exponent beyond the
double-precision boundary (`InvalidNumericStringException`, see
[exceptions.md](../reference/exceptions.md)) is rejected rather than silently
cast.

## Lax Coercion

`disableStrictCoercion()` restores the legacy lax casting behaviour:

```php
$validator = OpenApiValidatorBuilder::create()
    ->fromYamlFile('openapi.yaml')
    ->enableCoercion()
    ->disableStrictCoercion()
    ->build();
```

In lax mode a string that does not form a value the target type can hold
exactly is left as-is and reported by the regular type validation, a float
with a fractional part stays a float under `type: integer`, and any string
outside the boolean vocabulary casts to a boolean under `type: boolean`. The
overflow and precision-loss guards remain active in this mode too.
