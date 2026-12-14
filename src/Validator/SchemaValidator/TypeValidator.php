<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\EmptyArrayStrategy;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\TypeMismatchError;
use Duyler\OpenApi\Validator\Schema\JsonContainer;
use Duyler\OpenApi\Validator\Schema\SchemaValueNormalizer;
use Duyler\OpenApi\Validator\TypeFormatter;
use Override;

use function array_any;
use function array_filter;
use function array_is_list;
use function fmod;
use function implode;
use function is_array;
use function is_bool;
use function is_float;
use function is_infinite;
use function is_int;
use function is_nan;
use function is_string;

final readonly class TypeValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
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
        return null !== $schema->type;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->type) {
            return;
        }

        $dataPath = $this->getDataPath($context);

        $nullableAsType = $context?->nullableAsType ?? true;

        if (null === $data && SchemaValueNormalizer::isNullableSchema($schema, $nullableAsType, $context?->dialectProfile)) {
            return;
        }

        $emptyArrayStrategy = $context?->emptyArrayStrategy ?? EmptyArrayStrategy::AllowBoth;

        if (is_array($schema->type)) {
            $types = $schema->type;

            if (false === $nullableAsType) {
                $types = array_filter(
                    $schema->type,
                    static fn(?string $t): bool => 'null' !== $t,
                );
            }

            if (false === $this->isValidUnionType($data, $types, $emptyArrayStrategy)) {
                throw new TypeMismatchError(
                    expected: implode('|', $types),
                    actual: TypeFormatter::format($data),
                    dataPath: $dataPath,
                    schemaPath: '/type',
                );
            }

            return;
        }

        if (false === $this->isValidType($data, $schema->type, $emptyArrayStrategy)) {
            throw new TypeMismatchError(
                expected: $schema->type,
                actual: TypeFormatter::format($data),
                dataPath: $dataPath,
                schemaPath: '/type',
            );
        }
    }

    private function isValidType(mixed $data, string $type, EmptyArrayStrategy $strategy): bool
    {
        return match ($type) {
            'string' => is_string($data),
            'number' => is_float($data) || is_int($data),
            'integer' => is_int($data)
                || (is_float($data)
                    && 0.0 === fmod($data, 1.0)
                    && !is_infinite($data)
                    && !is_nan($data)),
            'boolean' => is_bool($data),
            'null' => null === $data,
            'array' => $this->isArray($data, $strategy),
            'object' => $this->isObject($data, $strategy),
            default => false,
        };
    }

    /**
     * @param array<int, string|null> $types
     */
    private function isValidUnionType(mixed $data, array $types, EmptyArrayStrategy $strategy): bool
    {
        return array_any($types, fn($type) => null !== $type && $this->isValidType($data, $type, $strategy));
    }

    private function isArray(mixed $data, EmptyArrayStrategy $strategy): bool
    {
        if ($data instanceof JsonContainer) {
            return $data->isArray();
        }

        if (false === is_array($data)) {
            return false;
        }

        if ([] === $data) {
            return match ($strategy) {
                EmptyArrayStrategy::PreferArray => true,
                EmptyArrayStrategy::PreferObject => false,
                EmptyArrayStrategy::Reject => false,
                EmptyArrayStrategy::AllowBoth => true,
            };
        }

        return array_is_list($data);
    }

    private function isObject(mixed $data, EmptyArrayStrategy $strategy): bool
    {
        if ($data instanceof JsonContainer) {
            return $data->isObject();
        }

        if (false === is_array($data)) {
            return false;
        }

        if ([] === $data) {
            return match ($strategy) {
                EmptyArrayStrategy::PreferArray => false,
                EmptyArrayStrategy::PreferObject => true,
                EmptyArrayStrategy::Reject => false,
                EmptyArrayStrategy::AllowBoth => true,
            };
        }

        return false === array_is_list($data);
    }
}
