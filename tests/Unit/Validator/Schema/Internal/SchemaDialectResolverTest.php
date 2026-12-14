<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\Model\Components;
use Duyler\OpenApi\Schema\Model\InfoObject;
use Duyler\OpenApi\Schema\Model\Parameter;
use Duyler\OpenApi\Schema\Model\RequestBody;
use Duyler\OpenApi\Schema\Model\Response;
use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Schema\OpenApiDocument;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialectResolver;
use Duyler\OpenApi\Validator\Schema\RefResolverInterface;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StubRefResolver implements RefResolverInterface
{
    public int $registeredDocumentsCalls = 0;

    /** @param list<OpenApiDocument> $documents */
    public function __construct(private readonly array $documents = []) {}

    public function registeredDocuments(): array
    {
        ++$this->registeredDocumentsCalls;

        return $this->documents;
    }

    public function getBaseUri(OpenApiDocument $document): ?string
    {
        return $document->self;
    }

    public function clear(): void {}

    public function combineUris(string $baseUri, string $relativeRef): string
    {
        throw new LogicException('unexpected combineUris call');
    }

    public function resolve(string $ref, OpenApiDocument $document, int $depth = 0): Schema
    {
        throw new LogicException('unexpected resolve call');
    }

    public function resolveSchemaEntry(string $ref, OpenApiDocument $document): Schema
    {
        throw new LogicException('unexpected resolveSchemaEntry call');
    }

    public function resolveParameter(string $ref, OpenApiDocument $document, int $depth = 0): Parameter
    {
        throw new LogicException('unexpected resolveParameter call');
    }

    public function resolveRequestBody(string $ref, OpenApiDocument $document, int $depth = 0): RequestBody
    {
        throw new LogicException('unexpected resolveRequestBody call');
    }

    public function resolveResponse(string $ref, OpenApiDocument $document, int $depth = 0): Response
    {
        throw new LogicException('unexpected resolveResponse call');
    }

    public function schemaHasDiscriminator(Schema $schema, OpenApiDocument $document, int $depth = 0): bool
    {
        throw new LogicException('unexpected schemaHasDiscriminator call');
    }

    public function schemaHasRef(Schema $schema, int $depth = 0): bool
    {
        throw new LogicException('unexpected schemaHasRef call');
    }

    public function resolveRelativeRef(string $ref, OpenApiDocument $document): string
    {
        throw new LogicException('unexpected resolveRelativeRef call');
    }

    public function resolveSchemaWithOverride(
        Schema $schema,
        OpenApiDocument $document,
        ?string $baseUri = null,
    ): Schema {
        throw new LogicException('unexpected resolveSchemaWithOverride call');
    }

    public function resolveSchemaWithOverrideAndChain(
        Schema $schema,
        OpenApiDocument $document,
        ?string $baseUri = null,
    ): array {
        throw new LogicException('unexpected resolveSchemaWithOverrideAndChain call');
    }

    public function resolveSchemaWithCompanionAndChain(
        Schema $schema,
        OpenApiDocument $document,
        ?string $baseUri = null,
    ): array {
        throw new LogicException('unexpected resolveSchemaWithCompanionAndChain call');
    }

    public function scopeBaseUri(array $frames, OpenApiDocument $document): ?string
    {
        throw new LogicException('unexpected scopeBaseUri call');
    }

    public function findDynamicAnchorInScope(array $frames, string $name, OpenApiDocument $document): ?Schema
    {
        throw new LogicException('unexpected findDynamicAnchorInScope call');
    }

    public function resolveParameterWithOverride(
        Parameter $parameter,
        OpenApiDocument $document,
    ): Parameter {
        throw new LogicException('unexpected resolveParameterWithOverride call');
    }

    public function resolveRequestBodyWithOverride(
        RequestBody $requestBody,
        OpenApiDocument $document,
    ): RequestBody {
        throw new LogicException('unexpected resolveRequestBodyWithOverride call');
    }

    public function resolveResponseWithOverride(
        Response $response,
        OpenApiDocument $document,
    ): Response {
        throw new LogicException('unexpected resolveResponseWithOverride call');
    }
}

#[CoversClass(SchemaDialectResolver::class)]
final class SchemaDialectResolverTest extends TestCase
{
    #[Test]
    public function null_uri_resolves_to_full_dialect_without_lookup(): void
    {
        $refResolver = new StubRefResolver();
        $resolver = new SchemaDialectResolver($refResolver);

        $dialect = $resolver->resolve(null);

        self::assertTrue($dialect->isFull());
        self::assertSame(0, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function canonical_2020_12_uri_resolves_to_full_dialect_without_lookup(): void
    {
        $refResolver = new StubRefResolver();
        $resolver = new SchemaDialectResolver($refResolver, $this->documentWithSchema(new Schema()));

        $dialect = $resolver->resolve(SchemaDialect::CANONICAL_2020_12);

        self::assertTrue($dialect->isFull());
        self::assertSame(0, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function oas_31_dialect_base_uri_resolves_to_full_dialect_without_lookup(): void
    {
        $refResolver = new StubRefResolver();
        $resolver = new SchemaDialectResolver($refResolver, $this->documentWithSchema(new Schema()));

        $dialect = $resolver->resolve(SchemaDialect::OAS_31_DIALECT_BASE);

        self::assertTrue($dialect->isFull());
        self::assertSame(0, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function historic_draft_2019_09_uri_resolves_to_historic_dialect_without_lookup(): void
    {
        $refResolver = new StubRefResolver();
        $resolver = new SchemaDialectResolver($refResolver);

        $dialect = $resolver->resolve('https://json-schema.org/draft/2019-09/schema');

        self::assertFalse($dialect->isFull());
        self::assertTrue($dialect->isVocabularyActive(VocabularyAware::VOCAB_VALIDATION));
        self::assertFalse($dialect->isVocabularyActive(VocabularyAware::VOCAB_FORMAT_ASSERTION));
        self::assertSame(0, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function registered_document_schema_with_vocabulary_resolves_from_vocabulary_map(): void
    {
        $metaSchema = new Schema(
            id: 'http://localhost:1234/draft2020-12/metaschema-no-validation.json',
            vocabulary: [
                VocabularyAware::VOCAB_APPLICATOR => true,
                VocabularyAware::VOCAB_VALIDATION => false,
            ],
        );
        $refResolver = new StubRefResolver([$this->documentWithSchema($metaSchema)]);
        $resolver = new SchemaDialectResolver($refResolver);

        $dialect = $resolver->resolve('http://localhost:1234/draft2020-12/metaschema-no-validation.json');

        self::assertFalse($dialect->isFull());
        self::assertTrue($dialect->isVocabularyActive(VocabularyAware::VOCAB_APPLICATOR));
        self::assertFalse($dialect->isVocabularyActive(VocabularyAware::VOCAB_UNEVALUATED));
        self::assertSame(1, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function main_document_schema_without_vocabulary_resolves_to_full_dialect(): void
    {
        $metaSchema = new Schema(id: 'https://example.com/meta-without-vocabulary.json');
        $refResolver = new StubRefResolver();
        $resolver = new SchemaDialectResolver($refResolver, $this->documentWithSchema($metaSchema));

        $dialect = $resolver->resolve('https://example.com/meta-without-vocabulary.json');

        self::assertTrue($dialect->isFull());
    }

    #[Test]
    public function unregistered_uri_resolves_to_full_dialect_fail_open(): void
    {
        $knownSchema = new Schema(id: 'https://example.com/known.json');
        $refResolver = new StubRefResolver([$this->documentWithSchema($knownSchema)]);
        $resolver = new SchemaDialectResolver($refResolver);

        $dialect = $resolver->resolve('https://unknown.example.com/schema.json');

        self::assertTrue($dialect->isFull());
        self::assertSame(1, $refResolver->registeredDocumentsCalls);
    }

    #[Test]
    public function repeated_resolve_of_the_same_uri_returns_cached_dialect_instance(): void
    {
        $metaSchema = new Schema(
            id: 'https://example.com/cached-dialect.json',
            vocabulary: [VocabularyAware::VOCAB_CONTENT => true],
        );
        $refResolver = new StubRefResolver([$this->documentWithSchema($metaSchema)]);
        $resolver = new SchemaDialectResolver($refResolver);

        $first = $resolver->resolve('https://example.com/cached-dialect.json');
        $second = $resolver->resolve('https://example.com/cached-dialect.json');

        self::assertSame($first, $second);
        self::assertSame(1, $refResolver->registeredDocumentsCalls);
    }

    private function documentWithSchema(Schema $schema): OpenApiDocument
    {
        return new OpenApiDocument(
            '3.2.0',
            new InfoObject('Test', '1.0.0'),
            components: new Components(schemas: ['Meta' => $schema]),
        );
    }
}
