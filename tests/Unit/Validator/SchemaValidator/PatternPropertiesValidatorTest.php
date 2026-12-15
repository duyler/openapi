<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\SchemaValidator;

use Duyler\OpenApi\Validator\SchemaValidator\PatternPropertiesValidator;
use Duyler\OpenApi\Validator\Schema\RefResolver;
use Duyler\OpenApi\Validator\Dto\SchemaValidatorDependencies;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Exception\InvalidPatternException;
use Duyler\OpenApi\Validator\Exception\MinLengthError;
use Duyler\OpenApi\Validator\Schema\StatelessValidatorRegistry;
use Duyler\OpenApi\Validator\ValidatorPool;
use Duyler\OpenApi\Validator\Format\BuiltinFormats;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;
use function str_repeat;

#[CoversClass(PatternPropertiesValidator::class)]
class PatternPropertiesValidatorTest extends TestCase
{
    private ValidatorPool $pool;
    private PatternPropertiesValidator $validator;

    #[Override]
    protected function setUp(): void
    {
        $this->pool = new ValidatorPool();
        $this->validator = new PatternPropertiesValidator(new SchemaValidatorDependencies(refResolver: new RefResolver(), statelessValidators: new StatelessValidatorRegistry($this->pool, BuiltinFormats::create()), pool: $this->pool, formatRegistry: BuiltinFormats::create()));
    }

    #[Test]
    public function validate_pattern_properties(): void
    {
        $patternSchema = new Schema(type: 'string', minLength: 3);
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^meta_/' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['meta_info' => 'data'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function apply_multiple_patterns(): void
    {
        $patternSchema1 = new Schema(type: 'string', minLength: 3);
        $patternSchema2 = new Schema(type: 'integer');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^str_/' => $patternSchema1,
                '/^num_/' => $patternSchema2,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['str_val' => 'hello', 'num_val' => 42], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function throw_error_for_invalid_pattern_property(): void
    {
        $patternSchema = new Schema(type: 'string', minLength: 10);
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^meta_/' => $patternSchema,
            ],
        );

        $this->expectException(MinLengthError::class);

        $this->validator->validate(['meta_info' => 'short'], $schema);
    }

    #[Test]
    public function skip_validation_for_non_object(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^key_/' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate('string value', $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function skip_when_pattern_properties_is_null(): void
    {
        $schema = new Schema(type: 'object');

        $succeeded = false;

        try {
            $this->validator->validate(['key' => 'value'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function skip_when_pattern_properties_is_empty(): void
    {
        $schema = new Schema(type: 'object', patternProperties: []);

        $succeeded = false;

        try {
            $this->validator->validate(['key' => 'value'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function skip_non_matching_properties(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^meta_/' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['other_key' => 'value', 'meta_info' => 'data'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function skip_empty_pattern(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['key' => 'value'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function skip_numeric_keys(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/^\d+$/' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate([0 => 'value'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function validate_pattern_properties_without_delimiters(): void
    {
        $patternSchema = new Schema(type: 'string', minLength: 3);
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '^meta_' => $patternSchema,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['meta_info' => 'data'], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function apply_multiple_patterns_without_delimiters(): void
    {
        $patternSchema1 = new Schema(type: 'string', minLength: 3);
        $patternSchema2 = new Schema(type: 'integer');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '^str_' => $patternSchema1,
                '^num_' => $patternSchema2,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['str_val' => 'hello', 'num_val' => 42], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function throw_error_for_invalid_regex_pattern(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '[invalid' => $patternSchema,
            ],
        );

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "#[invalid#u":');

        $this->validator->validate(['invalid' => 'a'], $schema);
    }

    #[Test]
    public function throw_error_for_invalid_regex_pattern_with_delimiters(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/[invalid/' => $patternSchema,
            ],
        );

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "/[invalid/u":');

        $this->validator->validate(['invalid' => 'a'], $schema);
    }

    #[Test]
    public function mixed_patterns_with_and_without_delimiters(): void
    {
        $patternSchema1 = new Schema(type: 'string', minLength: 3);
        $patternSchema2 = new Schema(type: 'integer');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '^str_' => $patternSchema1,
                '/^num_/' => $patternSchema2,
            ],
        );

        $succeeded = false;

        try {
            $this->validator->validate(['str_val' => 'hello', 'num_val' => 42], $schema);
            $succeeded = true;
        } catch (RuntimeException $e) {
            self::fail(sprintf('Expected validation to pass, got: %s', $e->getMessage()));
        }

        self::assertSame(true, $succeeded);
    }

    #[Test]
    public function pattern_properties_pattern_over_1024_raw_bytes_throws_invalid_pattern_exception(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/' . str_repeat('a', 1023) . '/' => $patternSchema,
            ],
        );

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Pattern exceeds maximum length of 1024 bytes');

        $this->validator->validate(['name' => 'John'], $schema);
    }

    #[Test]
    public function pattern_properties_pattern_at_1024_raw_bytes_is_accepted(): void
    {
        $patternSchema = new Schema(type: 'string');
        $schema = new Schema(
            type: 'object',
            patternProperties: [
                '/' . str_repeat('a', 1022) . '/' => $patternSchema,
            ],
        );

        $this->validator->validate([str_repeat('a', 1022) => 'value'], $schema);

        $this->expectNotToPerformAssertions();
    }
}
