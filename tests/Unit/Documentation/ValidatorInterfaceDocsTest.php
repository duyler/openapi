<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Test\Support\DocumentationLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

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
#[CoversClass(OpenApiValidatorInterface::class)]
final class ValidatorInterfaceDocsTest extends TestCase
{
    #[Test]
    public function validator_interface_methods_equal_the_documented_method_table(): void
    {
        $expected = self::interfaceMethodNames();
        $actual = self::documentedMethodNames();

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    private static function interfaceMethodNames(): array
    {
        $names = [];

        foreach (new ReflectionClass(OpenApiValidatorInterface::class)->getMethods() as $method) {
            $names[] = $method->getName();
        }

        return $names;
    }

    private static function documentedMethodNames(): array
    {
        return array_map(
            self::methodNameFromToken(...),
            self::methodTableTokens(self::gettingStartedDocument()),
        );
    }

    private static function gettingStartedDocument(): string
    {
        $document = file_get_contents(DocumentationLocator::path('docs/getting-started.md'));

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
        $matched = preg_match('/^`(?<name>[a-zA-Z_][a-zA-Z0-9_]*)\(/', $token, $matches);

        self::assertSame(1, $matched, sprintf('Method table token must have the `name(...)` form, got: %s', $token));

        return $matches['name'];
    }
}
