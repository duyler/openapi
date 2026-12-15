<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\AbstractValidationError;
use Duyler\OpenApi\Validator\Exception\InvalidDataTypeException;
use Duyler\OpenApi\Validator\Exception\NotValidationError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Override;

use function is_bool;

final readonly class NotValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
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
        return null !== $schema->not;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->not) {
            return;
        }

        if (false === $schema->not) {
            return;
        }

        if ($schema->not instanceof Schema && $this->matchesNotSchema($data, $schema->not, $context)) {
            throw $this->buildNotValidationError($context);
        }

        if (is_bool($schema->not)) {
            throw $this->buildNotValidationError($context);
        }
    }

    private function matchesNotSchema(mixed $data, Schema $notSchema, ?ValidationContext $context): bool
    {
        $validator = $this->createSchemaValidator();
        $childContext = $context?->forkForBranch();

        try {
            $normalizedData = SchemaValueNormalizer::normalize($data, true);
            $validator->validate($normalizedData, $notSchema, $childContext);
        } catch (InvalidDataTypeException|ValidationException|AbstractValidationError) {
            return false;
        }

        return true;
    }

    private function buildNotValidationError(?ValidationContext $context): ValidationException
    {
        return new ValidationException(
            'Data must NOT match the "not" schema',
            errors: [
                new NotValidationError(
                    dataPath: $this->getDataPath($context),
                    schemaPath: '/not',
                ),
            ],
        );
    }
}
