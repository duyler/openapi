<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Schema\Parser;

use Duyler\OpenApi\Schema\Parser\Internal\SpecSizeGuard;
use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Validator\PregExecutor;
use Override;
use Symfony\Component\Yaml\Yaml;

final class YamlParser extends OpenApiBuilder
{
    public const int DEFAULT_MAX_SPEC_BYTES = SpecSizeGuard::DEFAULT_MAX_SPEC_BYTES;

    public const int DEFAULT_MAX_SPEC_DEPTH = SpecSizeGuard::DEFAULT_MAX_SPEC_DEPTH;

    public const int MAX_ANCHORS = UntrustedYamlGuard::MAX_ANCHORS;

    public const int MAX_ALIASES = UntrustedYamlGuard::MAX_ALIASES;

    public const int MAX_ALIAS_DEPTH = UntrustedYamlGuard::MAX_ALIAS_DEPTH;

    public const int MAX_ALIAS_EXPANSION = UntrustedYamlGuard::MAX_ALIAS_EXPANSION;

    public const int MAX_FLOW_INDICATORS = UntrustedYamlGuard::MAX_FLOW_INDICATORS;

    public const int MAX_INLINE_DEPTH = UntrustedYamlGuard::MAX_INLINE_DEPTH;

    private readonly PregExecutor $pregExecutor;

    private readonly SpecSizeGuard $specSizeGuard;

    private readonly UntrustedYamlGuard $untrustedYamlGuard;

    public function __construct(
        ?DeprecationLogger $deprecationLogger = null,
        ?bool $legacyExplodeDefaults = null,
        int $maxSpecBytes = self::DEFAULT_MAX_SPEC_BYTES,
        int $maxSpecDepth = self::DEFAULT_MAX_SPEC_DEPTH,
        ?PregExecutor $pregExecutor = null,
    ) {
        parent::__construct($deprecationLogger, $legacyExplodeDefaults);
        $this->pregExecutor = $pregExecutor ?? new PregExecutor();
        $this->specSizeGuard = new SpecSizeGuard($maxSpecBytes, $maxSpecDepth);
        $this->untrustedYamlGuard = new UntrustedYamlGuard($maxSpecBytes, $maxSpecDepth, $this->pregExecutor);
    }

    #[Override]
    protected function parseContent(string $content): mixed
    {
        $this->untrustedYamlGuard->assertSize($content);

        $this->untrustedYamlGuard->assertInlineDepth($content);

        $this->untrustedYamlGuard->assertNoAnchorBomb($content);

        /** @var mixed $data */
        $data = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);

        $this->specSizeGuard->assertDepth($data);

        return $data;
    }

    #[Override]
    protected function getFormatName(): string
    {
        return 'YAML';
    }
}
