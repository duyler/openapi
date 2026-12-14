<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Schema\Internal\ApplicableValidators;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\SchemaValidator\SchemaValidatorInterface;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApplicableValidators::class)]
final class ApplicableValidatorsVocabularyFilterTest extends TestCase
{
    #[Test]
    public function validator_with_inactive_vocabulary_is_excluded(): void
    {
        $validator = self::vocabularyAwareValidator([VocabularyAware::VOCAB_VALIDATION]);
        $dialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_APPLICATOR => true]);

        $filtered = ApplicableValidators::filter([$validator], new Schema(), $dialect);

        self::assertSame([], $filtered);
    }

    #[Test]
    public function validator_with_active_vocabulary_is_kept(): void
    {
        $validator = self::vocabularyAwareValidator([VocabularyAware::VOCAB_VALIDATION]);
        $dialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_VALIDATION => true]);

        $filtered = ApplicableValidators::filter([$validator], new Schema(), $dialect);

        self::assertSame([$validator], $filtered);
    }

    #[Test]
    public function validator_with_any_of_two_uris_active_is_kept(): void
    {
        $validator = self::vocabularyAwareValidator([
            VocabularyAware::VOCAB_FORMAT_ANNOTATION,
            VocabularyAware::VOCAB_FORMAT_ASSERTION,
        ]);
        $dialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_FORMAT_ASSERTION => true]);

        $filtered = ApplicableValidators::filter([$validator], new Schema(), $dialect);

        self::assertSame([$validator], $filtered);
    }

    #[Test]
    public function null_dialect_keeps_validator_with_inactive_vocabulary(): void
    {
        $validator = self::vocabularyAwareValidator([VocabularyAware::VOCAB_UNEVALUATED]);

        $filtered = ApplicableValidators::filter([$validator], new Schema());

        self::assertSame([$validator], $filtered);
    }

    #[Test]
    public function full_dialect_keeps_validator_with_inactive_vocabulary(): void
    {
        $validator = self::vocabularyAwareValidator([VocabularyAware::VOCAB_UNEVALUATED]);

        $filtered = ApplicableValidators::filter([$validator], new Schema(), SchemaDialect::full());

        self::assertSame([$validator], $filtered);
    }

    /**
     * @param list<string> $uris
     */
    private static function vocabularyAwareValidator(array $uris): SchemaValidatorInterface
    {
        return new class ($uris) implements SchemaValidatorInterface, VocabularyAware {
            /** @param list<string> $uris */
            public function __construct(private readonly array $uris) {}

            public function vocabularyUris(): array
            {
                return $this->uris;
            }

            public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void {}
        };
    }
}
