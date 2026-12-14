<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit;

use Duyler\OpenApi\PackageInfo;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function dirname;
use function file_get_contents;
use function preg_match;

/**
 * @internal
 */
final class PackageInfoTest extends TestCase
{
    #[Test]
    public function changelog_first_release_heading_matches_package_version(): void
    {
        $changelog = file_get_contents(dirname(__DIR__, 2) . '/CHANGELOG.md');
        self::assertIsString($changelog);

        $matched = preg_match(
            '/^## \[(?<version>\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?)\]\r?$/m',
            $changelog,
            $matches,
        );

        self::assertSame(1, $matched, 'CHANGELOG.md must contain a "## [x.y.z]" release heading');
        self::assertSame(PackageInfo::VERSION, $matches['version']);
    }

    #[Test]
    public function resides_in_root_namespace(): void
    {
        self::assertSame('Duyler\OpenApi', new ReflectionClass(PackageInfo::class)->getNamespaceName());
    }
}
