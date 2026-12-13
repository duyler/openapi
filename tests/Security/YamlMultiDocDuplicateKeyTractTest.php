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
final class YamlMultiDocDuplicateKeyTractTest extends TestCase
{
    #[Test]
    #[DataProvider('mainTractYamlProvider')]
    public function main_tract_rejects_multi_doc_and_duplicate_key_with_yaml_parse_failure(string $yaml): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('Failed to parse YAML:');

        new YamlParser()->parse($yaml);
    }

    #[Test]
    #[DataProvider('invalidDocumentYamlProvider')]
    public function registered_multi_doc_or_duplicate_key_document_gives_clean_confinement_prescan(string $yaml): void
    {
        $repository = DocumentRepository::empty()->withDocument(
            'urn:inner:doc.yaml',
            $yaml,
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
    #[DataProvider('invalidDocumentYamlProvider')]
    public function registered_multi_doc_or_duplicate_key_document_is_loudly_rejected_at_registration(string $yaml): void
    {
        try {
            DocumentRepository::empty()->withDocument('urn:inner:doc.yaml', $yaml, new YamlParser());
            $this->fail('Registration of a multi-doc or duplicate-key YAML document must throw DocumentParseException.');
        } catch (DocumentParseException $e) {
            $previous = $e->getPrevious();

            $this->assertInstanceOf(InvalidSchemaException::class, $previous);
            $this->assertStringStartsWith('Failed to parse YAML:', $previous?->getMessage());
        }
    }

    #[Test]
    #[DataProvider('invalidDocumentYamlProvider')]
    public function external_yaml_ref_with_multi_doc_or_duplicate_key_is_rejected_with_yaml_exception(string $yaml): void
    {
        $tempFile = sprintf('%s/yaml-multidoc-dupkey-%s.yaml', sys_get_temp_dir(), uniqid('', true));
        file_put_contents($tempFile, $yaml);
        $resolver = new FileExternalRefResolver(allowedRoot: sys_get_temp_dir());

        try {
            $this->expectException(YamlException::class);

            $resolver->resolve($tempFile);
        } finally {
            unlink($tempFile);
        }
    }

    public static function mainTractYamlProvider(): iterable
    {
        return [
            'multiple yaml documents' => [
                "openapi: 3.1.0\ninfo: {title: t, version: 1.0.0}\npaths: {}\n---\nb: 2",
            ],
            'duplicate mapping key' => [
                "openapi: 3.1.0\ninfo: {title: t, version: 1.0.0}\npaths: {}\nx-dup: 1\nx-dup: 2",
            ],
        ];
    }

    public static function invalidDocumentYamlProvider(): iterable
    {
        return [
            'multiple yaml documents' => ["a: 1\n---\nb: 2"],
            'duplicate mapping key' => ["a: 1\na: 2"],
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
