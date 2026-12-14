<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\ReadOnlyPropertyError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Exception\WriteOnlyPropertyError;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Duyler\OpenApi\Validator\ValidatorMode;
use Override;

use function array_key_exists;
use function sprintf;

final readonly class ReadOnlyWriteOnlyValidator extends AbstractSchemaValidator implements VocabularyAware
{
    /**
     * @return list<string>
     */
    #[Override]
    public function vocabularyUris(): array
    {
        return [VocabularyAware::VOCAB_META_DATA];
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $context || null === $context->mode) {
            return;
        }

        if (null === $schema->properties || [] === $schema->properties) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        foreach ($schema->properties as $name => $propertySchema) {
            if (false === array_key_exists($name, $values)) {
                continue;
            }

            if (ValidatorMode::Request === $context->mode && $propertySchema->readOnly) {
                throw $this->buildError('readOnly', $name, $context);
            }

            if (ValidatorMode::Response === $context->mode && $propertySchema->writeOnly) {
                throw $this->buildError('writeOnly', $name, $context);
            }
        }
    }

    private function buildError(string $mode, string $name, ValidationContext $context): ValidationException
    {
        $dataPath = $this->getDataPath($context);

        if ('readOnly' === $mode) {
            return new ValidationException(
                sprintf('Property "%s" is read-only and must not be sent in a request', $name),
                errors: [
                    new ReadOnlyPropertyError(
                        dataPath: $dataPath,
                        schemaPath: '/properties/' . $name . '/readOnly',
                        propertyName: $name,
                    ),
                ],
            );
        }

        return new ValidationException(
            sprintf('Property "%s" is write-only and must not be received in a response', $name),
            errors: [
                new WriteOnlyPropertyError(
                    dataPath: $dataPath,
                    schemaPath: '/properties/' . $name . '/writeOnly',
                    propertyName: $name,
                ),
            ],
        );
    }
}
