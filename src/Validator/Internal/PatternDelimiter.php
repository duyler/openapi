<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Internal;

use function str_contains;
use function str_replace;
use function str_split;

final class PatternDelimiter
{
    private const string DELIMITER_CANDIDATES = '#~!|@%+;';

    /** @return non-empty-string */
    public static function wrap(string $pattern): string
    {
        /** @var non-empty-string $delimiter */
        $delimiter = self::selectDelimiter($pattern);

        return $delimiter . self::escapeDelimiter($pattern, $delimiter) . $delimiter;
    }

    private static function selectDelimiter(string $pattern): string
    {
        foreach (str_split(self::DELIMITER_CANDIDATES) as $candidate) {
            if (false === str_contains($pattern, $candidate)) {
                return $candidate;
            }
        }

        return '/';
    }

    private static function escapeDelimiter(string $pattern, string $delimiter): string
    {
        if ('/' === $delimiter) {
            return str_replace('/', '\\/', $pattern);
        }

        return $pattern;
    }
}
