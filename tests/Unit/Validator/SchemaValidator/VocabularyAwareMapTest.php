<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\SchemaValidator;

use Duyler\OpenApi\Validator\SchemaValidator\AdditionalPropertiesValidator;
use Duyler\OpenApi\Validator\SchemaValidator\AllOfValidator;
use Duyler\OpenApi\Validator\SchemaValidator\AnyOfValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ArrayLengthValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ConstValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ContainsValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ContentEncodingValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ContentMediaTypeValidator;
use Duyler\OpenApi\Validator\SchemaValidator\DependentRequiredValidator;
use Duyler\OpenApi\Validator\SchemaValidator\DependentSchemasValidator;
use Duyler\OpenApi\Validator\SchemaValidator\DeprecatedValidator;
use Duyler\OpenApi\Validator\SchemaValidator\EnumValidator;
use Duyler\OpenApi\Validator\SchemaValidator\FormatValidator;
use Duyler\OpenApi\Validator\SchemaValidator\IfThenElseValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ItemsValidator;
use Duyler\OpenApi\Validator\SchemaValidator\NotValidator;
use Duyler\OpenApi\Validator\SchemaValidator\NumericRangeValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ObjectLengthValidator;
use Duyler\OpenApi\Validator\SchemaValidator\OneOfValidator;
use Duyler\OpenApi\Validator\SchemaValidator\PatternPropertiesValidator;
use Duyler\OpenApi\Validator\SchemaValidator\PatternValidator;
use Duyler\OpenApi\Validator\SchemaValidator\PrefixItemsValidator;
use Duyler\OpenApi\Validator\SchemaValidator\PropertiesValidator;
use Duyler\OpenApi\Validator\SchemaValidator\PropertyNamesValidator;
use Duyler\OpenApi\Validator\SchemaValidator\ReadOnlyWriteOnlyValidator;
use Duyler\OpenApi\Validator\SchemaValidator\RequiredValidator;
use Duyler\OpenApi\Validator\SchemaValidator\StringLengthValidator;
use Duyler\OpenApi\Validator\SchemaValidator\TypeValidator;
use Duyler\OpenApi\Validator\SchemaValidator\UnevaluatedItemsValidator;
use Duyler\OpenApi\Validator\SchemaValidator\UnevaluatedPropertiesValidator;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class VocabularyAwareMapTest extends TestCase
{
    #[Test]
    #[DataProvider('provideWordValidatorVocabularyUris')]
    public function word_validator_declares_exactly_its_mapped_vocabulary_uris(string $validatorClass, array $expectedUris): void
    {
        $validator = (new ReflectionClass($validatorClass))->newInstanceWithoutConstructor();

        self::assertSame($expectedUris, $validator->vocabularyUris());
    }

    public static function provideWordValidatorVocabularyUris(): array
    {
        return [
            'TypeValidator: validation' => [TypeValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'EnumValidator: validation' => [EnumValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'ConstValidator: validation' => [ConstValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'NumericRangeValidator: validation' => [NumericRangeValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'StringLengthValidator: validation' => [StringLengthValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'ArrayLengthValidator: validation' => [ArrayLengthValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'ObjectLengthValidator: validation' => [ObjectLengthValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'RequiredValidator: validation' => [RequiredValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'PatternValidator: validation' => [PatternValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'DependentRequiredValidator: validation' => [DependentRequiredValidator::class, [VocabularyAware::VOCAB_VALIDATION]],
            'AllOfValidator: applicator' => [AllOfValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'AnyOfValidator: applicator' => [AnyOfValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'OneOfValidator: applicator' => [OneOfValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'NotValidator: applicator' => [NotValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'IfThenElseValidator: applicator' => [IfThenElseValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'DependentSchemasValidator: applicator' => [DependentSchemasValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'ContainsValidator: applicator' => [ContainsValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'PropertiesValidator: applicator' => [PropertiesValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'PatternPropertiesValidator: applicator' => [PatternPropertiesValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'AdditionalPropertiesValidator: applicator' => [AdditionalPropertiesValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'PropertyNamesValidator: applicator' => [PropertyNamesValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'ItemsValidator: applicator' => [ItemsValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'PrefixItemsValidator: applicator' => [PrefixItemsValidator::class, [VocabularyAware::VOCAB_APPLICATOR]],
            'UnevaluatedItemsValidator: unevaluated' => [UnevaluatedItemsValidator::class, [VocabularyAware::VOCAB_UNEVALUATED]],
            'UnevaluatedPropertiesValidator: unevaluated' => [UnevaluatedPropertiesValidator::class, [VocabularyAware::VOCAB_UNEVALUATED]],
            'ReadOnlyWriteOnlyValidator: meta-data' => [ReadOnlyWriteOnlyValidator::class, [VocabularyAware::VOCAB_META_DATA]],
            'DeprecatedValidator: meta-data' => [DeprecatedValidator::class, [VocabularyAware::VOCAB_META_DATA]],
            'ContentEncodingValidator: content' => [ContentEncodingValidator::class, [VocabularyAware::VOCAB_CONTENT]],
            'ContentMediaTypeValidator: content' => [ContentMediaTypeValidator::class, [VocabularyAware::VOCAB_CONTENT]],
            'FormatValidator: format annotation or assertion' => [FormatValidator::class, [VocabularyAware::VOCAB_FORMAT_ANNOTATION, VocabularyAware::VOCAB_FORMAT_ASSERTION]],
        ];
    }
}
