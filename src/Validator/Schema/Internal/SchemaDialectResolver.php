<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema\Internal;

use Duyler\OpenApi\Schema\OpenApiDocument;
use Duyler\OpenApi\Validator\Schema\RefResolverInterface;

/** @internal */
final class SchemaDialectResolver
{
    private const string HISTORIC_DRAFT_2019_09_SCHEMA = 'https://json-schema.org/draft/2019-09/schema';

    /** @var array<string, SchemaDialect> */
    private array $cache = [];

    public function __construct(
        private readonly RefResolverInterface $refResolver,
        private readonly ?OpenApiDocument $document = null,
    ) {}

    public function resolve(?string $uri): SchemaDialect
    {
        if (null === $uri) {
            return SchemaDialect::full();
        }

        return $this->cache[$uri] ??= $this->lookupDialect($uri);
    }

    private function lookupDialect(string $uri): SchemaDialect
    {
        if (SchemaDialect::CANONICAL_2020_12 === $uri || SchemaDialect::OAS_31_DIALECT_BASE === $uri) {
            return SchemaDialect::full();
        }

        if (self::HISTORIC_DRAFT_2019_09_SCHEMA === $uri) {
            return SchemaDialect::historicDraft2019();
        }

        $documents = null === $this->document
            ? $this->refResolver->registeredDocuments()
            : [$this->document, ...$this->refResolver->registeredDocuments()];

        foreach ($documents as $document) {
            $schema = ResourceRegistry::forDocument($document, $this->refResolver)->findByUri($uri);

            if (null === $schema) {
                continue;
            }

            if (null !== $schema->vocabulary) {
                return SchemaDialect::fromVocabulary($schema->vocabulary);
            }

            return SchemaDialect::full();
        }

        return SchemaDialect::full();
    }
}
