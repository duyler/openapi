<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Schema\Parser\Internal;

use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlParser;
use Duyler\Yaml\Exception\AliasLimitExceededException;
use Duyler\Yaml\Exception\DepthLimitExceededException;
use Duyler\Yaml\Exception\DuplicateKeyException;
use Duyler\Yaml\Exception\MultipleDocumentsException;
use Duyler\Yaml\Exception\UnsupportedTagException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function implode;
use function str_repeat;

final class UntrustedYamlParserTest extends TestCase
{
    private UntrustedYamlParser $parser;

    protected function setUp(): void
    {
        $this->parser = new UntrustedYamlParser();
    }

    #[Test]
    public function parse_limits_are_pinned_to_128(): void
    {
        $this->assertSame(128, UntrustedYamlParser::MAX_PARSE_DEPTH);
        $this->assertSame(128, UntrustedYamlParser::MAX_PARSE_ALIASES);
    }

    #[Test]
    #[DataProvider('collectionAliasBoundaryProvider')]
    public function collection_alias_deployments_boundary(int $deployments, bool $accepted): void
    {
        $lines = ['a: &x {k: 1}'];
        for ($i = 0; $i < $deployments; ++$i) {
            $lines[] = "b{$i}: *x";
        }
        $content = implode("\n", $lines) . "\n";

        if (false === $accepted) {
            $this->expectException(AliasLimitExceededException::class);
        }

        $result = $this->parser->parse($content);

        if ($accepted) {
            $this->assertSame(['k' => 1], $result['b' . ($deployments - 1)]);
        }
    }

    public static function collectionAliasBoundaryProvider(): iterable
    {
        return [
            '128 deployments at limit accepted' => [128, true],
            '129 deployments above limit rejected' => [129, false],
        ];
    }

    #[Test]
    public function scalar_and_collection_deployments_share_one_alias_budget(): void
    {
        $lines = ['s: &sv 1', 'c: &cv {k: 1}'];
        for ($i = 0; $i < 150; ++$i) {
            $lines[] = "sv2_{$i}: *sv";
        }
        for ($i = 0; $i < 100; ++$i) {
            $lines[] = "cv2_{$i}: *cv";
        }

        $this->expectException(AliasLimitExceededException::class);

        $this->parser->parse(implode("\n", $lines));
    }

    #[Test]
    #[DataProvider('flowNestingBoundaryProvider')]
    public function flow_nesting_boundary(int $brackets, bool $accepted): void
    {
        $content = str_repeat('[', $brackets) . str_repeat(']', $brackets);

        if (false === $accepted) {
            $this->expectException(DepthLimitExceededException::class);
        }

        $result = $this->parser->parse($content);

        if ($accepted) {
            $this->assertIsArray($result);
        }
    }

    public static function flowNestingBoundaryProvider(): iterable
    {
        return [
            'nesting 128 at limit accepted' => [128, true],
            'nesting 129 above limit rejected' => [129, false],
        ];
    }

    #[Test]
    #[DataProvider('customTaggedNodeProvider')]
    public function custom_yaml_tags_rejected_with_static_message(string $content): void
    {
        $this->expectException(UnsupportedTagException::class);
        $this->expectExceptionMessageMatches('/^0:0: Custom YAML tags are not supported$/');

        $this->parser->parse($content);
    }

    public static function customTaggedNodeProvider(): iterable
    {
        return [
            'tag in mapping value' => ['a: !foo 42'],
            'tag at document root' => ['!foo {a: 42}'],
            'tag deep in nested tree' => ["a:\n  b:\n    c: !foo bar"],
        ];
    }

    #[Test]
    public function unknown_secondary_tag_rejected(): void
    {
        $this->expectException(UnsupportedTagException::class);

        $this->parser->parse('a: !!unknown 42');
    }

    #[Test]
    public function small_openapi_spec_parsed_to_expected_tree(): void
    {
        $spec = "openapi: 3.1.0\ninfo:\n  title: Test API\n  version: 1.0.0\npaths: {}\n";

        $result = $this->parser->parse($spec);

        $this->assertSame(
            [
                'openapi' => '3.1.0',
                'info' => [
                    'title' => 'Test API',
                    'version' => '1.0.0',
                ],
                'paths' => [],
            ],
            $result,
        );
    }

    #[Test]
    public function multiple_documents_rejected(): void
    {
        $this->expectException(MultipleDocumentsException::class);

        $this->parser->parse("a: 1\n---\nb: 2");
    }

    #[Test]
    public function duplicate_mapping_key_rejected(): void
    {
        $this->expectException(DuplicateKeyException::class);

        $this->parser->parse("a: 1\na: 2");
    }

    #[Test]
    public function empty_input_parsed_as_null(): void
    {
        $this->assertSame(null, $this->parser->parse(''));
    }
}
