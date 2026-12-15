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
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Duyler\OpenApi\Validator\SchemaValidator\Internal\ItemValidationExceptionTrait;
use Duyler\OpenApi\Validator\SchemaValidator\Internal\ItemValidationState;
use Override;

use function count;
use function min;

final readonly class PrefixItemsValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    use ItemValidationExceptionTrait;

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
        return null !== $schema->prefixItems
            && [] !== $schema->prefixItems
            && false === SchemaDialect::isPrefixItemsUnknownIn($schema->jsonSchemaDialect);
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->prefixItems || [] === $schema->prefixItems) {
            return;
        }

        $values = JsonShape::arrayValues($data);

        if (null === $values) {
            return;
        }

        $state = new ItemValidationState(
            itemsSchema: $schema,
            validator: $this->createSchemaValidator(),
            allowNull: false,
            nullableAsType: $context?->nullableAsType ?? true,
            context: $context,
        );

        $count = min(count($values), count($schema->prefixItems));

        for ($i = 0; $i < $count; ++$i) {
            $this->validatePrefixItemAt($values[$i], $i, $state);
        }
    }

    private function validatePrefixItemAt(mixed $item, int $index, ItemValidationState $state): void
    {
        $subSchema = $state->itemsSchema->prefixItems[$index] ?? null;

        if (null === $subSchema) {
            return;
        }

        try {
            $allowNull = SchemaValueNormalizer::allowsNull($subSchema, $state->nullableAsType, $state->context?->dialectProfile);
            $value = SchemaValueNormalizer::normalize($item, $allowNull);

            $state->context ??= ValidationContext::fromInit(new ValidationContextInit(pool: $this->pool(), nullableAsType: $state->nullableAsType));

            $state->context->enterBreadcrumbIndex($index);

            try {
                $state->validator->validate($value, $subSchema, $state->context);
            } finally {
                $state->context->leaveBreadcrumb();
            }

            $state->context->markItemEvaluated($index);
        } catch (InvalidDataTypeException|InvalidFormatException|AbstractValidationError|ValidationException $e) {
            $this->wrapItemValidationException(
                $e,
                $index,
                $item,
                $subSchema,
                '/prefixItems/' . $index,
                $state->context,
            );
        }
    }
}
