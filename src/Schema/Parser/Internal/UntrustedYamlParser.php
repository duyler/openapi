<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Schema\Parser\Internal;

use Duyler\Yaml\Exception\UnsupportedTagException;
use Duyler\Yaml\ParseConfig;
use Duyler\Yaml\TaggedValue;
use Duyler\Yaml\Yaml;

use function is_array;

/** @internal */
final readonly class UntrustedYamlParser
{
    public const int MAX_PARSE_DEPTH = 128;

    public const int MAX_PARSE_ALIASES = 128;

    public function parse(string $content): mixed
    {
        $data = Yaml::parse(
            $content,
            new ParseConfig(maxDepth: self::MAX_PARSE_DEPTH, maxAliases: self::MAX_PARSE_ALIASES),
        );

        return $this->assertNoTaggedValues($data);
    }

    private function assertNoTaggedValues(mixed $data): mixed
    {
        if ($data instanceof TaggedValue) {
            throw new UnsupportedTagException('Custom YAML tags are not supported', 0, 0);
        }

        if (is_array($data)) {
            /** @var mixed $value */
            foreach ($data as $value) {
                $this->assertNoTaggedValues($value);
            }
        }

        return $data;
    }
}
