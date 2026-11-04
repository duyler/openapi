<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Exception;

use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function sprintf;

final class SpecTooLargeExceptionTest extends TestCase
{
    #[Test]
    public function for_size_reports_actual_payload_and_maximum_with_default_code(): void
    {
        $exception = SpecTooLargeException::forSize(1024, 2048);

        self::assertSame(
            'Spec payload of 2048 bytes exceeds the configured maximum of 1024 bytes',
            $exception->getMessage(),
        );
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_depth_reports_actual_depth_and_maximum_with_default_code(): void
    {
        $exception = SpecTooLargeException::forDepth(120, 100);

        self::assertSame(
            'Spec nesting depth of 120 exceeds the configured maximum of 100',
            $exception->getMessage(),
        );
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_anchor_count_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forAnchorCount(100, 101);

        self::assertSame('YAML anchor bomb detected: too many anchors (actual: 101, cap: 100)', $exception->getMessage());
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_alias_count_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forAliasCount(1000, 1001);

        self::assertSame('YAML anchor bomb detected: too many aliases (actual: 1001, cap: 1000)', $exception->getMessage());
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_alias_depth_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forAliasDepth(10, 11);

        self::assertSame('YAML anchor bomb detected: alias nesting too deep (actual: 11, cap: 10)', $exception->getMessage());
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_alias_expansion_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forAliasExpansion(1_000_000, 1_100_000);

        self::assertSame(
            'YAML anchor bomb detected: alias chain expansion too large (actual: 1100000, cap: 1000000)',
            $exception->getMessage(),
        );
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_inline_depth_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forInlineDepth(512, 600);

        self::assertSame('YAML inline flow nesting too deep (actual: 600, cap: 512)', $exception->getMessage());
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function for_flow_indicator_count_reports_actual_and_cap_with_default_code(): void
    {
        $exception = SpecTooLargeException::forFlowIndicatorCount(20_000, 20_001);

        self::assertSame(
            'YAML flow bomb detected: too many flow indicators (actual: 20001, cap: 20000)',
            $exception->getMessage(),
        );
        self::assertSame(0, $exception->getCode());
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function factories_forward_explicit_code_and_previous(): void
    {
        $previous = new RuntimeException('root cause');

        $inline = SpecTooLargeException::forInlineDepth(512, 600, 7, $previous);
        $expansion = SpecTooLargeException::forAliasExpansion(1_000_000, 1_100_000, 8, $previous);

        self::assertSame(7, $inline->getCode());
        self::assertSame($previous, $inline->getPrevious());
        self::assertSame(
            sprintf('YAML inline flow nesting too deep (actual: %d, cap: %d)', 600, 512),
            $inline->getMessage(),
        );
        self::assertSame(8, $expansion->getCode());
        self::assertSame($previous, $expansion->getPrevious());
        self::assertSame(
            sprintf('YAML anchor bomb detected: alias chain expansion too large (actual: %d, cap: %d)', 1100000, 1000000),
            $expansion->getMessage(),
        );
    }
}
