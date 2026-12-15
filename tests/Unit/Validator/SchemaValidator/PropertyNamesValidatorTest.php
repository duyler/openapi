<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\SchemaValidator;

use Duyler\OpenApi\Validator\SchemaValidator\PropertyNamesValidator;
use Duyler\OpenApi\Validator\Schema\RefResolver;
use Duyler\OpenApi\Validator\Dto\SchemaValidatorDependencies;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Exception\InvalidPatternException;
use Duyler\OpenApi\Validator\Exception\MaxLengthError;
use Duyler\OpenApi\Validator\Exception\MinLengthError;
use Duyler\OpenApi\Validator\Exception\PatternMismatchError;
use Duyler\OpenApi\Validator\Schema\StatelessValidatorRegistry;
use Duyler\OpenApi\Validator\ValidatorPool;
use Duyler\OpenApi\Validator\Format\BuiltinFormats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function str_repeat;

#[CoversClass(PropertyNamesValidator::class)]
class PropertyNamesValidatorTest extends TestCase
{
    private ValidatorPool $pool;
    private PropertyNamesValidator $validator;

    protected function setUp(): void
    {
        $this->pool = new ValidatorPool();
        $this->validator = new PropertyNamesValidator(new SchemaValidatorDependencies(refResolver: new RefResolver(), statelessValidators: new StatelessValidatorRegistry($this->pool, BuiltinFormats::create()), pool: $this->pool, formatRegistry: BuiltinFormats::create()));
    }

    #[Test]
    public function validate_property_names(): void
    {
        $nameSchema = new Schema(type: 'string', minLength: 3);
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate(['name' => 'John', 'age' => 30], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function enforce_pattern_on_property_names(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '/^[a-z]+$/');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate(['name' => 'John', 'age' => 30], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function throw_error_for_invalid_property_name(): void
    {
        $nameSchema = new Schema(type: 'string', minLength: 5);
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(MinLengthError::class);

        $this->validator->validate(['name' => 'John', 'age' => 30], $schema);
    }

    #[Test]
    public function throw_error_for_pattern_mismatch(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '/^[a-z]+$/');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(PatternMismatchError::class);

        $this->validator->validate(['firstName' => 'John', 'age' => 30], $schema);
    }

    #[Test]
    public function skip_validation_for_non_object(): void
    {
        $nameSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate('string value', $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function skip_when_property_names_is_null(): void
    {
        $schema = new Schema(type: 'object');

        $this->validator->validate(['name' => 'John'], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function validate_empty_object(): void
    {
        $nameSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate([], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function validate_property_names_with_max_length(): void
    {
        $nameSchema = new Schema(type: 'string', maxLength: 10);
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate(['short' => 'value'], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function throw_error_for_long_property_name(): void
    {
        $nameSchema = new Schema(type: 'string', maxLength: 5);
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(MaxLengthError::class);

        $this->validator->validate(['veryLongName' => 'value'], $schema);
    }

    #[Test]
    public function throw_error_for_invalid_regex_pattern_in_property_names(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '[invalid');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "#[invalid#u":');

        $this->validator->validate(['name' => 'value'], $schema);
    }

    #[Test]
    public function does_not_validate_integer_keys_for_lists(): void
    {
        $nameSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'array',
            propertyNames: $nameSchema,
        );

        $this->validator->validate([1, 2, 3], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function validates_string_keys_for_objects(): void
    {
        $nameSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate(['a' => 1], $schema);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function rejects_invalid_string_key_for_object_with_pattern(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '/^[a-z]+$/');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(PatternMismatchError::class);

        $this->validator->validate(['1invalid' => 1], $schema);
    }

    #[Test]
    public function property_names_pattern_over_1024_raw_bytes_throws_invalid_pattern_exception(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '/' . str_repeat('a', 1023) . '/');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Pattern exceeds maximum length of 1024 bytes');

        $this->validator->validate(['name' => 'John'], $schema);
    }

    #[Test]
    public function property_names_pattern_at_1024_raw_bytes_is_accepted(): void
    {
        $nameSchema = new Schema(type: 'string', pattern: '/' . str_repeat('a', 1022) . '/');
        $schema = new Schema(
            type: 'object',
            propertyNames: $nameSchema,
        );

        $this->validator->validate([str_repeat('a', 1022) => 'value'], $schema);

        $this->expectNotToPerformAssertions();
    }
}
