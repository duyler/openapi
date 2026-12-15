<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Event\ValidationWarningEvent;
use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Override;

use function array_key_exists;
use function sprintf;

final readonly class DeprecatedValidator extends AbstractSchemaValidator implements VocabularyAware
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
        if (false === $this->reportDeprecated()) {
            return;
        }

        if (null === $schema->properties || [] === $schema->properties) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        $dataPath = $this->getDataPath($context);

        foreach ($schema->properties as $name => $propertySchema) {
            if (false === $propertySchema->deprecated) {
                continue;
            }

            if (false === array_key_exists($name, $values)) {
                continue;
            }

            $this->emitDeprecationWarning($name, $dataPath, $schema->ref);
        }
    }

    private function emitDeprecationWarning(string $name, string $dataPath, ?string $schemaRef): void
    {
        $propertyPath = '/' === $dataPath ? '/' . $name : $dataPath . '/' . $name;

        $this->eventDispatcher()?->dispatch(
            new ValidationWarningEvent(
                propertyPath: $propertyPath,
                propertyName: $name,
                message: sprintf('Property "%s" is deprecated', $name),
                schemaRef: $schemaRef,
            ),
        );

        $this->logger()->warning(
            sprintf('Deprecated property "%s" is used at path "%s"', $name, $propertyPath),
        );
    }
}
