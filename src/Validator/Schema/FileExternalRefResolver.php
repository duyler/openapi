<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Schema\Parser\ExternalSchemaBuilder;
use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlGuard;
use Duyler\OpenApi\Schema\Parser\Internal\UntrustedYamlParser;
use Duyler\OpenApi\Schema\Parser\YamlParser;
use Duyler\OpenApi\Validator\PregExecutor;
use Duyler\OpenApi\Validator\Schema\Exception\ExternalRefSecurityException;
use Duyler\OpenApi\Validator\Schema\Exception\ExternalRefTooLargeException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use Override;

use function array_key_exists;
use function basename;
use function explode;
use function fclose;
use function feof;
use function fopen;
use function fread;
use function fstat;
use function in_array;
use function is_array;
use function json_decode;
use function min;
use function pathinfo;
use function preg_match;
use function realpath;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;

use const E_WARNING;
use const JSON_THROW_ON_ERROR;
use const PATHINFO_EXTENSION;

final readonly class FileExternalRefResolver implements ExternalRefResolverInterface
{
    public const int DEFAULT_MAX_REF_BYTES = 10_485_760;

    private const array ALLOWED_SCHEMES = [
        '',
        'file',
    ];

    private const string FILE_SCHEME_PREFIX = 'file://';

    private const int READ_CHUNK_BYTES = 8192;

    private const int S_IFMT = 0xF000;

    private const int S_IFREG = 0x8000;

    private const int JSON_DECODE_MAX_DEPTH = 512;

    private readonly UntrustedYamlGuard $yamlGuard;

    private readonly UntrustedYamlParser $yamlParser;

    public function __construct(
        private ?string $allowedRoot = null,
        private ExternalSchemaBuilder $schemaBuilder = new ExternalSchemaBuilder(),
        private int $maxBytes = self::DEFAULT_MAX_REF_BYTES,
        private LoggerInterface $logger = new NullLogger(),
        ?PregExecutor $pregExecutor = null,
    ) {
        $this->yamlGuard = new UntrustedYamlGuard(
            $maxBytes,
            YamlParser::DEFAULT_MAX_SPEC_DEPTH,
            $pregExecutor ?? new PregExecutor(),
        );
        $this->yamlParser = new UntrustedYamlParser();
    }

    #[Override]
    public function resolve(string $ref): Schema
    {
        $scheme = $this->extractScheme($ref);

        if (false === in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            throw new ExternalRefSecurityException(
                $ref,
                sprintf(
                    "External ref denied: scheme '%s' is not in allowlist. "
                    . 'Allowed: file://, relative path. Inject a custom '
                    . 'ExternalRefResolverInterface implementation for '
                    . 'network or other scheme access.',
                    $scheme,
                ),
            );
        }

        [$filePath, $pointer] = $this->splitFilePathAndPointer($ref);
        $this->assertPathWithinAllowedRoot($filePath);
        $absolutePath = $this->resolveFilePath($filePath);

        $contents = $this->readFileWithLimit($absolutePath);

        $fileData = $this->parseContents($contents, $absolutePath);
        $target = $this->navigatePointer($fileData, $pointer, $absolutePath);

        if (false === is_array($target)) {
            $this->logger->debug('External ref target is not a schema object', [
                'path' => $absolutePath,
                'pointer' => $pointer,
            ]);

            throw new RuntimeException(
                '' === $pointer
                    ? 'External ref target is not a schema object'
                    : 'External ref target is not a schema object at JSON Pointer',
            );
        }

        return $this->schemaBuilder->buildSchemaFromData($target);
    }

    public function allowedRoot(): ?string
    {
        return $this->allowedRoot;
    }

    private function readFileWithLimit(string $absolutePath): string
    {
        set_error_handler(static fn(int $errno) => E_WARNING === $errno);

        try {
            $handle = fopen($absolutePath, 'r');
        } finally {
            restore_error_handler();
        }

        if (false === $handle) {
            $this->logger->debug('Failed to open external ref file', [
                'path' => $absolutePath,
            ]);

            throw new RuntimeException('External ref file not found');
        }

        try {
            $stat = fstat($handle);
            if (false === $stat) {
                $this->logger->debug('Failed to stat external ref file', [
                    'path' => $absolutePath,
                ]);

                throw new RuntimeException('Failed to read external ref file');
            }

            $fileType = $stat['mode'] & self::S_IFMT;
            if (self::S_IFREG !== $fileType) {
                $this->logger->debug('External ref is not a regular file', [
                    'path' => $absolutePath,
                ]);

                throw new ExternalRefSecurityException(
                    basename($absolutePath),
                    'External ref is not a regular file',
                );
            }

            return $this->readWithLimit($handle, $this->maxBytes);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     */
    private function readWithLimit($handle, int $maxBytes): string
    {
        $contents = '';
        $remaining = $maxBytes;

        while (!feof($handle) && $remaining > 0) {
            $chunk = fread($handle, min(self::READ_CHUNK_BYTES, $remaining));
            if (false === $chunk) {
                throw new RuntimeException('Failed to read external ref file');
            }
            $contents .= $chunk;
            $remaining -= strlen($chunk);
        }

        if (0 === $remaining) {
            $probe = fread($handle, 1);
            if (false !== $probe && '' !== $probe) {
                throw new ExternalRefTooLargeException(max: $maxBytes);
            }
        }

        return $contents;
    }

    private function extractScheme(string $ref): string
    {
        if (1 === preg_match('/^(?<scheme>[a-z][a-z0-9+.-]*):/i', $ref, $matches)) {
            return strtolower($matches['scheme']);
        }

        return '';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitFilePathAndPointer(string $ref): array
    {
        $refWithoutScheme = str_starts_with($ref, self::FILE_SCHEME_PREFIX)
            ? substr($ref, strlen(self::FILE_SCHEME_PREFIX))
            : $ref;

        $fragmentPos = strpos($refWithoutScheme, '#');
        if (false === $fragmentPos) {
            return [$refWithoutScheme, ''];
        }

        $filePath = substr($refWithoutScheme, 0, $fragmentPos);
        $pointer = substr($refWithoutScheme, $fragmentPos + 1);

        if (str_starts_with($pointer, '/')) {
            $pointer = substr($pointer, 1);
        }

        return [$filePath, $pointer];
    }

    private function resolveFilePath(string $filePath): string
    {
        if ('' === $filePath) {
            throw new RuntimeException('External ref has empty file path');
        }

        $resolved = realpath($filePath);
        if (false !== $resolved) {
            return $resolved;
        }

        return $filePath;
    }

    /**
     * Without an allowedRoot, `resolve()` has no right to perform a single filesystem operation:
     * the only answer is an undifferentiated denial. The ordering invariant — the gate strictly
     * before `resolveFilePath`/`realpath`/`fopen` — closes the filesystem oracle; moving the check
     * into or after `resolveFilePath` would silently restore distinguishable not-found, extension
     * and segment errors, and the invariant is not visible from call-site signatures.
     */
    private function assertPathWithinAllowedRoot(string $filePath): void
    {
        if (null === $this->allowedRoot || '' === $this->allowedRoot) {
            throw new ExternalRefSecurityException(
                basename($filePath),
                'External ref denied: builtin file resolver requires withExternalRefAllowedRoot(...)',
            );
        }

        $realRoot = realpath($this->allowedRoot);
        $realFile = realpath($filePath);

        if (false === $realFile || false === $realRoot) {
            $this->logger->debug('External ref path resolution failed', [
                'path' => $filePath,
                'allowedRoot' => $this->allowedRoot,
            ]);

            throw new ExternalRefSecurityException(
                basename($filePath),
                'External ref path resolution failed',
            );
        }

        if ($realFile === $realRoot) {
            return;
        }

        if (false === str_starts_with($realFile, $realRoot . '/')) {
            $this->logger->debug('External ref path traversal detected', [
                'path' => $filePath,
                'allowedRoot' => $this->allowedRoot,
            ]);

            throw new ExternalRefSecurityException(
                basename($filePath),
                'External ref path traversal detected',
            );
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function parseContents(string $contents, string $filePath): array
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        $fileData = match ($extension) {
            'json' => json_decode($contents, true, self::JSON_DECODE_MAX_DEPTH, JSON_THROW_ON_ERROR),
            'yaml', 'yml' => $this->parseYamlContents($contents),
            default => throw new RuntimeException(sprintf('Unsupported file extension: %s', $extension)),
        };

        if (false === is_array($fileData)) {
            $this->logger->debug('External ref file does not contain a mapping', [
                'path' => $filePath,
            ]);

            throw new RuntimeException('External ref file does not contain a mapping');
        }

        return $fileData;
    }

    /**
     * Double-limit invariant: `assertSize` here is strictly dominated by `readFileWithLimit` (the
     * same `$maxBytes`) and exists as defense-in-depth for future parse call sites that bypass the
     * reader. Change `readFileWithLimit ↔ assertSize` together — otherwise the guard becomes
     * either dead or divergent from the read limit (the Infection-surviving equivalent mutant
     * documents this).
     */
    private function parseYamlContents(string $contents): mixed
    {
        $this->yamlGuard->assertSize($contents);

        $this->yamlGuard->assertInlineDepth($contents);

        $this->yamlGuard->assertNoAnchorBomb($contents);

        return $this->yamlParser->parse($contents);
    }

    /**
     * @param array<array-key, mixed> $fileData
     * @return mixed
     */
    private function navigatePointer(array $fileData, string $pointer, string $absolutePath): mixed
    {
        if ('' === $pointer) {
            return $fileData;
        }

        /** @var mixed $current */
        $current = $fileData;
        $segments = explode('/', $pointer);

        foreach ($segments as $segment) {
            $decodedSegment = str_replace(['~1', '~0'], ['/', '~'], $segment);

            if (false === is_array($current) || false === array_key_exists($decodedSegment, $current)) {
                $this->logger->debug('External ref JSON Pointer segment not found', [
                    'path' => $absolutePath,
                    'segment' => $decodedSegment,
                ]);

                throw new RuntimeException(
                    'External ref JSON Pointer segment not found',
                );
            }

            /** @var mixed $current */
            $current = $current[$decodedSegment];
        }

        return $current;
    }
}
