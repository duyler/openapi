<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Parser\Internal\VocabularyGuard;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaDialect::class)]
final class SchemaDialectTest extends TestCase
{
    public static function supportedVocabularyUris(): array
    {
        $cases = [];

        foreach (VocabularyGuard::SUPPORTED_VOCABULARY_URIS as $uri) {
            $cases[$uri] = [$uri];
        }

        return $cases;
    }

    public static function historicDraft2019VocabularyUris(): array
    {
        return [
            'core' => ['https://json-schema.org/draft/2020-12/vocab/core'],
            'applicator' => ['https://json-schema.org/draft/2020-12/vocab/applicator'],
            'unevaluated' => ['https://json-schema.org/draft/2020-12/vocab/unevaluated'],
            'validation' => ['https://json-schema.org/draft/2020-12/vocab/validation'],
            'meta-data' => ['https://json-schema.org/draft/2020-12/vocab/meta-data'],
            'format-annotation' => ['https://json-schema.org/draft/2020-12/vocab/format-annotation'],
            'content' => ['https://json-schema.org/draft/2020-12/vocab/content'],
        ];
    }

    #[Test]
    #[DataProvider('supportedVocabularyUris')]
    public function full_activates_every_supported_vocabulary(string $uri): void
    {
        $dialect = SchemaDialect::full();

        self::assertTrue($dialect->isVocabularyActive($uri));
    }

    #[Test]
    public function full_is_reported_as_full(): void
    {
        $dialect = SchemaDialect::full();

        self::assertTrue($dialect->isFull());
    }

    #[Test]
    public function from_vocabulary_activates_uri_declared_with_true(): void
    {
        $dialect = SchemaDialect::fromVocabulary([
            'https://json-schema.org/draft/2020-12/vocab/validation' => true,
        ]);

        self::assertTrue($dialect->isVocabularyActive('https://json-schema.org/draft/2020-12/vocab/validation'));
    }

    #[Test]
    public function from_vocabulary_keeps_recognized_uri_declared_with_false_active(): void
    {
        $dialect = SchemaDialect::fromVocabulary([
            'https://json-schema.org/draft/2020-12/vocab/validation' => false,
        ]);

        self::assertTrue($dialect->isVocabularyActive('https://json-schema.org/draft/2020-12/vocab/validation'));
    }

    #[Test]
    public function from_vocabulary_deactivates_uri_absent_from_the_map(): void
    {
        $dialect = SchemaDialect::fromVocabulary([
            'https://json-schema.org/draft/2020-12/vocab/core' => true,
        ]);

        self::assertFalse($dialect->isVocabularyActive('https://json-schema.org/draft/2020-12/vocab/validation'));
    }

    #[Test]
    #[DataProvider('historicDraft2019VocabularyUris')]
    public function historic_draft_2019_09_activates_vocabulary_existing_in_that_draft(string $uri): void
    {
        $dialect = SchemaDialect::historicDraft2019();

        self::assertTrue($dialect->isVocabularyActive($uri));
    }

    #[Test]
    public function historic_draft_2019_09_deactivates_format_assertion(): void
    {
        $dialect = SchemaDialect::historicDraft2019();

        self::assertFalse($dialect->isVocabularyActive('https://json-schema.org/draft/2020-12/vocab/format-assertion'));
    }

    #[Test]
    public function historic_draft_2019_09_deactivates_oas_base_vocabulary(): void
    {
        $dialect = SchemaDialect::historicDraft2019();

        self::assertFalse($dialect->isVocabularyActive('https://spec.openapis.org/oas/3.1/vocab/base'));
    }

    #[Test]
    public function historic_draft_2019_09_is_not_reported_as_full(): void
    {
        $dialect = SchemaDialect::historicDraft2019();

        self::assertFalse($dialect->isFull());
    }

    #[Test]
    public function prefix_items_is_unknown_in_historic_draft_2019_09(): void
    {
        self::assertTrue(SchemaDialect::isPrefixItemsUnknownIn('https://json-schema.org/draft/2019-09/schema'));
    }

    #[Test]
    public function prefix_items_is_not_unknown_without_dialect_declaration(): void
    {
        self::assertFalse(SchemaDialect::isPrefixItemsUnknownIn(null));
    }

    #[Test]
    public function prefix_items_is_not_unknown_in_canonical_2020_12(): void
    {
        self::assertFalse(SchemaDialect::isPrefixItemsUnknownIn(SchemaDialect::CANONICAL_2020_12));
    }

    #[Test]
    public function prefix_items_is_not_unknown_in_arbitrary_dialect_uri(): void
    {
        self::assertFalse(SchemaDialect::isPrefixItemsUnknownIn('http://localhost:1234/draft2019-09/ignore-prefixItems.json'));
    }
}
