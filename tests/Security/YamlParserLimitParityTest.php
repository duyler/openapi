<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\Dto\BuilderConfig;
use Duyler\OpenApi\Builder\Internal\ExternalRefDetector;
use Duyler\OpenApi\Schema\Exception\DocumentParseException;
use Duyler\OpenApi\Schema\Exception\InvalidSchemaException;
use Duyler\OpenApi\Schema\Model\InfoObject;
use Duyler\OpenApi\Schema\OpenApiDocument;
use Duyler\OpenApi\Schema\Parser\DocumentRepository;
use Duyler\OpenApi\Schema\Parser\YamlParser;
use Duyler\OpenApi\Schema\SchemaParserInterface;
use Duyler\OpenApi\Validator\Schema\FileExternalRefResolver;
use Duyler\Yaml\Exception\YamlException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function file_put_contents;
use function implode;
use function sprintf;
use function str_repeat;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * @internal
 */
final class YamlParserLimitParityTest extends TestCase
{
    #[Test]
    public function main_tract_nesting_129_is_rejected_with_yaml_parse_failure_message(): void
    {
        $yaml = 'openapi: 3.1.0' . "\n" . 'x-depth: ' . str_repeat('[', 129) . str_repeat(']', 129);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('Failed to parse YAML:');

        new YamlParser()->parse($yaml);
    }

    #[Test]
    #[DataProvider('layerTwoRegisteredYamlProvider')]
    public function registered_yaml_layer_two_violation_gives_clean_confinement_prescan(string $limitYaml): void
    {
        $repository = DocumentRepository::empty()->withDocument(
            'urn:inner:doc.yaml',
            $limitYaml,
            $this->acceptingParserStub(),
        );

        $detector = new ExternalRefDetector(new BuilderConfig(
            specContent: "openapi: 3.1.0\ninfo: {title: t, version: 1.0.0}\npaths: {}\n",
            specType: 'yaml',
            documentRepository: $repository,
        ));

        $detector->assertConfinement();

        $this->addToAssertionCount(1);
    }

    #[Test]
    #[DataProvider('layerTwoRegisteredYamlProvider')]
    public function registered_yaml_layer_two_violation_is_loudly_rejected_at_registration(string $limitYaml): void
    {
        try {
            DocumentRepository::empty()->withDocument(
                'urn:inner:doc.yaml',
                "openapi: 3.1.0\ninfo: {title: t, version: 1.0.0}\npaths: {}\n" . $limitYaml,
                new YamlParser(),
            );
            $this->fail('Registration of a layer-two violating YAML document must throw DocumentParseException.');
        } catch (DocumentParseException $e) {
            $previous = $e->getPrevious();

            $this->assertInstanceOf(InvalidSchemaException::class, $previous);
            $this->assertStringStartsWith('Failed to parse YAML:', $previous?->getMessage());
        }
    }

    #[Test]
    #[DataProvider('layerTwoRegisteredYamlProvider')]
    public function external_yaml_ref_with_layer_two_violation_is_rejected_with_yaml_exception(string $limitYaml): void
    {
        $tempFile = sprintf('%s/yaml-limit-%s.yaml', sys_get_temp_dir(), uniqid('', true));
        file_put_contents($tempFile, $limitYaml);
        $resolver = new FileExternalRefResolver(allowedRoot: sys_get_temp_dir());

        try {
            $this->expectException(YamlException::class);

            $resolver->resolve($tempFile);
        } finally {
            unlink($tempFile);
        }
    }

    public static function layerTwoRegisteredYamlProvider(): iterable
    {
        return [
            'flow nesting 129 above depth cap' => [
                'openapi: 3.1.0' . "\n" . 'x-depth: ' . str_repeat('[', 129) . str_repeat(']', 129),
            ],
            '129th alias deployment above alias cap' => [self::aliasDeployments(129)],
        ];
    }

    private static function aliasDeployments(int $count): string
    {
        $lines = ['a: &x {k: 1}'];
        for ($i = 0; $i < $count; ++$i) {
            $lines[] = "b{$i}: *x";
        }

        return implode("\n", $lines);
    }

    private function acceptingParserStub(): SchemaParserInterface
    {
        return new class implements SchemaParserInterface {
            public function parse(string $content): OpenApiDocument
            {
                return new OpenApiDocument('3.1.0', new InfoObject('registered stub', '1.0.0'));
            }
        };
    }
}
