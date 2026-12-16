<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\Test\Support\DocumentationLocator;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function array_any;
use function array_diff;
use function array_map;
use function array_shift;
use function array_values;
use function dirname;
use function explode;
use function file;
use function in_array;
use function ltrim;
use function mb_strtolower;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function realpath;
use function rtrim;
use function sort;
use function sprintf;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

use const PREG_SET_ORDER;

/**
 * @internal
 */
final class DocsLinkIntegrityTest extends TestCase
{
    #[Test]
    public function every_relative_link_points_to_an_existing_file(): void
    {
        self::assertSame([], self::brokenFileLinks());
    }

    #[Test]
    public function every_explicit_anchor_resolves_in_the_target_document(): void
    {
        self::assertSame([], self::brokenAnchors());
    }

    #[Test]
    public function every_document_is_reachable_from_the_root_readme(): void
    {
        self::assertSame([], self::unreachableDocs());
    }

    #[Test]
    public function headings_are_unique_within_each_document(): void
    {
        self::assertSame([], self::duplicateHeadingSlugs());
    }

    private static function brokenFileLinks(): array
    {
        $broken = [];

        foreach (self::documentationFiles() as $pathname) {
            foreach (self::linksOutsideCodeFences($pathname) as $link) {
                $target = $link['target'];

                if (self::isExternalTarget($target) || str_starts_with($target, '#')) {
                    continue;
                }

                if (false === realpath(dirname($pathname) . '/' . self::pathPart($target))) {
                    $broken[] = sprintf('%s:%d -> %s', self::relativeToRoot($pathname), $link['line'], $target);
                }
            }
        }

        return $broken;
    }

    private static function brokenAnchors(): array
    {
        $broken = [];

        foreach (self::documentationFiles() as $pathname) {
            foreach (self::linksOutsideCodeFences($pathname) as $link) {
                if ($link['image'] || self::isExternalTarget($link['target'])) {
                    continue;
                }

                $anchor = self::anchorOf($pathname, $link['target']);

                if (null === $anchor) {
                    continue;
                }

                if (!in_array($anchor[1], self::headingSlugs($anchor[0]), true)) {
                    $broken[] = sprintf(
                        '%s:%d -> %s (missing anchor %s)',
                        self::relativeToRoot($pathname),
                        $link['line'],
                        $link['target'],
                        $anchor[1],
                    );
                }
            }
        }

        return $broken;
    }

    private static function unreachableDocs(): array
    {
        $docsRoot = (string) realpath(DocumentationLocator::path('docs'));
        $queue = [(string) realpath(DocumentationLocator::path('README.md'))];
        $visited = [];

        while ([] !== $queue) {
            $pathname = array_shift($queue);

            if (in_array($pathname, $visited, true)) {
                continue;
            }

            $visited[] = $pathname;

            foreach (self::linksOutsideCodeFences($pathname) as $link) {
                $target = $link['target'];

                if ($link['image'] || self::isExternalTarget($target) || str_starts_with($target, '#')) {
                    continue;
                }

                $resolved = realpath(dirname($pathname) . '/' . self::pathPart($target));

                if (false === $resolved
                    || !str_ends_with($resolved, '.md')
                    || !str_starts_with($resolved, $docsRoot . '/')
                ) {
                    continue;
                }

                $queue[] = $resolved;
            }
        }

        $unreachable = array_map(
            self::relativeToRoot(...),
            array_diff(self::documentationFiles(), $visited),
        );
        sort($unreachable);

        return array_values($unreachable);
    }

    private static function duplicateHeadingSlugs(): array
    {
        $duplicates = [];

        foreach (self::documentationFiles() as $pathname) {
            $firstLines = [];

            foreach (self::linesOutsideCodeFences($pathname) as $lineNumber => $line) {
                $text = self::headingText($line);

                if (null === $text) {
                    continue;
                }

                $slug = self::slug($text);

                if (isset($firstLines[$slug])) {
                    $duplicates[] = sprintf(
                        '%s:%d duplicates the heading of line %d (%s)',
                        self::relativeToRoot($pathname),
                        $lineNumber,
                        $firstLines[$slug],
                        $slug,
                    );

                    continue;
                }

                $firstLines[$slug] = $lineNumber;
            }
        }

        return $duplicates;
    }

    private static function anchorOf(string $pathname, string $target): ?array
    {
        if (str_starts_with($target, '#')) {
            $anchor = substr($target, 1);

            return '' === $anchor ? null : [$pathname, $anchor];
        }

        $anchor = self::anchorPart($target);

        if ('' === $anchor) {
            return null;
        }

        $resolved = realpath(dirname($pathname) . '/' . self::pathPart($target));

        if (false === $resolved || !str_ends_with($resolved, '.md')) {
            return null;
        }

        return [$resolved, $anchor];
    }

    private static function linksOutsideCodeFences(string $pathname): array
    {
        $links = [];

        foreach (self::linesOutsideCodeFences($pathname) as $lineNumber => $line) {
            preg_match_all('/(!?)\[[^\]]*\]\(([^)\s]+)\)/', $line, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $links[] = [
                    'line' => $lineNumber,
                    'target' => $match[2],
                    'image' => '' !== $match[1],
                ];
            }
        }

        return $links;
    }

    private static function linesOutsideCodeFences(string $pathname): array
    {
        $lines = file($pathname);
        self::assertIsArray($lines);

        $visible = [];
        $inFence = false;

        foreach ($lines as $index => $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inFence = !$inFence;

                continue;
            }

            if ($inFence) {
                continue;
            }

            $visible[$index + 1] = $line;
        }

        return $visible;
    }

    private static function headingSlugs(string $pathname): array
    {
        $slugs = [];

        foreach (self::linesOutsideCodeFences($pathname) as $line) {
            $text = self::headingText($line);

            if (null !== $text) {
                $slugs[] = self::slug($text);
            }
        }

        return $slugs;
    }

    private static function headingText(string $line): ?string
    {
        if (1 !== preg_match('/^#{1,6} (?<text>.*)$/', rtrim($line), $matches)) {
            return null;
        }

        $text = trim($matches['text']);

        return '' === $text ? null : $text;
    }

    private static function slug(string $heading): string
    {
        $stripped = (string) preg_replace('/[^\p{L}\p{M}\p{N}_ -]/u', '', mb_strtolower($heading, 'UTF-8'));

        return str_replace(' ', '-', $stripped);
    }

    private static function documentationFiles(): array
    {
        $files = [(string) realpath(DocumentationLocator::path('README.md'))];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(DocumentationLocator::path('docs'), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile() && 'md' === $fileInfo->getExtension()) {
                $files[] = (string) realpath($fileInfo->getPathname());
            }
        }

        sort($files);

        return $files;
    }

    private static function isExternalTarget(string $target): bool
    {
        return array_any(
            ['http://', 'https://', 'mailto:'],
            static fn(string $scheme): bool => str_starts_with($target, $scheme),
        );
    }

    private static function pathPart(string $target): string
    {
        return explode('#', $target)[0];
    }

    private static function anchorPart(string $target): string
    {
        return explode('#', $target)[1] ?? '';
    }

    private static function relativeToRoot(string $pathname): string
    {
        $root = (string) realpath(dirname(DocumentationLocator::path('README.md')));

        return str_starts_with($pathname, $root . '/')
            ? substr($pathname, strlen($root) + 1)
            : $pathname;
    }
}
