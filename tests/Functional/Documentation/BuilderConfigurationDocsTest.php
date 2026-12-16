<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Functional\Documentation;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Test\Support\DocumentationLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

use function array_map;
use function count;
use function explode;
use function file_get_contents;
use function ltrim;
use function preg_match;
use function sort;
use function sprintf;
use function str_starts_with;
use function trim;

/**
 * @internal
 */
#[CoversClass(OpenApiValidatorBuilder::class)]
final class BuilderConfigurationDocsTest extends TestCase
{
    #[Test]
    public function builder_public_methods_equal_the_documented_method_table(): void
    {
        $expected = self::builderMethodNames();
        $actual = self::documentedMethodNames();

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    private static function builderMethodNames(): array
    {
        $names = [];

        foreach (new ReflectionClass(OpenApiValidatorBuilder::class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (OpenApiValidatorBuilder::class === $method->getDeclaringClass()->getName()) {
                $names[] = $method->getName();
            }
        }

        return $names;
    }

    private static function documentedMethodNames(): array
    {
        return array_map(
            self::methodNameFromToken(...),
            self::methodTableTokens(self::configurationDocument()),
        );
    }

    private static function configurationDocument(): string
    {
        $document = file_get_contents(DocumentationLocator::path('docs/reference/configuration.md'));

        self::assertIsString($document);

        return $document;
    }

    private static function methodTableTokens(string $document): array
    {
        $tokens = [];
        $lines = explode("\n", $document);
        $count = count($lines);
        $index = 0;

        while ($index < $count) {
            if ('Method' !== self::firstTableCell($lines[$index])) {
                $index++;

                continue;
            }

            $index += 2;

            while ($index < $count && self::isTableRow($lines[$index])) {
                $tokens[] = self::firstTableCell($lines[$index]);
                $index++;
            }
        }

        return $tokens;
    }

    private static function isTableRow(string $line): bool
    {
        return str_starts_with(ltrim($line), '|');
    }

    private static function firstTableCell(string $line): string
    {
        $cells = explode('|', trim($line));

        return trim($cells[1] ?? '');
    }

    private static function methodNameFromToken(string $token): string
    {
        $matched = preg_match('/^`(?<name>[a-zA-Z_][a-zA-Z0-9_]*)\(\)`$/', $token, $matches);

        self::assertSame(1, $matched, sprintf('Method table token must have the `name()` form, got: %s', $token));

        return $matches['name'];
    }
}
