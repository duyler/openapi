<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Schema\Exception\DocumentParseException;
use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use Duyler\OpenApi\Validator\PregExecutor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function hrtime;
use function implode;
use function sprintf;

use const PHP_FLOAT_MAX;

/**
 * @internal
 */
final class YamlAliasChainExpansionTest extends TestCase
{
    private const int MEASURE_ITERATIONS = 5;

    private const float REJECT_SCALE_FACTOR = 20.0;

    private const string CLEAN_SPEC = <<<'YAML'
openapi: 3.1.0
info: {title: clean, version: 1.0.0}
paths: {}
components:
  schemas:
    Local:
      type: object
      properties:
        id:
          type: string
YAML;

    #[Test]
    public function chain_bomb_with_expansion_above_cap_is_rejected_on_build(): void
    {
        $yaml = $this->buildBranchingChain(8, 10);

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage(
            'YAML anchor bomb detected: alias chain expansion too large (actual: 10000000, cap: 1000000)',
        );

        OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
    }

    #[Test]
    public function deeper_chain_bomb_reject_reports_truncated_estimate(): void
    {
        $yaml = $this->buildBranchingChain(9, 10);

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage(
            'YAML anchor bomb detected: alias chain expansion too large (actual: 10000000, cap: 1000000)',
        );

        OpenApiValidatorBuilder::create()->fromYamlString($yaml)->build();
    }

    #[Test]
    #[DataProvider('legitBranchingDepthProvider')]
    public function legit_spec_with_shallow_branching_anchor_chain_builds(int $levels): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString($this->buildLegitSpec($levels))
            ->build();

        self::assertSame('3.1.0', $validator->getDocument()->openapi);
    }

    public static function legitBranchingDepthProvider(): iterable
    {
        return [
            'three levels' => [3],
            'four levels' => [4],
            'five levels' => [5],
        ];
    }

    #[Test]
    public function registered_document_with_chain_bomb_is_refused_with_guard_exception_as_cause(): void
    {
        $builder = OpenApiValidatorBuilder::create()->fromYamlString(self::CLEAN_SPEC);

        try {
            $builder->withDocument('urn:chain:bomb.yaml', $this->buildBranchingChain(8, 10));
            $builder->build();

            self::fail('Registered chain-bomb document must be refused.');
        } catch (DocumentParseException $exception) {
            self::assertSame('urn:chain:bomb.yaml', $exception->retrievalUri);

            $cause = $exception->getPrevious();

            self::assertInstanceOf(SpecTooLargeException::class, $cause);
            self::assertStringContainsString(
                'alias chain expansion too large (actual: 10000000, cap: 1000000)',
                $cause->getMessage(),
            );
        }
    }

    #[Test]
    public function chain_bomb_reject_time_does_not_degrade_with_chain_depth(): void
    {
        $shallower = $this->measureRejected($this->buildBranchingChain(8, 10));
        $deeper = $this->measureRejected($this->buildBranchingChain(10, 10));

        self::assertLessThanOrEqual(
            $shallower * self::REJECT_SCALE_FACTOR,
            $deeper,
            sprintf(
                'Deeper chain-bomb reject must stay within %sx of the shallower reject (%.3fms -> %.3fms)',
                self::REJECT_SCALE_FACTOR,
                $shallower,
                $deeper,
            ),
        );
    }

    private function measureRejected(string $yaml): float
    {
        $guard = new UntrustedYamlGuard(1_048_576, 100, new PregExecutor());
        $bestMs = PHP_FLOAT_MAX;

        for ($iteration = 0; $iteration < self::MEASURE_ITERATIONS; ++$iteration) {
            $start = hrtime(true);

            try {
                $guard->assertNoAnchorBomb($yaml);
            } catch (SpecTooLargeException) {
                $elapsedMs = (hrtime(true) - $start) / 1_000_000;

                if ($elapsedMs < $bestMs) {
                    $bestMs = $elapsedMs;
                }

                continue;
            }

            self::fail('Chain-bomb payload must be rejected by the alias expansion cap');
        }

        return $bestMs;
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

    private function buildLegitSpec(int $levels): string
    {
        $lines = [
            'openapi: 3.1.0',
            'info: {title: legit, version: 1.0.0}',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        $lines[] = "    s{$levels}: &a{$levels}";
        $lines[] = '      type: string';
        for ($i = $levels - 1; $i >= 1; --$i) {
            $lines[] = "    s{$i}: &a{$i}";
            $lines[] = '      type: object';
            $lines[] = '      properties:';
            for ($j = 0; $j < 2; ++$j) {
                $lines[] = "        p{$j}: *a" . ($i + 1);
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
