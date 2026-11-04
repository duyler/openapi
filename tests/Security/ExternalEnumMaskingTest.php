<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Cache\SchemaCache;
use Duyler\OpenApi\Schema\Model\Internal\ArrayFields;
use Duyler\OpenApi\Schema\Model\Internal\CompositionFields;
use Duyler\OpenApi\Schema\Model\Internal\ObjectFields;
use Duyler\OpenApi\Schema\Model\Internal\ScalarFields;
use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Test\Support\FixtureLocator;
use Duyler\OpenApi\Test\Support\Psr6ArrayCacheStub;
use Duyler\OpenApi\Validator\Exception\ConstError;
use Duyler\OpenApi\Validator\Exception\EnumError;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function dirname;
use function json_encode;
use function serialize;
use function sprintf;
use function unserialize;

use const JSON_THROW_ON_ERROR;

final class ExternalEnumMaskingTest extends TestCase
{
    private const string SECRET_FRAGMENT = 'ghp_PROD_SECRET_TOKEN';

    private const string SECRET_VALUES_JSON = '["ghp_PROD_SECRET_TOKEN_A1","ghp_PROD_SECRET_TOKEN_B2","ghp_PROD_SECRET_TOKEN_C3"]';

    private const string SECRET_SUGGESTION = 'Use one of the allowed values: ghp_PROD_SECRET_TOKEN_A1, ghp_PROD_SECRET_TOKEN_B2, ghp_PROD_SECRET_TOKEN_C3';

    private const string ATTACKER_GUESS = 'attacker-guess';

    private const string TOKEN_REF = '#/components/schemas/Token';

    private const string CONST_REF = '#/components/schemas/ConstCheck';

    private const string MASKED_MESSAGE_PART = 'is not in 3 allowed values (values from an external document are hidden) at';

    private const string MASKED_SUGGESTION = 'Use one of the allowed values defined in the external schema document';

    private const string SECRET_CONST_VALUE = 'SUPER_SECRET_CONST_VALUE_9x9';

    #[Test]
    public function external_enum_values_are_hidden_from_message_params_and_suggestion_by_default(): void
    {
        $error = $this->enumErrorFor($this->validatorFor($this->externalRefSpec()));

        self::assertStringContainsString(self::MASKED_MESSAGE_PART, $error->message());
        self::assertSame(3, $error->params()['allowed']);
        self::assertSame(self::MASKED_SUGGESTION, $error->suggestion());

        $rendered = json_encode([$error->message(), $error->params(), $error->suggestion()], JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString(self::SECRET_FRAGMENT, $rendered);
    }

    #[Test]
    public function opt_out_restores_full_external_enum_values(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString($this->externalRefSpec())
            ->withExternalRefAllowedRoot($this->fixtureDirectory())
            ->withUnmaskedExternalEnumValues()
            ->build();

        $error = $this->enumErrorFor($validator);

        self::assertStringContainsString(self::SECRET_VALUES_JSON, $error->message());
        self::assertSame(
            ['ghp_PROD_SECRET_TOKEN_A1', 'ghp_PROD_SECRET_TOKEN_B2', 'ghp_PROD_SECRET_TOKEN_C3'],
            $error->params()['allowed'],
        );
        self::assertSame(self::SECRET_SUGGESTION, $error->suggestion());
    }

    #[Test]
    public function external_const_value_is_hidden_from_message_params_and_suggestion_by_default(): void
    {
        $error = $this->constErrorFor($this->validatorFor($this->externalConstSpec()));

        self::assertStringContainsString('does not match the const value defined in the external schema document at', $error->message());
        self::assertArrayNotHasKey('expected', $error->params());
        self::assertSame(
            'Use the const value defined in the external schema document',
            $error->suggestion(),
        );

        $rendered = json_encode([$error->message(), $error->params(), $error->suggestion()], JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString(self::SECRET_CONST_VALUE, $rendered);
    }

    #[Test]
    public function opt_out_restores_full_external_const_value(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString($this->externalConstSpec())
            ->withExternalRefAllowedRoot($this->fixtureDirectory())
            ->withUnmaskedExternalEnumValues()
            ->build();

        $error = $this->constErrorFor($validator);

        self::assertStringContainsString('"SUPER_SECRET_CONST_VALUE_9x9"', $error->message());
        self::assertSame('SUPER_SECRET_CONST_VALUE_9x9', $error->params()['expected']);
        self::assertSame('Use const value: "SUPER_SECRET_CONST_VALUE_9x9"', $error->suggestion());
    }

    #[Test]
    public function local_inline_const_is_not_masked_by_default(): void
    {
        $error = $this->constErrorFor($this->validatorFor($this->localInlineConstSpec()));

        self::assertStringContainsString('"SUPER_SECRET_CONST_VALUE_9x9"', $error->message());
        self::assertSame('SUPER_SECRET_CONST_VALUE_9x9', $error->params()['expected']);
        self::assertStringNotContainsString('defined in the external schema document', $error->message());
    }

    #[Test]
    public function local_inline_enum_is_not_masked_by_default(): void
    {
        $error = $this->enumErrorFor($this->validatorFor($this->localInlineSpec()));

        self::assertStringContainsString(self::SECRET_VALUES_JSON, $error->message());
        self::assertSame(
            ['ghp_PROD_SECRET_TOKEN_A1', 'ghp_PROD_SECRET_TOKEN_B2', 'ghp_PROD_SECRET_TOKEN_C3'],
            $error->params()['allowed'],
        );
        self::assertSame(self::SECRET_SUGGESTION, $error->suggestion());
        self::assertStringNotContainsString('values from an external document are hidden', $error->message());
    }

    #[Test]
    public function all_of_merge_of_external_schema_still_masks_enum_values(): void
    {
        $error = $this->enumErrorFor(
            $this->validatorFor($this->allOfSpec()),
            '#/components/schemas/Combined',
        );

        self::assertStringContainsString(self::MASKED_MESSAGE_PART, $error->message());
        self::assertSame(3, $error->params()['allowed']);
        self::assertSame(self::MASKED_SUGGESTION, $error->suggestion());

        $rendered = json_encode([$error->message(), $error->params(), $error->suggestion()], JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString(self::SECRET_FRAGMENT, $rendered);
    }

    #[Test]
    public function cache_hit_reuse_still_masks_external_enum_values(): void
    {
        $pool = new Psr6ArrayCacheStub();
        $cache = new SchemaCache($pool);

        $first = $this->cachedValidatorFor($this->externalRefSpec(), $cache);
        $second = $this->cachedValidatorFor($this->externalRefSpec(), $cache);

        self::assertSame(
            $first->getDocument(),
            $second->getDocument(),
            'Second build must be served from the PSR-6 cache for this test to cover the cache-hit path',
        );

        $error = $this->enumErrorFor($second);

        self::assertStringContainsString(self::MASKED_MESSAGE_PART, $error->message());
        self::assertSame(3, $error->params()['allowed']);

        $rendered = json_encode([$error->message(), $error->params(), $error->suggestion()], JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString(self::SECRET_FRAGMENT, $rendered);
    }

    #[Test]
    public function schema_copy_points_preserve_is_external_flag(): void
    {
        $external = new Schema(enum: ['a', 'b'], isExternal: true);

        $overridden = $external->withOverrideGroups(
            scalar: new ScalarFields(),
            array: new ArrayFields(),
            object: new ObjectFields(),
            composition: new CompositionFields(),
        );
        $withoutReference = $external->withoutReference();
        $siblingMerged = $external->withSibling(new Schema(title: 'sibling'));

        self::assertTrue($overridden->isExternal);
        self::assertTrue($withoutReference->isExternal);
        self::assertTrue($siblingMerged->isExternal);
        self::assertFalse((new Schema())->isExternal);
    }

    #[Test]
    public function wire_serialization_does_not_expose_is_external_flag(): void
    {
        $schema = new Schema(enum: ['a', 'b'], isExternal: true);

        $wire = $schema->jsonSerialize();
        $wireJson = json_encode($wire, JSON_THROW_ON_ERROR);

        self::assertArrayNotHasKey('isExternal', $wire);
        self::assertStringNotContainsString('isExternal', $wireJson);
    }

    #[Test]
    public function value_serialization_preserves_is_external_flag_for_cache_round_trip(): void
    {
        $schema = new Schema(enum: ['ghp_PROD_SECRET_TOKEN_A1'], isExternal: true);

        /** @var Schema $restored */
        $restored = unserialize(serialize($schema));

        self::assertTrue($restored->isExternal);
        self::assertSame(['ghp_PROD_SECRET_TOKEN_A1'], $restored->enum);
    }

    private function constErrorFor(OpenApiValidatorInterface $validator, string $schemaRef = self::CONST_REF): ConstError
    {
        try {
            $validator->validateSchema(self::ATTACKER_GUESS, $schemaRef);

            self::fail('Validation must fail for a value that does not match the const');
        } catch (ValidationException $exception) {
            $error = $exception->getErrors()[0] ?? null;

            self::assertInstanceOf(ConstError::class, $error);

            return $error;
        }
    }

    private function enumErrorFor(OpenApiValidatorInterface $validator, string $schemaRef = self::TOKEN_REF): EnumError
    {
        try {
            $validator->validateSchema(self::ATTACKER_GUESS, $schemaRef);

            self::fail('Validation must fail for a value outside the enum');
        } catch (ValidationException $exception) {
            $error = $exception->getErrors()[0] ?? null;

            self::assertInstanceOf(EnumError::class, $error);

            return $error;
        }
    }

    private function validatorFor(string $spec): OpenApiValidatorInterface
    {
        return OpenApiValidatorBuilder::create()
            ->fromYamlString($spec)
            ->withExternalRefAllowedRoot($this->fixtureDirectory())
            ->build();
    }

    private function cachedValidatorFor(string $spec, SchemaCache $cache): OpenApiValidatorInterface
    {
        return OpenApiValidatorBuilder::create()
            ->fromYamlString($spec)
            ->withExternalRefAllowedRoot($this->fixtureDirectory())
            ->withCache($cache)
            ->build();
    }

    private function fixtureDirectory(): string
    {
        return dirname(FixtureLocator::path('Security/tokens.yaml'));
    }

    private function fixturePath(): string
    {
        return FixtureLocator::path('Security/tokens.yaml');
    }

    private function externalRefSpec(): string
    {
        return sprintf(
            <<<'YAML'
openapi: 3.1.0
info: {title: masking, version: 1.0.0}
paths: {}
components:
  schemas:
    Token:
      $ref: '%s#/tokenKind'
YAML,
            $this->fixturePath(),
        );
    }

    private function externalConstSpec(): string
    {
        return sprintf(
            <<<'YAML'
openapi: 3.1.0
info: {title: masking, version: 1.0.0}
paths: {}
components:
  schemas:
    ConstCheck:
      $ref: '%s#/tokenCheck'
YAML,
            $this->fixturePath(),
        );
    }

    private function localInlineConstSpec(): string
    {
        return <<<'YAML'
openapi: 3.1.0
info: {title: masking, version: 1.0.0}
paths: {}
components:
  schemas:
    ConstCheck:
      type: string
      const: 'SUPER_SECRET_CONST_VALUE_9x9'
YAML;
    }

    private function localInlineSpec(): string
    {
        return <<<'YAML'
openapi: 3.1.0
info: {title: masking, version: 1.0.0}
paths: {}
components:
  schemas:
    Token:
      type: string
      enum:
        - 'ghp_PROD_SECRET_TOKEN_A1'
        - 'ghp_PROD_SECRET_TOKEN_B2'
        - 'ghp_PROD_SECRET_TOKEN_C3'
YAML;
    }

    private function allOfSpec(): string
    {
        return sprintf(
            <<<'YAML'
openapi: 3.1.0
info: {title: masking, version: 1.0.0}
paths: {}
components:
  schemas:
    Token:
      $ref: '%s#/tokenKind'
    Combined:
      allOf:
        - $ref: '#/components/schemas/Token'
YAML,
            $this->fixturePath(),
        );
    }
}
