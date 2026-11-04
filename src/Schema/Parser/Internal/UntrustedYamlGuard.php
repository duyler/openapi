<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Schema\Parser\Internal;

use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use Duyler\OpenApi\Validator\PregExecutor;

use function array_filter;
use function array_keys;
use function count;
use function explode;
use function is_array;
use function is_string;
use function ltrim;
use function max;
use function min;
use function strlen;
use function substr_count;

/** @internal */
final readonly class UntrustedYamlGuard
{
    public const int MAX_ANCHORS = 100;

    public const int MAX_ALIASES = 1000;

    public const int MAX_ALIAS_DEPTH = 10;

    public const int MAX_ALIAS_EXPANSION = 1_000_000;

    public const int MAX_FLOW_INDICATORS = 20_000;

    public const int MAX_INLINE_DEPTH = 512;

    private const string ANCHOR_NAME_PATTERN = '[^ \t,\[\]\{\}\n]+';

    private const string PLAIN_SEQUENCE_TEXT = '+';

    private readonly SpecSizeGuard $specSizeGuard;

    public function __construct(
        private readonly int $maxBytes,
        private readonly int $maxDepth,
        private readonly PregExecutor $pregExecutor,
    ) {
        $this->specSizeGuard = new SpecSizeGuard($maxBytes, $maxDepth);
    }

    public function assertSize(string $content): void
    {
        $this->specSizeGuard->assertSize($content);
    }

    /**
     * Three-state scanner contract: brackets inside quotes, comments and block scalars are excluded
     * from the count (distinguishing datasets: ~120-deep JSON examples inside legitimate specs); a
     * leaked unclosed bracket and quote-state switching on apostrophes may only undercount — reaching
     * the 512 cap requires a genuine anomaly; depth carries across lines (legitimate multi-line flow).
     * A context-free flow-indicator budget is counted over the raw content first, so brackets hidden
     * from the stateful pass are still rejected before `Yaml::parse`. A bare bracket count produces
     * false rejects on legitimate specs and was explicitly rejected as an alternative.
     */
    public function assertInlineDepth(string $content): void
    {
        $flowIndicators = substr_count($content, '[') + substr_count($content, '{');

        if ($flowIndicators > self::MAX_FLOW_INDICATORS) {
            throw SpecTooLargeException::forFlowIndicatorCount(self::MAX_FLOW_INDICATORS, $flowIndicators);
        }

        $lines = explode("\n", $content);
        $depth = 0;
        $maxSeen = 0;
        $blockIndent = null;
        $inSingleQuote = false;
        $inDoubleQuote = false;

        foreach ($lines as $line) {
            $line = rtrim($line, "\r");

            if (null !== $blockIndent) {
                if ('' === $line || $this->leadingIndent($line) > $blockIndent) {
                    continue;
                }

                $blockIndent = null;
            }

            $indent = $this->leadingIndent($line);
            $length = strlen($line);
            $position = 0;
            $previousSignificant = null;
            $colonFollowedBySpace = false;

            while ($position < $length) {
                $char = $line[$position];

                if ($inSingleQuote) {
                    if ("'" === $char) {
                        if ($position + 1 < $length && "'" === $line[$position + 1]) {
                            $position += 2;

                            continue;
                        }

                        $inSingleQuote = false;
                        $previousSignificant = $char;
                    }

                    ++$position;

                    continue;
                }

                if ($inDoubleQuote) {
                    if ('\\' === $char) {
                        $position += 2;

                        continue;
                    }

                    if ('"' === $char) {
                        $inDoubleQuote = false;
                        $previousSignificant = $char;
                    }

                    ++$position;

                    continue;
                }

                if ("'" === $char || '"' === $char) {
                    if ($this->isValuePosition($previousSignificant, $depth, $colonFollowedBySpace)) {
                        if ("'" === $char) {
                            $inSingleQuote = true;
                        } else {
                            $inDoubleQuote = true;
                        }
                    }

                    $previousSignificant = $char;
                    $colonFollowedBySpace = false;
                    ++$position;

                    continue;
                }

                if ('#' === $char) {
                    if ($this->startsComment($line, $position)) {
                        break;
                    }

                    $previousSignificant = $char;
                    $colonFollowedBySpace = false;
                    ++$position;

                    continue;
                }

                if ('[' === $char || '{' === $char) {
                    if ($this->isValuePosition($previousSignificant, $depth, $colonFollowedBySpace)) {
                        ++$depth;

                        if ($depth > $maxSeen) {
                            $maxSeen = $depth;
                        }
                    }

                    $previousSignificant = $char;
                    $colonFollowedBySpace = false;
                    ++$position;

                    continue;
                }

                if (']' === $char || '}' === $char) {
                    if ($depth > 0) {
                        --$depth;
                    }

                    $previousSignificant = $char;
                    $colonFollowedBySpace = false;
                    ++$position;

                    continue;
                }

                if (('|' === $char || '>' === $char)
                    && 0 === $depth
                    && $this->isBlockScalarHeader($line, $position)) {
                    $blockIndent = $indent;

                    break;
                }

                if (' ' !== $char && "\t" !== $char) {
                    if ('-' === $char) {
                        $previousSignificant = $this->isSequenceEntryIndicator($line, $position, $length)
                            ? '-'
                            : self::PLAIN_SEQUENCE_TEXT;
                    } else {
                        $previousSignificant = $char;
                    }

                    $colonFollowedBySpace = ':' === $char
                        && $position + 1 < $length
                        && (' ' === $line[$position + 1] || "\t" === $line[$position + 1]);
                }

                ++$position;
            }
        }

        if ($maxSeen > self::MAX_INLINE_DEPTH) {
            throw SpecTooLargeException::forInlineDepth(self::MAX_INLINE_DEPTH, $maxSeen);
        }
    }

    public function assertNoAnchorBomb(string $content): void
    {
        $anchorCount = $this->countAnchors($content);
        if ($anchorCount > self::MAX_ANCHORS) {
            throw SpecTooLargeException::forAnchorCount(self::MAX_ANCHORS, $anchorCount);
        }

        $aliasCount = $this->countAliases($content);
        if ($aliasCount > self::MAX_ALIASES) {
            throw SpecTooLargeException::forAliasCount(self::MAX_ALIASES, $aliasCount);
        }

        $graph = $this->buildAnchorGraph($content);

        if (null === $graph) {
            return;
        }

        $aliasDepth = $this->computeMaxChainDepth($graph['dag'], array_keys($graph['anchors']));
        if ($aliasDepth > self::MAX_ALIAS_DEPTH) {
            throw SpecTooLargeException::forAliasDepth(self::MAX_ALIAS_DEPTH, $aliasDepth);
        }

        $aliasExpansion = $this->computeMaxChainExpansion($graph['dag'], array_keys($graph['anchors']));
        if ($aliasExpansion > self::MAX_ALIAS_EXPANSION) {
            throw SpecTooLargeException::forAliasExpansion(self::MAX_ALIAS_EXPANSION, $aliasExpansion);
        }
    }

    private function startsComment(string $line, int $position): bool
    {
        return 0 === $position
            || ' ' === $line[$position - 1]
            || "\t" === $line[$position - 1];
    }

    private function isValuePosition(?string $previousSignificant, int $depth, bool $colonFollowedBySpace): bool
    {
        return match ($previousSignificant) {
            null => true,
            '-' => true,
            ':' => $depth > 0 || $colonFollowedBySpace,
            ',', '[', '{' => $depth > 0,
            default => false,
        };
    }

    private function isSequenceEntryIndicator(string $line, int $position, int $length): bool
    {
        $next = $position + 1;

        if ($next < $length && ' ' !== $line[$next] && "\t" !== $line[$next]) {
            return false;
        }

        return $this->isSequenceEntryPosition($line, $position);
    }

    private function isSequenceEntryPosition(string $line, int $position): bool
    {
        $before = $position - 1;

        while (true) {
            while ($before >= 0 && (' ' === $line[$before] || "\t" === $line[$before])) {
                --$before;
            }

            if ($before < 0) {
                return true;
            }

            if ('-' !== $line[$before]) {
                return false;
            }

            --$before;
        }
    }

    private function leadingIndent(string $line): int
    {
        $indent = 0;
        $length = strlen($line);

        while ($indent < $length && (' ' === $line[$indent] || "\t" === $line[$indent])) {
            ++$indent;
        }

        return $indent;
    }

    private function isBlockScalarHeader(string $line, int $indicatorPosition): bool
    {
        $length = strlen($line);
        $before = $indicatorPosition - 1;
        $sawSequenceDash = false;

        while (true) {
            while ($before >= 0 && (' ' === $line[$before] || "\t" === $line[$before])) {
                --$before;
            }

            if ($before < 0) {
                return $sawSequenceDash;
            }

            $char = $line[$before];

            if (':' === $char) {
                break;
            }

            if ('-' !== $char) {
                return false;
            }

            $sawSequenceDash = true;
            --$before;
        }

        $after = $indicatorPosition + 1;

        while ($after < $length && self::isBlockScalarModifier($line[$after])) {
            ++$after;
        }

        $sawSpace = false;

        while ($after < $length && (' ' === $line[$after] || "\t" === $line[$after])) {
            ++$after;
            $sawSpace = true;
        }

        return $after >= $length || ($sawSpace && '#' === $line[$after]);
    }

    private static function isBlockScalarModifier(string $char): bool
    {
        return '+' === $char || '-' === $char || ('0' <= $char && $char <= '9');
    }

    private function countAnchors(string $content): int
    {
        $result = $this->pregExecutor->matchAll('/(?<![&*])&' . self::ANCHOR_NAME_PATTERN . '/u', $content);

        return false === $result ? 0 : $result;
    }

    private function countAliases(string $content): int
    {
        $result = $this->pregExecutor->matchAll('/(?<!&)\*' . self::ANCHOR_NAME_PATTERN . '/u', $content);

        return false === $result ? 0 : $result;
    }

    /**
     * @return array{anchors: array<string, array{line: int, indent: int}>, dag: array<string, array<string, int>>}|null
     */
    private function buildAnchorGraph(string $content): ?array
    {
        $lines = explode("\n", $content);
        $anchors = $this->findAnchorDeclarations($lines);

        if ([] === $anchors) {
            return null;
        }

        return ['anchors' => $anchors, 'dag' => $this->buildAnchorChainDag($lines, $anchors)];
    }

    /**
     * @param list<string> $lines
     * @return array<string, array{line: int, indent: int}>
     */
    private function findAnchorDeclarations(array $lines): array
    {
        $anchors = [];
        foreach ($lines as $idx => $line) {
            $matches = [];
            $this->pregExecutor->matchAll('/&(?<anchor>' . self::ANCHOR_NAME_PATTERN . ')/u', $line, $matches);

            $anchorCaptures = $matches['anchor'] ?? [];

            if (false === is_array($anchorCaptures)) {
                continue;
            }

            /** @var array<array-key, string> $anchorCaptures */
            $anchorCaptures = array_filter($anchorCaptures, is_string(...));

            foreach ($anchorCaptures as $name) {
                $anchors[$name] ??= ['line' => $idx, 'indent' => strlen($line) - strlen(ltrim($line))];
            }
        }

        return $anchors;
    }

    /**
     * @param list<string> $lines
     * @param array<string, array{line: int, indent: int}> $anchors
     * @return array<string, array<string, int>>
     */
    private function buildAnchorChainDag(array $lines, array $anchors): array
    {
        $dag = [];
        $lineCount = count($lines);

        foreach ($anchors as $parent => $parentInfo) {
            $endLine = $this->findValueRangeEnd($anchors, $parentInfo, $lineCount);

            for ($i = $parentInfo['line']; $i <= $endLine; ++$i) {
                $aliasMatches = [];
                $this->pregExecutor->matchAll('/\*(?<alias>' . self::ANCHOR_NAME_PATTERN . ')/u', $lines[$i], $aliasMatches);

                $aliasCaptures = $aliasMatches['alias'] ?? [];

                if (false === is_array($aliasCaptures)) {
                    continue;
                }

                /** @var array<array-key, string> $aliasCaptures */
                $aliasCaptures = array_filter($aliasCaptures, is_string(...));

                foreach ($aliasCaptures as $alias) {
                    if ($alias !== $parent && isset($anchors[$alias])) {
                        $dag[$parent][$alias] = ($dag[$parent][$alias] ?? 0) + 1;
                    }
                }
            }
        }

        return $dag;
    }

    /**
     * @param array<string, array{line: int, indent: int}> $anchors
     * @param array{line: int, indent: int} $parent
     */
    private function findValueRangeEnd(array $anchors, array $parent, int $lineCount): int
    {
        $endLine = $lineCount - 1;
        foreach ($anchors as $info) {
            if ($info['line'] > $parent['line'] && $info['indent'] <= $parent['indent']) {
                $endLine = min($endLine, $info['line'] - 1);
            }
        }

        return $endLine;
    }

    /**
     * @param array<string, array<string, int>> $dag
     * @param list<string> $nodes
     */
    private function computeMaxChainDepth(array $dag, array $nodes): int
    {
        $memo = new ChainDepthMemo();
        $max = 0;
        foreach ($nodes as $start) {
            $depth = $this->chainDepthDfs($start, $dag, $memo, []);
            if ($depth > $max) {
                $max = $depth;
            }
        }

        return $max;
    }

    /**
     * @param array<string, array<string, int>> $dag
     * @param array<string, true> $visiting
     */
    private function chainDepthDfs(string $node, array $dag, ChainDepthMemo $memo, array $visiting): int
    {
        $memoized = $memo->get($node);

        if (null !== $memoized) {
            return $memoized;
        }

        if (isset($visiting[$node])) {
            return 0;
        }

        $visiting[$node] = true;
        $maxChild = 0;
        foreach (array_keys($dag[$node] ?? []) as $child) {
            $childDepth = $this->chainDepthDfs($child, $dag, $memo, $visiting);
            if ($childDepth > $maxChild) {
                $maxChild = $childDepth;
            }
        }

        $depth = $maxChild + 1;
        $memo->set($node, $depth);

        return $depth;
    }

    /**
     * @param array<string, array<string, int>> $dag
     * @param list<string> $nodes
     */
    private function computeMaxChainExpansion(array $dag, array $nodes): int
    {
        $memo = new ChainDepthMemo();
        $max = 0;
        foreach ($nodes as $start) {
            $expansion = $this->chainExpansionDfs($start, $dag, $memo, []);
            if ($expansion > $max) {
                $max = $expansion;
            }
        }

        return $max;
    }

    /**
     * Memoization is written strictly after a node is fully computed: a visiting-path return of 0 is
     * never memoized — otherwise a cycle would understate the expansion of another route and a bomb
     * would pass. The early exit must throw immediately: products are bounded by CAP * maxWeight
     * (10^9, far below PHP_INT_MAX) — deferring multiplications would allow overflow on long chains.
     *
     * @param array<string, array<string, int>> $dag
     * @param array<string, true> $visiting
     */
    private function chainExpansionDfs(string $node, array $dag, ChainDepthMemo $memo, array $visiting): int
    {
        $memoized = $memo->get($node);

        if (null !== $memoized) {
            return $memoized;
        }

        if (isset($visiting[$node])) {
            return 0;
        }

        $visiting[$node] = true;
        $maxProduct = 0;
        foreach ($dag[$node] ?? [] as $child => $weight) {
            $product = $weight * $this->chainExpansionDfs($child, $dag, $memo, $visiting);
            if ($product > self::MAX_ALIAS_EXPANSION) {
                throw SpecTooLargeException::forAliasExpansion(self::MAX_ALIAS_EXPANSION, $product);
            }

            if ($product > $maxProduct) {
                $maxProduct = $product;
            }
        }

        $expansion = max($maxProduct, 1);
        $memo->set($node, $expansion);

        return $expansion;
    }
}
