<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Test\Support\DocumentationLocator;
use Duyler\OpenApi\Validator\Schema\KeywordValidatorRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_map;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function file_get_contents;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function sort;
use function sprintf;
use function str_starts_with;
use function trim;

/**
 * @internal
 */
#[CoversClass(KeywordValidatorRegistry::class)]
final class KeywordRegistryDocsTest extends TestCase
{
    #[Test]
    public function keyword_validator_registry_equals_the_documented_keyword_table(): void
    {
        $expected = self::registryKeywordKeys();
        $actual = self::documentedKeywordNames();

        self::assertSame($expected, $actual);
    }

    private static function registryKeywordKeys(): array
    {
        $source = file_get_contents(DocumentationLocator::path('src/Validator/Schema/KeywordValidatorRegistry.php'));

        self::assertIsString($source);

        preg_match_all('/->with\(\'([a-zA-Z]+)\',/', $source, $matches);

        self::assertNotSame([], $matches[1], 'No keyword registration calls found in the registry source');

        $keys = array_values(array_unique($matches[1]));
        sort($keys);

        return $keys;
    }

    private static function documentedKeywordNames(): array
    {
        $names = array_map(
            self::keywordNameFromToken(...),
            self::keywordTableTokens(self::keywordsDocument()),
        );
        sort($names);

        return $names;
    }

    private static function keywordsDocument(): string
    {
        $document = file_get_contents(DocumentationLocator::path('docs/reference/keywords.md'));

        self::assertIsString($document);

        return $document;
    }

    private static function keywordTableTokens(string $document): array
    {
        $tokens = [];
        $lines = explode("\n", $document);
        $count = count($lines);
        $index = 0;

        while ($index < $count) {
            if ('Keyword' !== self::firstTableCell($lines[$index])) {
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

    private static function keywordNameFromToken(string $token): string
    {
        $matched = preg_match('/^`(?<keyword>[a-zA-Z]+)`$/', $token, $matches);

        self::assertSame(1, $matched, sprintf('Keyword table token must have the `keyword` form, got: %s', $token));

        return $matches['keyword'];
    }
}
