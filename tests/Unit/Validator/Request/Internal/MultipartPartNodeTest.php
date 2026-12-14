<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Request\Internal;

use Duyler\OpenApi\Validator\Request\Internal\MultipartPartNode;
use Duyler\OpenApi\Validator\Request\Internal\MultipartPartNodeKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MultipartPartNode::class)]
#[CoversClass(MultipartPartNodeKind::class)]
final class MultipartPartNodeTest extends TestCase
{
    #[Test]
    public function leaf_keeps_children_empty_and_carries_the_passed_value(): void
    {
        $node = MultipartPartNode::leaf(
            headers: ['content-type' => 'text/plain'],
            content: 'report',
            value: 'report',
        );

        self::assertSame(MultipartPartNodeKind::Leaf, $node->kind);
        self::assertSame([], $node->children);
        self::assertSame('report', $node->value);
    }

    #[Test]
    public function named_level_keeps_children_empty_and_carries_the_name_value_map(): void
    {
        $node = MultipartPartNode::nestedNamed(
            headers: ['content-type' => 'multipart/form-data'],
            content: 'body',
            value: ['title' => 'report', 'count' => '2'],
        );

        self::assertSame(MultipartPartNodeKind::NamedLevel, $node->kind);
        self::assertSame([], $node->children);
        self::assertSame(['title' => 'report', 'count' => '2'], $node->value);
    }

    #[Test]
    public function positional_level_mirrors_child_values_in_body_order(): void
    {
        $children = [
            MultipartPartNode::leaf(headers: [], content: 'first', value: 'first'),
            MultipartPartNode::leaf(headers: [], content: 'second', value: 'second'),
        ];

        $node = MultipartPartNode::nestedPositional(
            headers: ['content-type' => 'multipart/mixed'],
            content: 'body',
            children: $children,
        );

        self::assertSame(MultipartPartNodeKind::PositionalLevel, $node->kind);
        self::assertSame($children, $node->children);
        self::assertSame(['first', 'second'], $node->value);
    }

    #[Test]
    public function nested_levels_inside_children_mirror_their_values_recursively(): void
    {
        $leaf = MultipartPartNode::leaf(headers: [], content: 'raw', value: 'raw');
        $named = MultipartPartNode::nestedNamed(
            headers: [],
            content: 'named body',
            value: ['title' => 'report'],
        );
        $children = [$leaf, $named];

        $node = MultipartPartNode::nestedPositional(
            headers: ['content-type' => 'multipart/mixed'],
            content: 'outer body',
            children: $children,
        );

        self::assertSame(MultipartPartNodeKind::PositionalLevel, $node->kind);
        self::assertSame(MultipartPartNodeKind::NamedLevel, $node->children[1]->kind);
        self::assertSame($children, $node->children);
        self::assertSame(['raw', ['title' => 'report']], $node->value);
        self::assertSame(['title' => 'report'], $node->children[1]->value);
        self::assertSame([], $node->children[1]->children);
    }
}
