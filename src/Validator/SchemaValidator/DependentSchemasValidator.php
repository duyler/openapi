<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\AbstractValidationError;
use Duyler\OpenApi\Validator\Exception\InvalidDataTypeException;
use Duyler\OpenApi\Validator\Exception\InvalidFormatException;
use Duyler\OpenApi\Validator\Exception\NestedValidationError;
use Duyler\OpenApi\Validator\Exception\TypeMismatchError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Duyler\OpenApi\Validator\TypeFormatter;
use Override;

use function array_key_exists;
use function sprintf;

final readonly class DependentSchemasValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    /**
     * @return list<string>
     */
    #[Override]
    public function vocabularyUris(): array
    {
        return [VocabularyAware::VOCAB_APPLICATOR];
    }

    #[Override]
    public function isApplicable(Schema $schema): bool
    {
        return null !== $schema->dependentSchemas && [] !== $schema->dependentSchemas;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->dependentSchemas || [] === $schema->dependentSchemas) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        foreach ($schema->dependentSchemas as $propertyName => $dependentSchema) {
            if (false === array_key_exists($propertyName, $values)) {
                continue;
            }

            $this->validateDependent($values, $propertyName, $dependentSchema, $context);
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function validateDependent(array $data, string $propertyName, Schema $dependentSchema, ?ValidationContext $context): void
    {
        $nullableAsType = $context?->nullableAsType ?? true;
        $validator = $this->createSchemaValidator();

        try {
            $allowNull = SchemaValueNormalizer::allowsNull($dependentSchema, $nullableAsType, $context?->dialectProfile);
            $normalizedData = SchemaValueNormalizer::normalize($data, $allowNull);
            $validator->validate($normalizedData, $dependentSchema, $context);
        } catch (InvalidDataTypeException $e) {
            $dataPath = $this->getDataPath($context);

            throw new ValidationException(
                sprintf('Dependent schema for property "%s" has invalid data type: %s', $propertyName, $e->getMessage()),
                previous: $e,
                errors: [
                    new TypeMismatchError(
                        expected: $this->formatSchemaType($dependentSchema->type, 'object'),
                        actual: TypeFormatter::format($data),
                        dataPath: $dataPath,
                        schemaPath: '/dependentSchemas/' . $propertyName,
                    ),
                ],
            );
        } catch (InvalidFormatException $e) {
            throw $e;
        } catch (AbstractValidationError $e) {
            throw new ValidationException(
                sprintf('Dependent schema for property "%s" validation failed: %s', $propertyName, $e->getMessage()),
                previous: $e,
                errors: [$e],
            );
        } catch (ValidationException $e) {
            $dataPath = $this->getDataPath($context);
            $errors = $e->getErrors();

            if ([] === $errors) {
                $errors = [
                    new NestedValidationError(
                        dataPath: $dataPath,
                        schemaPath: '/dependentSchemas/' . $propertyName,
                        message: $e->getMessage(),
                    ),
                ];
            }

            throw new ValidationException(
                sprintf('Dependent schema for property "%s" validation failed', $propertyName),
                previous: $e,
                errors: $errors,
            );
        }
    }
}
