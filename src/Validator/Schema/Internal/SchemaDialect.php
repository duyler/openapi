<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Parser\Internal\VocabularyGuard;

use function array_fill_keys;
use function array_key_exists;
use function in_array;

/** @internal */
final readonly class SchemaDialect
{
    public const string CANONICAL_2020_12 = 'https://json-schema.org/draft/2020-12/schema';
    public const string OAS_31_DIALECT_BASE = 'https://spec.openapis.org/oas/v3.1';

    /** @var list<string> */
    public const array HISTORIC_PREFIX_ITEMS_UNKNOWN = ['https://json-schema.org/draft/2019-09/schema'];

    /**
     * @param array<string, bool> $activeVocabulary
     * @param list<string> $unknownWords
     */
    private function __construct(
        private readonly array $activeVocabulary,
        private readonly array $unknownWords,
    ) {}

    public static function full(): self
    {
        return new self(array_fill_keys(VocabularyGuard::SUPPORTED_VOCABULARY_URIS, true), []);
    }

    /** @param array<string, bool> $vocabulary */
    public static function fromVocabulary(array $vocabulary): self
    {
        return new self($vocabulary, []);
    }

    public static function historicDraft2019(): self
    {
        return new self(
            [
                'https://json-schema.org/draft/2020-12/vocab/core' => true,
                'https://json-schema.org/draft/2020-12/vocab/applicator' => true,
                'https://json-schema.org/draft/2020-12/vocab/unevaluated' => true,
                'https://json-schema.org/draft/2020-12/vocab/validation' => true,
                'https://json-schema.org/draft/2020-12/vocab/meta-data' => true,
                'https://json-schema.org/draft/2020-12/vocab/format-annotation' => true,
                'https://json-schema.org/draft/2020-12/vocab/content' => true,
            ],
            ['prefixItems'],
        );
    }

    public function isVocabularyActive(string $uri): bool
    {
        return array_key_exists($uri, $this->activeVocabulary);
    }

    public function isFull(): bool
    {
        if ([] !== $this->unknownWords) {
            return false;
        }

        foreach (VocabularyGuard::SUPPORTED_VOCABULARY_URIS as $uri) {
            if (!$this->isVocabularyActive($uri)) {
                return false;
            }
        }

        return true;
    }

    public static function isPrefixItemsUnknownIn(?string $jsonSchemaDialect): bool
    {
        return null !== $jsonSchemaDialect && in_array($jsonSchemaDialect, self::HISTORIC_PREFIX_ITEMS_UNKNOWN, true);
    }
}
