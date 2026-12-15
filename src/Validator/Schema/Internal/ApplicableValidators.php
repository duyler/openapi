<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\SchemaValidator\KeywordApplicable;
use Duyler\OpenApi\Validator\SchemaValidator\SchemaValidatorInterface;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;

use function array_any;
use function array_filter;
use function array_values;

/** @internal */
final readonly class ApplicableValidators
{
    /**
     * @param list<SchemaValidatorInterface> $validators
     * @return list<SchemaValidatorInterface>
     */
    public static function filter(array $validators, Schema $schema, ?SchemaDialect $dialect = null): array
    {
        /** @var list<SchemaValidatorInterface> $applicable */
        $applicable = array_values(array_filter(
            $validators,
            static function (SchemaValidatorInterface $validator) use ($schema, $dialect): bool {
                return (false === ($validator instanceof KeywordApplicable) || $validator->isApplicable($schema))
                    && self::hasActiveVocabulary($validator, $dialect);
            },
        ));

        return $applicable;
    }

    private static function hasActiveVocabulary(SchemaValidatorInterface $validator, ?SchemaDialect $dialect): bool
    {
        if (null === $dialect || $dialect->isFull() || false === ($validator instanceof VocabularyAware)) {
            return true;
        }

        return array_any(
            $validator->vocabularyUris(),
            static fn(string $uri): bool => $dialect->isVocabularyActive($uri),
        );
    }
}
