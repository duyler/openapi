<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Validator\Exception\InvalidFormatException;
use Duyler\OpenApi\Validator\Format\String\UriTemplateValidator;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function hrtime;
use function sprintf;
use function str_repeat;

use const PHP_FLOAT_MAX;

/**
 * @internal
 */
#[CoversClass(UriTemplateValidator::class)]
final class UriTemplateLongLiteralPerfTest extends TestCase
{
    private const int MEASURE_ITERATIONS = 5;

    private const float LINEAR_SCALE_FACTOR = 3.0;

    private const float REJECT_SCALE_FACTOR = 30.0;

    private const float EXPRESSION_REJECT_SCALE_FACTOR = 25.0;

    private UriTemplateValidator $validator;

    #[Override]
    protected function setUp(): void
    {
        $this->validator = new UriTemplateValidator();
    }

    #[Test]
    public function literal_exceeding_cap_is_rejected(): void
    {
        $this->expectException(InvalidFormatException::class);
        $this->expectExceptionMessage('URI template literal exceeds maximum length (8192)');
        $this->validator->validate(str_repeat('a', 160_000));
    }

    #[Test]
    public function literal_after_expression_is_accepted(): void
    {
        $elapsedMs = $this->measureAccepted('{var}' . str_repeat('b', 100));

        self::assertGreaterThan(0.0, $elapsedMs);
    }

    #[Test]
    public function valid_payload_time_scales_linearly_with_literal_size(): void
    {
        $n = str_repeat('a', 4096) . '{x}' . str_repeat('c', 4096);
        $n2 = str_repeat('a', 8192) . '{x}' . str_repeat('c', 8192);

        $single = $this->measureAccepted($n);
        $double = $this->measureAccepted($n2);

        self::assertLessThanOrEqual(
            $single * self::LINEAR_SCALE_FACTOR,
            $double,
            sprintf('Doubling literal size must not more than triple validation time (%.3fms -> %.3fms)', $single, $double),
        );
    }

    #[Test]
    public function over_cap_reject_time_does_not_degrade_quadratically(): void
    {
        $reject16 = str_repeat('a', 16_000);
        $reject160 = str_repeat('a', 160_000);

        $small = $this->measureRejected($reject16);
        $large = $this->measureRejected($reject160);

        self::assertLessThanOrEqual(
            $small * self::REJECT_SCALE_FACTOR,
            $large,
            sprintf('Rejecting 160KB literal must stay within quadratic-free scaling of 16KB reject (%.3fms -> %.3fms)', $small, $large),
        );
    }

    #[Test]
    public function over_cap_literal_after_expression_is_rejected(): void
    {
        $this->expectException(InvalidFormatException::class);
        $this->expectExceptionMessage('URI template literal exceeds maximum length (8192)');
        $this->validator->validate('{var}' . str_repeat('a', 16_000));
    }

    #[Test]
    public function expression_exceeding_cap_is_rejected(): void
    {
        $this->expectException(InvalidFormatException::class);
        $this->expectExceptionMessage('URI template expression exceeds maximum length (8192)');
        $this->validator->validate('{' . str_repeat('a', 16_000) . '}');
    }

    #[Test]
    public function valid_expression_time_scales_linearly_with_expression_size(): void
    {
        $single = $this->measureAccepted('{' . str_repeat('a', 2048) . '}');
        $double = $this->measureAccepted('{' . str_repeat('a', 4096) . '}');

        self::assertLessThanOrEqual(
            $single * self::LINEAR_SCALE_FACTOR,
            $double,
            sprintf('Doubling expression size must not more than triple validation time (%.3fms -> %.3fms)', $single, $double),
        );
    }

    #[Test]
    public function over_cap_expression_reject_time_does_not_degrade_quadratically(): void
    {
        $small = $this->measureRejected('{' . str_repeat('a', 50_000) . '}');
        $large = $this->measureRejected('{' . str_repeat('a', 400_000) . '}');

        self::assertLessThanOrEqual(
            $small * self::EXPRESSION_REJECT_SCALE_FACTOR,
            $large,
            sprintf('Rejecting a 400KB expression must stay within quadratic-free scaling of a 50KB reject (%.3fms -> %.3fms)', $small, $large),
        );
    }

    #[Test]
    public function dotted_expression_is_accepted_within_cap(): void
    {
        $elapsedMs = $this->measureAccepted('{' . str_repeat('a.', 4000) . 'a}');

        self::assertGreaterThan(0.0, $elapsedMs);
    }

    #[Test]
    public function dotted_expression_time_scales_linearly_with_expression_size(): void
    {
        $single = $this->measureAccepted('{' . str_repeat('a.', 2000) . 'a}');
        $double = $this->measureAccepted('{' . str_repeat('a.', 4000) . 'a}');

        self::assertLessThanOrEqual(
            $single * self::LINEAR_SCALE_FACTOR,
            $double,
            sprintf('Doubling dotted-expression size must not more than triple validation time (%.3fms -> %.3fms)', $single, $double),
        );
    }

    private function measureAccepted(string $template): float
    {
        $bestMs = PHP_FLOAT_MAX;

        for ($iteration = 0; $iteration < self::MEASURE_ITERATIONS; $iteration++) {
            $start = hrtime(true);

            try {
                $this->validator->validate($template);
            } catch (InvalidFormatException $exception) {
                self::fail(sprintf('Template must validate, got: %s', $exception->getMessage()));
            }

            $elapsedMs = (hrtime(true) - $start) / 1_000_000;

            if ($elapsedMs < $bestMs) {
                $bestMs = $elapsedMs;
            }
        }

        return $bestMs;
    }

    private function measureRejected(string $template): float
    {
        $bestMs = PHP_FLOAT_MAX;

        for ($iteration = 0; $iteration < self::MEASURE_ITERATIONS; $iteration++) {
            $start = hrtime(true);

            try {
                $this->validator->validate($template);
            } catch (InvalidFormatException) {
                $elapsedMs = (hrtime(true) - $start) / 1_000_000;

                if ($elapsedMs < $bestMs) {
                    $bestMs = $elapsedMs;
                }

                continue;
            }

            self::fail('Template must be rejected by the length cap');
        }

        return $bestMs;
    }
}
