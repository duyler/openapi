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
use function sprintf;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * @internal
 */
final class YamlTaggedValueRejectTest extends TestCase
{
    #[Test]
    #[DataProvider('mainTaggedYamlProvider')]
    public function main_tract_rejects_tagged_yaml_with_yaml_parse_failure(
        string $taggedYaml,
        string $expectedMessage,
    ): void {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage($expectedMessage);

        new YamlParser()->parse($taggedYaml);
    }

    #[Test]
    #[DataProvider('taggedYamlProvider')]
    public function registered_tagged_yaml_document_gives_clean_confinement_prescan(string $taggedYaml): void
    {
        $repository = DocumentRepository::empty()->withDocument(
            'urn:inner:doc.yaml',
            $taggedYaml,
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
    #[DataProvider('taggedYamlProvider')]
    public function registered_tagged_yaml_document_is_loudly_rejected_at_registration(string $taggedYaml): void
    {
        try {
            DocumentRepository::empty()->withDocument(
                'urn:inner:doc.yaml',
                "openapi: 3.1.0\ninfo: {title: t, version: 1.0.0}\npaths: {}\n" . $taggedYaml,
                new YamlParser(),
            );
            $this->fail('Registration of a tagged YAML document must throw DocumentParseException.');
        } catch (DocumentParseException $e) {
            $previous = $e->getPrevious();

            $this->assertInstanceOf(InvalidSchemaException::class, $previous);
            $this->assertStringStartsWith('Failed to parse YAML:', $previous?->getMessage());
        }
    }

    #[Test]
    #[DataProvider('taggedYamlProvider')]
    public function external_yaml_ref_with_tag_is_rejected_with_yaml_exception(string $taggedYaml): void
    {
        $tempFile = sprintf('%s/yaml-tagged-%s.yaml', sys_get_temp_dir(), uniqid('', true));
        file_put_contents($tempFile, $taggedYaml);
        $resolver = new FileExternalRefResolver(allowedRoot: sys_get_temp_dir());

        try {
            $this->expectException(YamlException::class);

            $resolver->resolve($tempFile);
        } finally {
            unlink($tempFile);
        }
    }

    public static function taggedYamlProvider(): iterable
    {
        return [
            'custom tag in mapping value' => ['a: !foo 42'],
            'unknown secondary tag' => ['a: !!unknown 42'],
        ];
    }

    public static function mainTaggedYamlProvider(): iterable
    {
        return [
            'custom tag in mapping value' => [
                'a: !foo 42',
                'Failed to parse YAML: 0:0: Custom YAML tags are not supported',
            ],
            'unknown secondary tag' => [
                'a: !!unknown 42',
                'Failed to parse YAML:',
            ],
        ];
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
