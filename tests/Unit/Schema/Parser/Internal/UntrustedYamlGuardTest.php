<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Schema\Parser\Internal;

use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use Duyler\OpenApi\Validator\PregExecutor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function chr;
use function count;
use function implode;
use function ord;
use function sprintf;
use function str_repeat;

final class UntrustedYamlGuardTest extends TestCase
{
    private UntrustedYamlGuard $guard;

    protected function setUp(): void
    {
        $this->guard = new UntrustedYamlGuard(1_048_576, 100, new PregExecutor());
    }

    #[Test]
    #[DataProvider('inlineDepthBoundaryProvider')]
    public function inline_flow_depth_boundary(int $brackets, bool $accepted): void
    {
        $content = "openapi: 3.1.0\nx-flow: " . str_repeat('[', $brackets) . "\n";

        if (false === $accepted) {
            $this->expectException(SpecTooLargeException::class);
            $this->expectExceptionMessage(
                sprintf('YAML inline flow nesting too deep (actual: %d, cap: %d)', $brackets, 512),
            );
        }

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    public static function inlineDepthBoundaryProvider(): iterable
    {
        return [
            'depth 511 below cap accepted' => [511, true],
            'depth 512 at cap accepted' => [512, true],
            'depth 513 above cap rejected' => [513, false],
        ];
    }

    #[Test]
    public function curly_brace_nesting_above_cap_rejected(): void
    {
        $content = "openapi: 3.1.0\nx-flow: " . str_repeat('{', 513) . str_repeat('}', 513) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function unbalanced_close_brackets_do_not_push_depth_below_zero(): void
    {
        $content = "openapi: 3.1.0\nx-flow: ]]]]]]\nkey: " . str_repeat('[', 512) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function parentheses_are_not_flow_indicators(): void
    {
        $content = "openapi: 3.1.0\nx-parens: " . str_repeat('(', 5000) . str_repeat(')', 5000) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function single_quoted_json_example_brackets_not_counted(): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\nkey: 'example " . $json . "'\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function escaped_single_quote_inside_single_quoted_scalar_keeps_string_state(): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\nkey: 'it''s example " . $json . "'\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function double_quoted_json_example_brackets_not_counted(): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\nkey: \"example " . $json . "\"\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function escaped_double_quote_inside_double_quoted_scalar_keeps_string_state(): void
    {
        $content = 'openapi: 3.1.0' . "\n" . 'key: "a\"b' . str_repeat('[', 600) . '"' . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function quote_state_carries_across_lines_like_yaml_multiline_scalar(): void
    {
        $content = "openapi: 3.1.0\nkey: \"open\n" . str_repeat('[', 600) . "\"\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function hash_comment_content_is_ignored_entirely(): void
    {
        $content = "openapi: 3.1.0\n# " . str_repeat('[', 600) . "\nkey: value\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function trailing_hash_comment_brackets_not_counted(): void
    {
        $content = "openapi: 3.1.0\nkey: value # " . str_repeat('[', 600) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function block_scalar_json_example_brackets_not_counted(): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\ncomponents:\n  schemas:\n    E:\n      description: |\n        example " . $json . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    #[DataProvider('blockScalarHeaderProvider')]
    public function block_scalar_header_variants_skip_content(string $header): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\nkey: " . $header . "\n  example " . $json . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    public static function blockScalarHeaderProvider(): iterable
    {
        return [
            'literal strip' => ['|'],
            'literal strip chomping indicator' => ['|-'],
            'literal keep chomping indicator' => ['|+'],
            'literal explicit indentation indicator' => ['|2'],
            'literal indentation and chomping' => ['|2-'],
            'folded strip' => ['>'],
            'folded with modifiers' => ['>+2'],
        ];
    }

    #[Test]
    public function counting_resumes_after_block_scalar_dedent(): void
    {
        $json = str_repeat('[', 600) . '1' . str_repeat(']', 600);
        $content = "openapi: 3.1.0\nkey: |\n  example " . $json . "\nnext: " . str_repeat('[', 513) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function depth_is_carried_across_lines_of_multiline_flow(): void
    {
        $content = "openapi: 3.1.0\nkey: " . str_repeat('[', 300) . "\n items: " . str_repeat('[', 213) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function closed_multiline_flow_is_accepted(): void
    {
        $content = "openapi: 3.1.0\nkey: [\n  1,\n  2,\n]\nother: {\n  a: 1\n}\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function unclosed_bracket_in_plain_scalar_sticks_depth_across_lines(): void
    {
        $content = "openapi: 3.1.0\nkey: [unclosed plain scalar\nnext: " . str_repeat('[', 512) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function comparison_operator_in_plain_scalar_is_not_block_scalar_header(): void
    {
        $content = "openapi: 3.1.0\ndescription: a > b with " . str_repeat('[', 5) . " brackets\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function vertical_bar_in_plain_scalar_value_is_not_block_scalar_header(): void
    {
        $content = "openapi: 3.1.0\ndescription: a | b with " . str_repeat('[', 5) . " brackets\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function empty_content_accepted(): void
    {
        $this->guard->assertInlineDepth('');

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function size_violation_is_delegated_to_spec_size_guard_semantics(): void
    {
        $guard = new UntrustedYamlGuard(64, 100, new PregExecutor());

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('Spec payload of 65 bytes exceeds the configured maximum of 64 bytes');

        $guard->assertSize(str_repeat('a', 65));
    }

    #[Test]
    public function size_within_limit_accepted(): void
    {
        $guard = new UntrustedYamlGuard(64, 100, new PregExecutor());

        $guard->assertSize(str_repeat('a', 64));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function anchor_count_at_cap_accepted(): void
    {
        $lines = ['openapi: 3.1.0', 'info:', '  title: anchors', '  version: 1.0.0', 'paths: {}'];
        for ($i = 0; $i < 100; ++$i) {
            $lines[] = "  key{$i}: &anchor{$i} value{$i}";
        }
        $content = implode("\n", $lines) . "\n";

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function anchor_count_above_cap_rejected(): void
    {
        $lines = ['openapi: 3.1.0', 'info:', '  title: anchors', '  version: 1.0.0', 'paths: {}'];
        for ($i = 0; $i < 101; ++$i) {
            $lines[] = "  key{$i}: &anchor{$i} value{$i}";
        }
        $content = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: too many anchors (actual: 101, cap: 100)');

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function alias_count_at_cap_accepted(): void
    {
        $lines = ['openapi: 3.1.0', 'info:', '  title: aliases', '  version: 1.0.0', 'paths: {}', 'root: &base', '  a: 1'];
        for ($i = 0; $i < 1000; ++$i) {
            $lines[] = '  - *base';
        }
        $content = implode("\n", $lines) . "\n";

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function alias_count_above_cap_rejected(): void
    {
        $lines = ['openapi: 3.1.0', 'info:', '  title: aliases', '  version: 1.0.0', 'paths: {}', 'root: &base', '  a: 1'];
        for ($i = 0; $i < 1001; ++$i) {
            $lines[] = '  - *base';
        }
        $content = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: too many aliases (actual: 1001, cap: 1000)');

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function alias_chain_depth_at_cap_accepted(): void
    {
        $content = $this->buildAliasChain(10);

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function alias_chain_depth_above_cap_rejected(): void
    {
        $content = $this->buildAliasChain(11);

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep (actual: 11, cap: 10)');

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function anchor_guard_ignores_bracket_like_characters_in_anchor_names(): void
    {
        $content = "openapi: 3.1.0\ninfo:\n  title: punctuation anchor\n  version: 1.0.0\npaths: {}\n"
            . "components:\n  schemas:\n    A: &.a0 [\"x\",\"x\"]\n";

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function cyrillic_anchor_names_are_counted(): void
    {
        $lines = [
            'openapi: 3.1.0',
            'info:',
            '  title: cyrillic anchors',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        $first = 'а';
        $lines[] = "    {$first}: &{$first} [\"x\",\"x\",\"x\",\"x\",\"x\"]";
        $prev = $first;
        foreach (['б', 'в', 'г', 'д', 'е', 'ж', 'з', 'и', 'к', 'л'] as $letter) {
            $lines[] = "    {$letter}: &{$letter} [*{$prev},*{$prev},*{$prev},*{$prev},*{$prev}]";
            $prev = $letter;
        }

        $content = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep (actual: 11, cap: 10)');

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function whitespace_control_character_anchor_names_are_counted(): void
    {
        $lines = [
            'openapi: 3.1.0',
            'info:',
            '  title: whitespace anchors',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        for ($i = 0; $i < 11; ++$i) {
            $name = chr(12) . "n{$i}";
            if (0 === $i) {
                $lines[] = "    schema{$i}: &{$name} [\"x\",\"x\",\"x\",\"x\",\"x\"]";
            } else {
                $prev = chr(12) . 'n' . ($i - 1);
                $lines[] = "    schema{$i}: &{$name} [*{$prev},*{$prev},*{$prev},*{$prev},*{$prev}]";
            }
        }

        $content = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep (actual: 11, cap: 10)');

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function six_branching_alias_levels_with_two_references_each_are_accepted(): void
    {
        $content = $this->buildBranchingChain(7, 2);

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function seven_branching_alias_levels_with_ten_references_each_are_rejected(): void
    {
        $content = $this->buildBranchingChain(8, 10);

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage(
            'YAML anchor bomb detected: alias chain expansion too large (actual: 10000000, cap: 1000000)',
        );

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function branch_product_exactly_at_expansion_cap_is_accepted(): void
    {
        $content = $this->buildBranchingChain(7, 10);

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function branch_product_above_cap_by_single_edge_weight_is_rejected(): void
    {
        $content = $this->buildWeightedChain([11, 10, 10, 10, 10, 10]);

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage(
            'YAML anchor bomb detected: alias chain expansion too large (actual: 1100000, cap: 1000000)',
        );

        $this->guard->assertNoAnchorBomb($content);
    }

    #[Test]
    public function cyclic_anchor_references_terminate_and_are_accepted(): void
    {
        $content = "openapi: 3.1.0\ninfo: {title: cycle, version: 1.0.0}\npaths: {}\n"
            . "root: &a1\n  sub: &a2\n    x: *a1\n    y: *a2\n";

        $this->guard->assertNoAnchorBomb($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function hash_inside_flow_token_does_not_start_a_comment_and_depth_is_counted(): void
    {
        $content = "key: [a#b," . str_repeat('[', 600) . str_repeat(']', 600) . "]\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 601, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function hash_inside_flow_token_does_not_truncate_multiline_flow_scan(): void
    {
        $content = "key: [a#b,\n" . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 601, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function apostrophe_inside_plain_value_does_not_open_quote_state(): void
    {
        $content = "key: don't\nother: " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function double_quote_inside_plain_value_does_not_open_quote_state(): void
    {
        $content = "key: 5\" pad\nother: " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function quote_after_dash_sequence_indicator_still_opens_quote_state(): void
    {
        $content = "items:\n  - 'a " . str_repeat('[', 600) . str_repeat(']', 600) . " b'\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function sequence_item_block_scalar_header_skips_content(): void
    {
        $content = "items:\n  - |\n    example " . str_repeat('[', 600) . str_repeat(']', 600) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function block_scalar_header_with_trailing_comment_skips_content(): void
    {
        $content = "key: | # example block\n  example " . str_repeat('[', 600) . str_repeat(']', 600) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function mid_token_dash_is_not_a_sequence_header_and_following_block_is_counted(): void
    {
        $content = "x- |\n  " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function nested_sequence_dash_keeps_value_position_for_flow_depth(): void
    {
        $content = "- - " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function mid_line_dash_quote_does_not_open_quote_state_and_next_lines_are_counted(): void
    {
        $content = "x-a: a -'\nother: " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function dash_followed_by_text_is_plain_sequence_text_and_does_not_open_quote_state(): void
    {
        $content = "-x' mark\nother: " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 600, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function pipe_after_dash_inside_flow_continuation_is_not_a_block_header_and_flow_is_counted(): void
    {
        $content = "x-flow: [a,\n- |\n  " . str_repeat('[', 600) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 601, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function flow_indicators_above_context_free_cap_are_rejected_even_behind_quote_state(): void
    {
        $content = "x-note: some plain value\n' cont " . str_repeat('[', 20_001) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 20001, cap: 20000)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function flow_indicators_at_context_free_cap_still_reach_the_depth_heuristic(): void
    {
        $content = "key: " . str_repeat('[', 10_000) . str_repeat(']', 10_000) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 10000, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    private function buildBranchingChain(int $levels, int $weight): string
    {
        $lines = ['openapi: 3.1.0', 'info: {title: b, version: 1.0.0}', 'paths: {}'];
        for ($i = 1; $i < $levels; ++$i) {
            $lines[] = "l{$i}: &a{$i}";
            for ($j = 0; $j < $weight; ++$j) {
                $lines[] = "  p{$j}: *a" . ($i + 1);
            }
        }
        $lines[] = "l{$levels}: &a{$levels} leaf";

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<int> $weights
     */
    private function buildWeightedChain(array $weights): string
    {
        $lines = ['openapi: 3.1.0', 'info: {title: b, version: 1.0.0}', 'paths: {}'];
        $levels = count($weights);
        for ($i = 1; $i <= $levels; ++$i) {
            $lines[] = "l{$i}: &a{$i}";
            for ($j = 0; $j < $weights[$i - 1]; ++$j) {
                $lines[] = "  p{$j}: *a" . ($i + 1);
            }
        }
        $lines[] = 'l' . ($levels + 1) . ': &a' . ($levels + 1) . ' leaf';

        return implode("\n", $lines) . "\n";
    }

    private function buildAliasChain(int $levels): string
    {
        $lines = [
            'openapi: 3.1.0',
            'info:',
            '  title: alias chain',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        $first = 'a';
        $lines[] = "    {$first}: &{$first} \"x\"";
        $prev = $first;
        for ($i = 1; $i < $levels; ++$i) {
            $letter = chr(ord('a') + $i);
            $lines[] = "    {$letter}: &{$letter} [*{$prev}]";
            $prev = $letter;
        }

        return implode("\n", $lines) . "\n";
    }
}
