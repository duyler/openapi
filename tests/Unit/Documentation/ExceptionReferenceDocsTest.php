<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Test\Support\DocumentationLocator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use FilesystemIterator;
use ReflectionClass;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_diff;
use function basename;
use function count;
use function explode;
use function file_get_contents;
use function implode;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function rtrim;
use function sort;
use function sprintf;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * @internal
 */
final class ExceptionReferenceDocsTest extends TestCase
{
    #[Test]
    public function the_exception_reference_tables_match_the_library_concrete_exception_classes(): void
    {
        $expected = self::libraryExceptionClassNames();
        $actual = self::documentedClassNames();

        self::assertSame($expected, $actual);
    }

    #[Test]
    public function exceptions_without_the_sanitizing_override_are_named_in_the_sanitization_paragraph(): void
    {
        $expected = self::libraryExceptionClassNamesWithoutToStringOverride();

        if ([] === $expected) {
            $matched = preg_match('/\bexcept\b/', self::sanitizationSection());

            self::assertSame(
                0,
                $matched,
                'The Sanitization section must not carry an "except" clause while every library exception overrides __toString().',
            );

            return;
        }

        $actual = self::sanitizationParagraphExceptList();

        self::assertSame(
            $expected,
            $actual,
            sprintf(
                'Classes without a sanitizing __toString() override must be named in the Sanitization paragraph; not named: [%s]; named in vain: [%s]',
                implode(', ', array_diff($expected, $actual)),
                implode(', ', array_diff($actual, $expected)),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private static function libraryExceptionClassNames(): array
    {
        $names = [];

        foreach (self::exceptionFiles() as $file) {
            $reflection = new ReflectionClass(self::fqcnFromPath($file));

            if ($reflection->isInterface() || $reflection->isAbstract() || $reflection->isTrait()) {
                continue;
            }

            $names[] = basename($file, '.php');
        }

        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function libraryExceptionClassNamesWithoutToStringOverride(): array
    {
        $names = [];

        foreach (self::exceptionFiles() as $file) {
            $reflection = new ReflectionClass(self::fqcnFromPath($file));

            if ($reflection->isInterface() || $reflection->isAbstract() || $reflection->isTrait()) {
                continue;
            }

            $declaringClass = $reflection->getMethod('__toString')->getDeclaringClass()->getName();

            if (!str_starts_with($declaringClass, 'Duyler\\OpenApi\\')) {
                $names[] = basename($file, '.php');
            }
        }

        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private static function exceptionFiles(): array
    {
        $files = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(DocumentationLocator::path('src'), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && self::isExceptionFileName($file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private static function isExceptionFileName(string $filename): bool
    {
        return str_ends_with($filename, 'Exception.php') || str_ends_with($filename, 'Error.php');
    }

    private static function fqcnFromPath(string $path): string
    {
        $relativePath = substr($path, strlen(DocumentationLocator::path('src')) + 1, -4);

        return 'Duyler\\OpenApi\\' . str_replace('/', '\\', $relativePath);
    }

    /**
     * @return list<string>
     */
    private static function documentedClassNames(): array
    {
        $lines = explode("\n", self::exceptionsDocument());
        $count = count($lines);
        $names = [];
        $index = 0;

        while ($index < $count) {
            if (!self::isClassTableHeader($lines[$index])) {
                $index++;

                continue;
            }

            $index += 2;

            while ($index < $count && self::isTableRow($lines[$index])) {
                $names[] = self::classNameFromCell(self::firstTableCell($lines[$index]));
                $index++;
            }
        }

        sort($names);

        return $names;
    }

    private static function isClassTableHeader(string $line): bool
    {
        $header = self::firstTableCell($line);

        return 'Error Type' === $header || 'Exception' === $header;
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

    private static function classNameFromCell(string $cell): string
    {
        $matched = preg_match('/^`(?<class>[A-Za-z0-9]+)`$/', $cell, $matches);

        self::assertSame(1, $matched, sprintf('Exception table token must have the `ClassName` form, got: %s', $cell));

        return $matches['class'];
    }

    /**
     * @return list<string>
     */
    private static function sanitizationParagraphExceptList(): array
    {
        $matched = preg_match('/\bexcept\b(?<tail>[^.]+)/', self::sanitizationSection(), $matches);

        self::assertSame(1, $matched, 'The Sanitization section must name its exceptions in one sentence after the word "except".');

        $matched = preg_match_all('/`(?<class>[A-Za-z0-9]+)`/', $matches['tail'], $tokenMatches);

        self::assertGreaterThan(0, $matched, 'The Sanitization "except" sentence must carry at least one class token.');

        $names = $tokenMatches['class'];

        sort($names);

        return $names;
    }

    private static function sanitizationSection(): string
    {
        $lines = explode("\n", self::exceptionsDocument());
        $sectionLines = [];
        $inSection = false;

        foreach ($lines as $line) {
            if (str_starts_with($line, '## ')) {
                if ($inSection) {
                    break;
                }

                $inSection = '## Sanitization' === rtrim($line);

                continue;
            }

            if ($inSection) {
                $sectionLines[] = $line;
            }
        }

        return implode("\n", $sectionLines);
    }

    private static function exceptionsDocument(): string
    {
        $document = file_get_contents(DocumentationLocator::path('docs/reference/exceptions.md'));

        self::assertIsString($document);

        return $document;
    }
}
