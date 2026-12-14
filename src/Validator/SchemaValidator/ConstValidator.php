<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\ConstError;
use Duyler\OpenApi\Validator\Schema\JsonEquals;
use Override;

final readonly class ConstValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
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
        return $schema->hasConst || null !== $schema->const;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (false === $schema->hasConst && null === $schema->const) {
            return;
        }

        if (false === JsonEquals::equals($schema->const, $data)) {
            $dataPath = $this->getDataPath($context);
            throw new ConstError(
                expected: $schema->const,
                actual: $data,
                dataPath: $dataPath,
                schemaPath: '/const',
                maskExpectedValue: $this->dependencies->maskExternalEnumValues && $schema->isExternal,
            );
        }
    }
}
