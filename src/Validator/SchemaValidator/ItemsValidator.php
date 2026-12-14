<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\Internal\ValidationContextInit;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\InvalidDataTypeException;
use Duyler\OpenApi\Validator\Exception\InvalidFormatException;
use Duyler\OpenApi\Validator\Exception\AbstractValidationError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Duyler\OpenApi\Validator\SchemaValidator\Internal\BooleanItemsValidator;
use Duyler\OpenApi\Validator\SchemaValidator\Internal\ItemValidationExceptionTrait;
use Duyler\OpenApi\Validator\SchemaValidator\Internal\ItemValidationState;
use Override;

use function count;
use function is_bool;

final readonly class ItemsValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    use ItemValidationExceptionTrait;

    private const string ITEM_SCHEMA_PATH = '/items';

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
        return null !== $schema->items;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->items) {
            return;
        }

        $values = JsonShape::arrayValues($data);

        if (null === $values) {
            return;
        }

        if (is_bool($schema->items)) {
            BooleanItemsValidator::validate($values, $schema, $context);

            return;
        }

        /** @var Schema $itemsSchema */
        $itemsSchema = $schema->items;
        $this->validateSchemaItems($values, $itemsSchema, $schema->prefixItems, $context);
    }

    /**
     * @param array<int, mixed> $data
     * @param list<Schema>|null $prefixItems
     */
    private function validateSchemaItems(array $data, Schema $itemsSchema, ?array $prefixItems, ?ValidationContext $context): void
    {
        $prefixCount = null !== $prefixItems ? count($prefixItems) : 0;
        $nullableAsType = $context?->nullableAsType ?? true;
        $allowNull = SchemaValueNormalizer::allowsNull($itemsSchema, $nullableAsType, $context?->dialectProfile);

        $state = new ItemValidationState(
            itemsSchema: $itemsSchema,
            validator: $this->createSchemaValidator(),
            allowNull: $allowNull,
            nullableAsType: $nullableAsType,
            context: $context,
        );

        foreach ($data as $index => $item) {
            if ($index < $prefixCount) {
                continue;
            }

            /** @var int $index */
            $this->validateOneItem($item, $index, $state);
        }
    }

    private function validateOneItem(mixed $item, int $index, ItemValidationState $state): void
    {
        try {
            $normalizedItem = SchemaValueNormalizer::normalize($item, $state->allowNull);

            $state->context ??= ValidationContext::fromInit(new ValidationContextInit(pool: $this->pool(), nullableAsType: $state->nullableAsType));

            $state->context->enterBreadcrumbIndex($index);

            try {
                $state->validator->validate($normalizedItem, $state->itemsSchema, $state->context);
            } finally {
                $state->context->leaveBreadcrumb();
            }

            $state->context->markItemEvaluated($index);
        } catch (InvalidDataTypeException|InvalidFormatException|AbstractValidationError|ValidationException $e) {
            $this->wrapItemValidationException(
                $e,
                $index,
                $item,
                $state->itemsSchema,
                self::ITEM_SCHEMA_PATH,
                $state->context,
            );
        }
    }
}
