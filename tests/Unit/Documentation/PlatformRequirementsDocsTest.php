<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Test\Support\DocumentationLocator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_keys;
use function array_unique;
use function file_get_contents;
use function json_decode;
use function preg_match_all;
use function sort;
use function str_starts_with;

use const JSON_THROW_ON_ERROR;

/**
 * @internal
 */
final class PlatformRequirementsDocsTest extends TestCase
{
    #[Test]
    public function required_php_extensions_equal_the_documented_extension_tokens(): void
    {
        $expected = self::composerRequiredExtensions();
        $actual = self::documentedExtensionTokens();

        self::assertSame($expected, $actual);
    }

    private static function composerRequiredExtensions(): array
    {
        $composer = json_decode(
            file_get_contents(DocumentationLocator::path('composer.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($composer);

        $require = $composer['require'] ?? [];
        $extensions = array_filter(
            array_keys($require),
            static fn(string $package): bool => str_starts_with($package, 'ext-'),
        );
        sort($extensions);

        return $extensions;
    }

    private static function documentedExtensionTokens(): array
    {
        $document = file_get_contents(DocumentationLocator::path('docs/reference/requirements.md'));

        self::assertIsString($document);

        preg_match_all('/`(ext-[a-z]+)`/', $document, $matches);

        $tokens = array_unique($matches[1]);
        sort($tokens);

        return $tokens;
    }
}
