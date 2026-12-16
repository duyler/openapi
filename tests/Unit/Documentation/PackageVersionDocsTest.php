<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Documentation;

use Duyler\OpenApi\PackageInfo;
use Duyler\OpenApi\Test\Support\DocumentationLocator;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function dirname;
use function file;
use function preg_match_all;
use function realpath;
use function sort;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * @internal
 */
final class PackageVersionDocsTest extends TestCase
{
    #[Test]
    public function version_mentions_adjacent_to_the_package_name_match_package_info(): void
    {
        self::assertSame([], self::staleVersionLines());
    }

    private static function staleVersionLines(): array
    {
        $stale = [];

        foreach (self::documentFiles() as $pathname) {
            $lines = file($pathname);
            self::assertIsArray($lines);

            foreach ($lines as $index => $line) {
                if (!str_contains($line, 'duyler/openapi')) {
                    continue;
                }

                preg_match_all('/\d+\.\d+\.\d+/', $line, $matches);

                foreach ($matches[0] as $version) {
                    if (PackageInfo::VERSION !== $version) {
                        $stale[] = sprintf(
                            '%s:%d mentions %s instead of %s',
                            self::relativeToRoot($pathname),
                            $index + 1,
                            $version,
                            PackageInfo::VERSION,
                        );
                    }
                }
            }
        }

        return $stale;
    }

    private static function documentFiles(): array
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

    private static function relativeToRoot(string $pathname): string
    {
        $root = (string) realpath(dirname(DocumentationLocator::path('README.md')));

        return str_starts_with($pathname, $root . '/')
            ? substr($pathname, strlen($root) + 1)
            : $pathname;
    }
}
