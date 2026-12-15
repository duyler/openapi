<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\InvalidDataTypeException;
use Duyler\OpenApi\Validator\Exception\InvalidMultipleOfSchemaException;
use Duyler\OpenApi\Validator\Exception\MaximumError;
use Duyler\OpenApi\Validator\Exception\MinimumError;
use Duyler\OpenApi\Validator\Exception\MultipleOfKeywordError;
use Override;

use function assert;
use function bccomp;
use function bcdiv;
use function bcfloor;
use function explode;
use function is_float;
use function is_infinite;
use function is_int;
use function is_nan;
use function is_numeric;
use function ltrim;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_repeat;
use function str_starts_with;
use function strlen;
use function substr;

final readonly class NumericRangeValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    private const int BCMATH_SCALE = 20;

    /**
     * @return list<string>
     */
    #[Override]
    public function vocabularyUris(): array
    {
        return [VocabularyAware::VOCAB_VALIDATION];
    }

    #[Override]
    public function isApplicable(Schema $schema): bool
    {
        return null !== $schema->minimum
            || null !== $schema->maximum
            || null !== $schema->exclusiveMinimum
            || null !== $schema->exclusiveMaximum
            || null !== $schema->multipleOf;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (false === is_int($data) && false === is_float($data)) {
            return;
        }

        if (is_nan($data) || is_infinite($data)) {
            throw new InvalidDataTypeException(sprintf(
                'Numeric value must be finite JSON number, %s given',
                is_nan($data) ? 'NaN' : 'Infinity',
            ));
        }

        $dataPath = $this->getDataPath($context);

        if (null !== $schema->minimum && $data < $schema->minimum) {
            throw new MinimumError(
                minimum: $schema->minimum,
                actual: $data,
                dataPath: $dataPath,
                schemaPath: '/minimum',
            );
        }

        if (null !== $schema->exclusiveMinimum && $data <= $schema->exclusiveMinimum) {
            throw new MinimumError(
                minimum: $schema->exclusiveMinimum,
                actual: $data,
                dataPath: $dataPath,
                schemaPath: '/exclusiveMinimum',
            );
        }

        if (null !== $schema->maximum && $data > $schema->maximum) {
            throw new MaximumError(
                maximum: $schema->maximum,
                actual: $data,
                dataPath: $dataPath,
                schemaPath: '/maximum',
            );
        }

        if (null !== $schema->exclusiveMaximum && $data >= $schema->exclusiveMaximum) {
            throw new MaximumError(
                maximum: $schema->exclusiveMaximum,
                actual: $data,
                dataPath: $dataPath,
                schemaPath: '/exclusiveMaximum',
            );
        }

        if (null !== $schema->multipleOf) {
            if (0.0 === $schema->multipleOf) {
                throw InvalidMultipleOfSchemaException::forNonPositiveValue($schema->multipleOf);
            }

            if (false === $this->isMultipleOf($data, $schema->multipleOf)) {
                throw new MultipleOfKeywordError(
                    multipleOf: $schema->multipleOf,
                    value: $data,
                    dataPath: $dataPath,
                    schemaPath: '/multipleOf',
                );
            }
        }
    }

    private function isMultipleOf(int|float $data, float $multipleOf): bool
    {
        if (is_int($data) && (float) (int) $multipleOf === $multipleOf) {
            return 0 === ($data % (int) $multipleOf);
        }

        return $this->isDecimalMultipleOf($data, $multipleOf);
    }

    private function isDecimalMultipleOf(int|float $data, float $multipleOf): bool
    {
        $quotient = bcdiv($this->decimalString($data), $this->decimalString($multipleOf), self::BCMATH_SCALE);
        $floored = bcfloor($quotient);
        assert(is_numeric($floored));

        return 0 === bccomp($quotient, $floored, self::BCMATH_SCALE);
    }

    /**
     * @return numeric-string
     */
    private function decimalString(int|float $value): string
    {
        $string = (string) $value;

        if (false === str_contains($string, 'E') && false === str_contains($string, 'e')) {
            assert(is_numeric($string));

            return $string;
        }

        $expanded = $this->expandScientificNotation($string);

        assert(is_numeric($expanded));

        return $expanded;
    }

    private function expandScientificNotation(string $string): string
    {
        [$mantissa, $exponent] = str_contains($string, 'E')
            ? explode('E', $string)
            : explode('e', $string);

        $isNegative = str_starts_with($mantissa, '-');
        $unsignedMantissa = ltrim($mantissa, '-+');
        $parts = explode('.', $unsignedMantissa);

        $integerPart = $parts[0];
        $fractionPart = $parts[1] ?? '';

        $digits = $integerPart . $fractionPart;
        $pointPosition = strlen($integerPart) + (int) $exponent;

        if ($pointPosition <= 0) {
            $result = '0.' . str_repeat('0', -$pointPosition) . $digits;
        } elseif (strlen($digits) <= $pointPosition) {
            $result = $digits . str_repeat('0', $pointPosition - strlen($digits));
        } else {
            $result = substr($digits, 0, $pointPosition) . '.' . substr($digits, $pointPosition);
        }

        if (str_contains($result, '.')) {
            $result = rtrim(rtrim($result, '0'), '.');
        }

        if ('' === $result || str_starts_with($result, '.')) {
            $result = '0' . $result;
        }

        return ($isNegative ? '-' : '') . $result;
    }
}
