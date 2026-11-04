<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function memory_get_usage;
use function sprintf;
use function str_repeat;

/**
 * @internal
 */
final class YamlInlineDepthPreScanTest extends TestCase
{
    #[Test]
    public function cve_inline_nesting_bomb_is_rejected_before_yaml_parse_without_oom(): void
    {
        $yaml = "openapi: 3.1.0\ninfo:\n  title: deep\n  version: 1.0.0\npaths: {}\nx-bomb: "
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . "\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 100001, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }

    #[Test]
    public function flow_bomb_hidden_behind_mid_token_hash_is_rejected_before_yaml_parse(): void
    {
        $yaml = "openapi: 3.1.0\ninfo:\n  title: hash trick\n  version: 1.0.0\npaths: {}\nx-bomb: [a#b,"
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . "]\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 100002, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }

    #[Test]
    public function plain_value_apostrophe_bomb_is_rejected_before_yaml_parse(): void
    {
        $yaml = "openapi: 3.1.0\ninfo:\n  title: apostrophe trick\n  version: 1.0.0\npaths: {}\n"
            . "x-note: don't stop the scan\ny-bomb: "
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . "\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 100001, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }

    #[Test]
    public function deep_json_example_inside_block_scalar_is_accepted(): void
    {
        $json = str_repeat('[', 120) . '1' . str_repeat(']', 120);
        $yaml = "openapi: 3.1.0\ninfo:\n  title: legit\n  version: 1.0.0\npaths: {}\n"
            . "components:\n  schemas:\n    E:\n      description: |\n        example " . $json . "\n";

        $validator = OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();

        $this->assertInstanceOf(OpenApiValidatorInterface::class, $validator);
    }

    #[Test]
    public function deep_json_example_inside_quoted_scalar_is_accepted(): void
    {
        $json = str_repeat('[', 120) . '1' . str_repeat(']', 120);
        $yaml = "openapi: 3.1.0\ninfo:\n  title: legit\n  version: 1.0.0\npaths: {}\n"
            . "components:\n  schemas:\n    E:\n      description: 'example " . $json . "'\n";

        $validator = OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();

        $this->assertInstanceOf(OpenApiValidatorInterface::class, $validator);
    }

    #[Test]
    public function json_spec_path_is_not_subject_to_the_yaml_inline_depth_prescan(): void
    {
        $json = str_repeat('[', 120) . '1' . str_repeat(']', 120);
        $spec = '{"openapi":"3.1.0","info":{"title":"json control","version":"1.0.0","description":"'
            . $json . '"},"paths":{}}';

        $validator = OpenApiValidatorBuilder::create()->fromJsonString($spec)->build();

        $this->assertInstanceOf(OpenApiValidatorInterface::class, $validator);
    }

    #[Test]
    public function json_spec_with_100k_bracket_string_is_accepted_even_when_yaml_would_reject_it(): void
    {
        $spec = '{"openapi":"3.1.0","info":{"title":"json bomb control","version":"1.0.0","description":"'
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . '"},"paths":{}}';

        $validator = OpenApiValidatorBuilder::create()->fromJsonString($spec)->build();

        $this->assertInstanceOf(OpenApiValidatorInterface::class, $validator);
    }

    #[Test]
    public function dash_without_trailing_space_quote_bomb_is_rejected_before_yaml_parse(): void
    {
        $yaml = "openapi: 3.1.0\ninfo: {title: n1a, version: 1.0.0}\npaths: {}\nx-a: a -'\ny: "
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . "\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 100002, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }

    #[Test]
    public function plain_continuation_quote_bomb_is_rejected_before_yaml_parse(): void
    {
        $yaml = "openapi: 3.1.0\ninfo: {title: n1b, version: 1.0.0}\npaths: {}\nx-note: some plain value\n' cont "
            . str_repeat('[', 100_000) . "\ny: "
            . str_repeat('[', 100_000) . str_repeat(']', 100_000) . "\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 200002, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }

    #[Test]
    public function block_header_inside_flow_continuation_bomb_is_rejected_before_yaml_parse(): void
    {
        $yaml = "openapi: 3.1.0\ninfo: {title: n1c, version: 1.0.0}\npaths: {}\nx-flow: [a,\n- |\n  deep: "
            . str_repeat('[', 100_000) . "\n";

        $before = memory_get_usage();

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML flow bomb detected: too many flow indicators (actual: 100003, cap: 20000)');

        try {
            OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
        } finally {
            $delta = memory_get_usage() - $before;

            $this->assertLessThan(
                20 * 1024 * 1024,
                $delta,
                sprintf('Pre-scan must reject the payload without materializing it; memory delta: %.2f MB.', $delta / 1024 / 1024),
            );
        }
    }
}
