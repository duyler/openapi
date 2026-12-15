<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\Internal\ValidationContextInit;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\AbstractValidationError;
use Duyler\OpenApi\Validator\Exception\InvalidDataTypeException;
use Duyler\OpenApi\Validator\Exception\InvalidFormatException;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Override;

use function array_key_exists;
use function sprintf;

final readonly class PropertiesValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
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
        return null !== $schema->properties && [] !== $schema->properties;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->properties || [] === $schema->properties) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        $validator = $this->createSchemaValidator();
        $nullableAsType = $context?->nullableAsType ?? true;
        $context ??= ValidationContext::fromInit(new ValidationContextInit(pool: $this->pool(), nullableAsType: $nullableAsType));

        foreach ($schema->properties as $name => $propertySchema) {
            if (false === array_key_exists($name, $values)) {
                continue;
            }

            $this->validateProperty($values[$name], $name, $propertySchema, $validator, $context);
        }
    }

    private function validateProperty(mixed $value, string $name, Schema $propertySchema, SchemaValidatorInterface $validator, ValidationContext $context): void
    {
        try {
            $allowNull = SchemaValueNormalizer::allowsNull($propertySchema, $context->nullableAsType, $context->dialectProfile);
            $normalized = SchemaValueNormalizer::normalize($value, $allowNull);

            $context->enterBreadcrumb($name);

            try {
                $validator->validate($normalized, $propertySchema, $context);
            } finally {
                $context->leaveBreadcrumb();
            }

            $context->markPropertyEvaluated($name);
        } catch (InvalidDataTypeException $e) {
            throw new ValidationException(
                sprintf('Property "%s" has invalid data type: %s', $name, $e->getMessage()),
                previous: $e,
                errors: [$e],
            );
        } catch (ValidationException $e) {
            throw new ValidationException(
                sprintf('Property "%s" validation failed', $name),
                previous: $e,
                errors: $e->getErrors(),
            );
        } catch (InvalidFormatException $e) {
            throw $e;
        } catch (AbstractValidationError $e) {
            throw new ValidationException(
                sprintf('Property "%s" validation failed', $name),
                previous: $e,
                errors: [$e],
            );
        }
    }
}
