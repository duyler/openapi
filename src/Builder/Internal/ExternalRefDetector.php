<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Builder\Internal;

use Duyler\OpenApi\Builder\Dto\BuilderConfig;
use Duyler\OpenApi\Builder\Exception\BuilderException;
use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Schema\Parser\YamlParser;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\JsonDepthLimit;
use Duyler\OpenApi\Validator\PregExecutor;
use Duyler\OpenApi\Validator\Schema\FileExternalRefResolver;
use Duyler\OpenApi\Validator\Schema\Internal\UriResolver;
use JsonException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function array_key_exists;
use function is_array;
use function is_string;
use function max;
use function mb_check_encoding;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;

use const JSON_THROW_ON_ERROR;

final readonly class ExternalRefDetector
{
    public const string CONFINEMENT_KEY_SUFFIX = '_confinement';

    /**
     * `$ref` stays first for byte-compatible legacy messages. "External" means is_string without a
     * `#`-prefix — internal `$dynamicRef: '#anchor'` must not trigger the detector.
     */
    private const array REF_KEYS = ['$ref', '$dynamicRef', '$recursiveRef'];

    private readonly UriResolver $uriResolver;

    private readonly PregExecutor $pregExecutor;

    public function __construct(
        private BuilderConfig $config,
    ) {
        $this->uriResolver = new UriResolver();
        $this->pregExecutor = new PregExecutor();
    }

    public function assertConfinement(): void
    {
        if (null !== $this->config->externalRefAllowedRoot) {
            return;
        }

        $specContent = $this->config->specContent;

        if (null !== $specContent) {
            $this->assertSpecContentConfinement($specContent);
        }

        $this->assertRegisteredDocumentsConfinement();
    }

    private function assertSpecContentConfinement(string $specContent): void
    {
        $cache = $this->config->cache;

        if (null === $cache) {
            $this->assertSpecIsConfined($specContent);

            return;
        }

        $confinementKey = new CacheKeyBuilder($this->config)->forString($specContent)
            . self::CONFINEMENT_KEY_SUFFIX;

        if (null !== $cache->getConfinement($confinementKey)) {
            return;
        }

        $this->assertSpecIsConfined($specContent);
        $cache->setConfinement($confinementKey);
    }

    private function assertRegisteredDocumentsConfinement(): void
    {
        $repository = $this->config->documentRepository;

        if (null === $repository) {
            return;
        }

        foreach ($repository->contents() as $retrievalUri => $content) {
            $this->assertRegisteredDocumentConfinement($retrievalUri, $content);
        }
    }

    private function assertRegisteredDocumentConfinement(string $retrievalUri, string $content): void
    {
        $parsedContent = $this->parseRegisteredContentAsArray($retrievalUri, $content);
        $specDepth = $this->config->maxSpecDepth ?? YamlParser::DEFAULT_MAX_SPEC_DEPTH;
        $maxDepth = max($specDepth, ValidationContext::MAX_DEPTH);
        $documentSelf = $this->extractDocumentSelfUri($parsedContent);
        $baseUris = null === $documentSelf ? [] : [$documentSelf];
        $externalRef = $this->detect($parsedContent, 0, $maxDepth, $baseUris);

        if (null !== $externalRef) {
            throw new BuilderException(sprintf(
                'Registered document "%s" contains external %s "%s" but externalRefAllowedRoot is not set. '
                . 'Call withExternalRefAllowedRoot($path), register the referenced document via withDocument(), '
                . 'or remove the external %s from the registered document.',
                $retrievalUri,
                $externalRef['key'],
                $externalRef['ref'],
                $externalRef['key'],
            ));
        }
    }

    /** @param array<array-key, mixed> $data */
    private function extractDocumentSelfUri(array $data): ?string
    {
        /** @var mixed $self */
        $self = $data['$self'] ?? null;

        return is_string($self) && '' !== $self ? $self : null;
    }

    private function assertSpecIsConfined(string $specContent): void
    {
        $parsedSpec = $this->parseSpecContentAsArray($specContent);
        $specDepth = $this->config->maxSpecDepth ?? YamlParser::DEFAULT_MAX_SPEC_DEPTH;
        $maxDepth = max($specDepth, ValidationContext::MAX_DEPTH);
        $documentSelf = $this->extractDocumentSelfUri($parsedSpec);
        $baseUris = null === $documentSelf ? [] : [$documentSelf];
        $externalRef = $this->detect($parsedSpec, 0, $maxDepth, $baseUris);

        if (null !== $externalRef) {
            throw new BuilderException(sprintf(
                'Spec contains external %s "%s" but externalRefAllowedRoot is not set. '
                . 'Call withExternalRefAllowedRoot($path) after fromYamlString/fromJsonString, '
                . 'or remove the external %s from the spec.',
                $externalRef['key'],
                $externalRef['ref'],
                $externalRef['key'],
            ));
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $baseUris
     * @return array{key: string, ref: string}|null
     */
    private function detect(array $data, int $depth, int $maxDepth, array $baseUris): ?array
    {
        if ($depth > $maxDepth) {
            return null;
        }

        $directRef = $this->extractExternalRef($data);
        if (null !== $directRef && false === $this->isRepositoryResolvable($directRef['ref'], $baseUris)) {
            return $directRef;
        }

        if (array_key_exists('discriminator', $data) && is_array($data['discriminator'])) {
            $discriminatorRef = $this->extractDiscriminatorExternalRef($data['discriminator']);
            if (null !== $discriminatorRef && false === $this->isRepositoryResolvable($discriminatorRef, $baseUris)) {
                return ['key' => '$ref', 'ref' => $discriminatorRef];
            }
        }

        foreach ($data as $value) {
            if (!is_array($value)) {
                continue;
            }

            $nested = $this->detect($value, $depth + 1, $maxDepth, $baseUris);
            if (null !== $nested) {
                return $nested;
            }
        }

        return null;
    }

    /**
     * @param list<string> $baseUris
     */
    private function isRepositoryResolvable(string $ref, array $baseUris): bool
    {
        $repository = $this->config->documentRepository;

        if (null === $repository) {
            return false;
        }

        $fragmentPosition = strpos($ref, '#');
        $resourceUri = false === $fragmentPosition ? $ref : substr($ref, 0, $fragmentPosition);

        if (null !== $repository->findByUri($resourceUri)) {
            return true;
        }

        foreach ($baseUris as $baseUri) {
            $absoluteUri = $this->uriResolver->combine($baseUri, $resourceUri);

            if (null !== $repository->findByUri($absoluteUri)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{key: string, ref: string}|null
     */
    private function extractExternalRef(array $data): ?array
    {
        foreach (self::REF_KEYS as $refKey) {
            if (!array_key_exists($refKey, $data)) {
                continue;
            }

            /** @var mixed $ref */
            $ref = $data[$refKey];

            if ($this->isExternalRefString($ref)) {
                return ['key' => $refKey, 'ref' => $ref];
            }
        }

        return null;
    }

    /** @param array<array-key, mixed> $discriminator */
    private function extractDiscriminatorExternalRef(array $discriminator): ?string
    {
        if (array_key_exists('defaultMapping', $discriminator)) {
            /** @var mixed $defaultMapping */
            $defaultMapping = $discriminator['defaultMapping'];

            if ($this->isExternalRefString($defaultMapping)) {
                return $defaultMapping;
            }
        }

        if (array_key_exists('mapping', $discriminator) && is_array($discriminator['mapping'])) {
            /** @var array<array-key, mixed> $mapping */
            $mapping = $discriminator['mapping'];

            /** @var mixed $mappingRef */
            foreach ($mapping as $mappingRef) {
                if ($this->isExternalRefString($mappingRef)) {
                    return $mappingRef;
                }
            }
        }

        return null;
    }

    /**
     * @psalm-assert-if-true string $ref
     */
    private function isExternalRefString(mixed $ref): bool
    {
        return is_string($ref) && false === str_starts_with($ref, '#');
    }

    /** @return array<array-key, mixed> */
    private function parseSpecContentAsArray(string $content): array
    {
        if ('json' === $this->config->specType) {
            return $this->parseJsonContentAsArray($content);
        }

        $maxBytes = $this->config->maxSpecSizeBytes ?? YamlParser::DEFAULT_MAX_SPEC_BYTES;

        if (strlen($content) > $maxBytes) {
            return [];
        }

        return $this->parseYamlContentAsArray($content, $maxBytes);
    }

    /** @return array<array-key, mixed> */
    private function parseJsonContentAsArray(string $content): array
    {
        if (false === mb_check_encoding($content, 'UTF-8')) {
            return [];
        }

        try {
            /** @var mixed $data */
            $data = json_decode($content, true, JsonDepthLimit::Trusted->value, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    private function parseRegisteredContentAsArray(string $retrievalUri, string $content): array
    {
        return 'yaml' === SpecParserFactory::documentSpecType($retrievalUri)
            ? $this->parseYamlContentAsArray(
                $content,
                $this->config->externalRefMaxBytes ?? FileExternalRefResolver::DEFAULT_MAX_REF_BYTES,
            )
            : $this->parseJsonContentAsArray($content);
    }

    /**
     * Fail-closed contract: guard exceptions of registered documents propagate out and are never
     * swallowed into `ParseException → []`; `[]` is allowed only for invalid YAML and for the
     * spec-path size shortcut (the real reject happens in `SpecLoader::load()` under the same
     * guard). A silent clean verdict on an unvalidatable confinement input would be cached as
     * Clean.
     *
     * @return array<array-key, mixed>
     */
    private function parseYamlContentAsArray(string $content, int $maxBytes): array
    {
        $guard = new UntrustedYamlGuard($maxBytes, YamlParser::DEFAULT_MAX_SPEC_DEPTH, $this->pregExecutor);

        $guard->assertSize($content);

        $guard->assertInlineDepth($content);

        $guard->assertNoAnchorBomb($content);

        try {
            /** @var mixed $data */
            $data = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }
}
