<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Support;

final class DocumentationLocator
{
    private const string ROOT = __DIR__ . '/../..';

    public static function path(string $relative): string
    {
        return self::ROOT . '/' . $relative;
    }
}
