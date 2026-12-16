<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Test\Support\DocumentationLocator;
use Duyler\OpenApi\Validator\Format\BuiltinFormats;
use Duyler\OpenApi\Validator\Format\FormatRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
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
#[CoversClass(BuiltinFormats::class)]
final class BuiltinFormatsDocsTest extends TestCase
{
    #[Test]
    public function builtin_format_registry_equals_the_documented_format_tables(): void
    {
        $registry = BuiltinFormats::create();

        $expected = self::registryFormatNames($registry);
        $actual = self::documentedFormatNames();

        self::assertSame($expected, $actual);
    }

    private static function registryFormatNames(FormatRegistry $registry): array
    {
        $validators = new ReflectionProperty(FormatRegistry::class, 'validators')->getValue($registry);
        self::assertIsArray($validators);

        $names = [];

        foreach ($validators as $formats) {
            self::assertIsArray($formats);

            foreach (array_keys($formats) as $format) {
                $names[] = (string) $format;
            }
        }

        $unique = array_values(array_unique($names));
        sort($unique);

        return $unique;
    }

    private static function documentedFormatNames(): array
    {
        $names = array_map(
            self::formatNameFromToken(...),
            self::formatTableTokens(self::formatsDocument()),
        );
        sort($names);

        return $names;
    }

    private static function formatsDocument(): string
    {
        $document = file_get_contents(DocumentationLocator::path('docs/reference/formats.md'));

        self::assertIsString($document);

        return $document;
    }

    private static function formatTableTokens(string $document): array
    {
        $tokens = [];
        $lines = explode("\n", $document);
        $count = count($lines);
        $index = 0;

        while ($index < $count) {
            if ('Format' !== self::firstTableCell($lines[$index])) {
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

    private static function formatNameFromToken(string $token): string
    {
        $matched = preg_match('/^`(?<name>[a-z][a-z0-9-]*)`$/', $token, $matches);

        self::assertSame(1, $matched, sprintf('Format table token must have the `name` form, got: %s', $token));

        return $matches['name'];
    }
}
