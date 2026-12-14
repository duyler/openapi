<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Request\Internal;

use function array_map;

/** @internal */
final readonly class MultipartPartNode
{
    /**
     * @param array<string, string> $headers
     * @param list<self> $children
     */
    private function __construct(
        public readonly MultipartPartNodeKind $kind,
        public readonly array $headers,
        public readonly string $content,
        public readonly array $children,
        public readonly string|bool|int|float|array|null $value,
    ) {}

    /**
     * @param array<string, string> $headers
     */
    public static function leaf(array $headers, string $content, string|bool|int|float|array|null $value): self
    {
        return new self(kind: MultipartPartNodeKind::Leaf, headers: $headers, content: $content, children: [], value: $value);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $value
     */
    public static function nestedNamed(array $headers, string $content, array $value): self
    {
        return new self(kind: MultipartPartNodeKind::NamedLevel, headers: $headers, content: $content, children: [], value: $value);
    }

    /**
     * @param array<string, string> $headers
     * @param list<self> $children
     */
    public static function nestedPositional(array $headers, string $content, array $children): self
    {
        return new self(
            kind: MultipartPartNodeKind::PositionalLevel,
            headers: $headers,
            content: $content,
            children: $children,
            value: array_map(static fn(self $node): string|bool|int|float|array|null => $node->value, $children),
        );
    }
}
