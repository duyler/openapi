<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema\Exception;

use Duyler\OpenApi\Validator\Schema\Exception\SchemaIdFragmentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaIdFragmentException::class)]
final class SchemaIdFragmentExceptionTest extends TestCase
{
    #[Test]
    public function to_string_returns_only_the_message(): void
    {
        $exception = new SchemaIdFragmentException('https://example.com/schemas/thing#fragment');

        self::assertSame($exception->getMessage(), (string) $exception);
        self::assertStringNotContainsString('Stack trace:', (string) $exception);
        self::assertStringNotContainsString('#0 ', (string) $exception);
    }
}
