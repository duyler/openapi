<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Dto\SchemaValidatorDependencies;
use Duyler\OpenApi\Validator\Format\BuiltinFormats;
use Duyler\OpenApi\Validator\Schema\Internal\ApplicableValidators;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialectResolver;
use Duyler\OpenApi\Validator\Schema\RefResolver;
use Duyler\OpenApi\Validator\Schema\StatelessValidatorRegistry;
use Duyler\OpenApi\Validator\SchemaValidator\TypeValidator;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;
use Duyler\OpenApi\Validator\ValidatorPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_map;

#[CoversClass(ApplicableValidators::class)]
final class ApplicableValidatorsPositionalStabilityTest extends TestCase
{
    #[Test]
    public function repeated_filtering_with_separate_equal_dialects_gives_identical_list(): void
    {
        $validators = $this->dependencies()->createFullList();
        $schema = new Schema(type: 'string', minLength: 3);

        $first = ApplicableValidators::filter(
            $validators,
            $schema,
            SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_APPLICATOR => true]),
        );
        $second = ApplicableValidators::filter(
            $validators,
            $schema,
            SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_APPLICATOR => true]),
        );
        $full = ApplicableValidators::filter($validators, $schema, SchemaDialect::full());

        self::assertSame($first, $second);
        self::assertNotContains(TypeValidator::class, self::classNames($first));
        self::assertContains(TypeValidator::class, self::classNames($full));
    }

    #[Test]
    public function schema_with_own_dialect_declaration_filters_identically_in_any_run_order(): void
    {
        $validators = $this->dependencies()->createFullList();
        $parent = new Schema(type: 'object');
        $child = new Schema(
            type: 'string',
            minLength: 3,
            jsonSchemaDialect: SchemaDialect::CANONICAL_2020_12,
        );

        $resolver = new SchemaDialectResolver(new RefResolver());

        $parentDialect = SchemaDialect::full();
        $childDialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_APPLICATOR => true]);

        $parentFirst = ApplicableValidators::filter($validators, $parent, $parentDialect);
        $childFirst = ApplicableValidators::filter($validators, $child, $childDialect);
        $childSecond = ApplicableValidators::filter($validators, $child, $childDialect);
        $parentSecond = ApplicableValidators::filter($validators, $parent, $parentDialect);

        self::assertSame($resolver->resolve($child->jsonSchemaDialect), $resolver->resolve($child->jsonSchemaDialect));
        self::assertSame($parentFirst, $parentSecond);
        self::assertSame($childFirst, $childSecond);
        self::assertNotContains(TypeValidator::class, self::classNames($childFirst));
        self::assertContains(TypeValidator::class, self::classNames($parentFirst));
    }

    private function dependencies(): SchemaValidatorDependencies
    {
        $pool = new ValidatorPool();

        return new SchemaValidatorDependencies(
            pool: $pool,
            refResolver: new RefResolver(),
            statelessValidators: new StatelessValidatorRegistry($pool, BuiltinFormats::create()),
        );
    }

    /**
     * @param list<object> $objects
     * @return list<class-string>
     */
    private static function classNames(array $objects): array
    {
        return array_map(static fn(object $object): string => $object::class, $objects);
    }
}
