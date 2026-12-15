<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\EmptyArrayStrategy;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\MaxPropertiesError;
use Duyler\OpenApi\Validator\Exception\MinPropertiesError;
use Duyler\OpenApi\Validator\Schema\JsonContainer;
use Duyler\OpenApi\Validator\SchemaValidator\Trait\LengthValidationTrait;
use Override;

use function array_is_list;
use function count;
use function is_array;

final readonly class ObjectLengthValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    use LengthValidationTrait;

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
        return null !== $schema->minProperties || null !== $schema->maxProperties;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if ($data instanceof JsonContainer) {
            if (false === $data->isObject()) {
                return;
            }

            $values = $data->values;
        } else {
            if (false === is_array($data)) {
                return;
            }

            if ([] === $data) {
                $strategy = $context?->emptyArrayStrategy ?? EmptyArrayStrategy::AllowBoth;

                if (EmptyArrayStrategy::PreferArray === $strategy) {
                    return;
                }

                $values = $data;
            } elseif (array_is_list($data)) {
                return;
            } else {
                $values = $data;
            }
        }

        $dataPath = $this->getDataPath($context);
        $count = count($values);

        $this->validateLength(
            actual: $count,
            min: $schema->minProperties,
            max: $schema->maxProperties,
            minErrorFactory: static fn(int $min, int $actual) => new MinPropertiesError($min, $actual, $dataPath, '/minProperties'),
            maxErrorFactory: static fn(int $max, int $actual) => new MaxPropertiesError($max, $actual, $dataPath, '/maxProperties'),
        );
    }
}
