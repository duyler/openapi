<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Dto\SchemaValidatorDependencies;
use Duyler\OpenApi\Validator\Format\BuiltinFormats;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\Schema\RefResolver;
use Duyler\OpenApi\Validator\Schema\StatelessValidatorRegistry;
use Duyler\OpenApi\Validator\SchemaValidator\PrefixItemsValidator;
use Duyler\OpenApi\Validator\ValidatorPool;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrefixItemsValidator::class)]
final class PrefixItemsValidatorHistoricDraftTest extends TestCase
{
    private PrefixItemsValidator $validator;

    #[Override]
    protected function setUp(): void
    {
        $pool = new ValidatorPool();
        $this->validator = new PrefixItemsValidator(new SchemaValidatorDependencies(refResolver: new RefResolver(), statelessValidators: new StatelessValidatorRegistry($pool, BuiltinFormats::create()), pool: $pool, formatRegistry: BuiltinFormats::create()));
    }

    #[Test]
    public function is_not_applicable_when_schema_declares_historic_draft_2019_09(): void
    {
        $schema = new Schema(
            type: 'array',
            prefixItems: [new Schema(type: 'string')],
            jsonSchemaDialect: 'https://json-schema.org/draft/2019-09/schema',
        );

        self::assertFalse($this->validator->isApplicable($schema));
    }

    #[Test]
    public function is_applicable_when_schema_declares_canonical_2020_12(): void
    {
        $schema = new Schema(
            type: 'array',
            prefixItems: [new Schema(type: 'string')],
            jsonSchemaDialect: SchemaDialect::CANONICAL_2020_12,
        );

        self::assertTrue($this->validator->isApplicable($schema));
    }

    #[Test]
    public function is_applicable_when_schema_has_no_dialect_declaration(): void
    {
        $schema = new Schema(
            type: 'array',
            prefixItems: [new Schema(type: 'string')],
        );

        self::assertTrue($this->validator->isApplicable($schema));
    }
}
