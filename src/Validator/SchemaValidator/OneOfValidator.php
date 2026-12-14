<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\OneOfError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Override;

final readonly class OneOfValidator extends AbstractCompositionalValidator implements KeywordApplicable, VocabularyAware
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
        return null !== $schema->oneOf && [] !== $schema->oneOf;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->oneOf) {
            return;
        }

        if ($this->acceptsNullAsNullable($data, $schema, $context)) {
            return;
        }

        $result = $this->validateSchemas($schema->oneOf, $data, $context, 'oneOf');

        if (0 === $result->validCount) {
            throw new ValidationException(
                'Exactly one of the schemas must match, but none did',
                errors: $result->errors,
            );
        }

        if ($result->validCount > 1) {
            $dataPath = $this->getDataPath($context);
            throw new OneOfError(
                dataPath: $dataPath,
                schemaPath: '/oneOf',
            );
        }
    }
}
