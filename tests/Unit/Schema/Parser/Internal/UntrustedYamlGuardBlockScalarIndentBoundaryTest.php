<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Schema\Parser\Internal;

use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use Duyler\OpenApi\Validator\PregExecutor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class UntrustedYamlGuardBlockScalarIndentBoundaryTest extends TestCase
{
    private UntrustedYamlGuard $guard;

    protected function setUp(): void
    {
        $this->guard = new UntrustedYamlGuard(1_048_576, 100, new PregExecutor());
    }

    #[Test]
    public function line_at_block_scalar_header_indent_ends_block_and_is_scanned(): void
    {
        $content = "openapi: 3.1.0\nkey: |\n  body text\nnext: " . str_repeat('[', 513) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function line_at_header_indent_without_deeper_body_still_ends_block_and_is_scanned(): void
    {
        $content = "key: |\nnext: " . str_repeat('[', 513) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 513, cap: 512)');

        $this->guard->assertInlineDepth($content);
    }

    #[Test]
    public function deeper_body_line_starting_with_brackets_is_skipped(): void
    {
        $content = "key: |\n  " . str_repeat('[', 600) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function deeper_body_line_after_plain_body_line_is_skipped(): void
    {
        $content = "key: |\n  body text\n  " . str_repeat('[', 600) . "\n";

        $this->guard->assertInlineDepth($content);

        $this->addToAssertionCount(1);
    }
}
