<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Validator\Exception\InvalidPatternException;
use Duyler\OpenApi\Validator\SchemaValidator\PatternPropertiesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function str_repeat;

#[CoversClass(PatternPropertiesValidator::class)]
final class PatternPropertiesBacktrackContractTest extends TestCase
{
    private const string PATTERN_PROPERTIES_SPEC = <<<'YAML'
        openapi: 3.1.0
        info: {title: pp, version: 1.0.0}
        paths: {}
        components:
          schemas:
            Obj:
              type: object
              patternProperties:
                '^(a+)+$': {type: string}
        YAML;

    private const string PATTERN_KEYWORD_SPEC = <<<'YAML'
        openapi: 3.1.0
        info: {title: pp, version: 1.0.0}
        paths: {}
        components:
          schemas:
            Str:
              type: string
              pattern: '^(a+)+$'
        YAML;

    #[Test]
    public function pattern_properties_backtrack_exhaustion_throws_invalid_pattern_exception(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString(self::PATTERN_PROPERTIES_SPEC)
            ->build();

        $propertyName = str_repeat('a', 40) . 'b';

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "^(a+)+$": Pattern property validation failed');

        $validator->validateSchema([$propertyName => 'x'], '#/components/schemas/Obj');
    }

    #[Test]
    public function pattern_properties_contract_is_identical_to_pattern_keyword_contract(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString(self::PATTERN_KEYWORD_SPEC)
            ->build();

        $value = str_repeat('a', 40) . 'b';

        $this->expectException(InvalidPatternException::class);

        $validator->validateSchema($value, '#/components/schemas/Str');
    }
}
