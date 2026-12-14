<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\RequiredError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\ValidatorMode;
use Override;

use function array_key_exists;
use function array_map;
use function implode;

final readonly class RequiredValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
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
        return null !== $schema->required && [] !== $schema->required;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->required || [] === $schema->required) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        $dataPath = $this->getDataPath($context);
        $errors = [];

        foreach ($schema->required as $field) {
            if (false === array_key_exists($field, $values)) {
                if ($this->isReadOnlyRelaxedInRequest($schema, $field, $context)) {
                    continue;
                }

                $errors[] = new RequiredError(
                    property: $field,
                    dataPath: $dataPath,
                    schemaPath: '/required',
                );
            }
        }

        if ([] !== $errors) {
            throw new ValidationException(
                'Missing required properties: ' . implode(', ', array_map(fn($e) => $e->getMessage(), $errors)),
                errors: $errors,
            );
        }
    }

    private function isReadOnlyRelaxedInRequest(Schema $schema, string $field, ?ValidationContext $context): bool
    {
        return null !== $context
            && ValidatorMode::Request === $context->mode
            && $context->dialectProfile->readOnlyRequiredRelaxation
            && true === ($schema->properties[$field] ?? null)?->readOnly;
    }
}
