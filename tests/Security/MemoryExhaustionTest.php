<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Validator\Exception\BodyTooLargeException;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function dirname;
use function fclose;
use function function_exists;
use function fwrite;
use function json_encode;
use function memory_get_usage;
use function proc_close;
use function proc_open;
use function range;
use function stream_get_contents;
use function stream_get_meta_data;
use function str_repeat;
use function strtr;
use function substr;
use function tmpfile;
use function var_export;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * @internal
 */
final class MemoryExhaustionTest extends TestCase
{
    private const string SPEC = <<<'YAML'
openapi: 3.2.0
info:
  title: Memory Exhaustion DoS API
  version: 1.0.0
paths:
  /tags:
    post:
      operationId: createTags
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required:
                - tags
              properties:
                tags:
                  type: array
                  uniqueItems: true
                  items:
                    type: string
      responses:
        '201':
          description: Created
YAML;

    private const string CHILD_SCRIPT = <<<'PHP_WRAP'
    <?php
    declare(strict_types=1);
    $autoloadPath = {AUTOLOAD};
    require $autoloadPath;
    $spec = <<<'YAML'
    openapi: 3.2.0
    info:
      title: Memory Exhaustion DoS API
      version: 1.0.0
    paths:
      /tags:
        post:
          operationId: createTags
          requestBody:
            required: true
            content:
              application/json:
                schema:
                  type: object
                  required:
                    - tags
                  properties:
                    tags:
                      type: array
                      uniqueItems: true
                      items:
                        type: string
          responses:
            '201':
              description: Created
    YAML;
    $payload = '{"tags":[' . str_repeat('"aaaaaa",', 900_000) . '"aaaaaa"]}';
    $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
    $request = $factory->createServerRequest('POST', '/tags')
        ->withHeader('Content-Type', 'application/json')
        ->withBody($factory->createStream($payload));
    $validator = \Duyler\OpenApi\Builder\OpenApiValidatorBuilder::create()->fromYamlString($spec)->build();
    try {
        $validator->validateRequest($request);
    } catch (\Duyler\OpenApi\Validator\Exception\ValidationException $exception) {
        $errors = $exception->getErrors();
        if (1 !== count($errors) || !$errors[0] instanceof \Duyler\OpenApi\Validator\Exception\DuplicateItemsError) {
            echo 'SUBPROCESS_UNEXPECTED_REJECTION count=' . count($errors) . ' first=' . ([] === $errors ? 'none' : get_class($errors[0])) . PHP_EOL;
            exit(3);
        }
        echo 'SUBPROCESS_REJECTED DuplicateItemsError peak_bytes=' . memory_get_peak_usage(true) . PHP_EOL;
        exit(0);
    }
    echo 'SUBPROCESS_NOT_REJECTED' . PHP_EOL;
    exit(1);
    PHP_WRAP;

    private Psr17Factory $factory;

    #[Override]
    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    #[Test]
    public function rejects_900k_duplicate_uniqueitems_array_within_bounded_memory(): void
    {
        $autoloadPath = dirname(__DIR__, 2) . '/vendor/autoload.php';
        $script = strtr(self::CHILD_SCRIPT, ['{AUTOLOAD}' => var_export($autoloadPath, true)]);
        self::assertNotSame('', PHP_BINARY, 'The CLI SAPI must always define PHP_BINARY for subprocess spawning');
        self::assertTrue(function_exists('proc_open'), 'proc_open must be available in every standard environment to spawn the subprocess');
        self::assertFileExists($autoloadPath, 'The composer autoloader bootstrapping this suite must exist for the subprocess');
        $handle = tmpfile();
        self::assertNotFalse($handle, 'Failed to create temporary file for subprocess isolation');
        fwrite($handle, $script);
        $path = stream_get_meta_data($handle)['uri'];
        $descriptor = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open([PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'pcov.enabled=0', $path], $descriptor, $pipes);
        self::assertIsResource($process, 'Failed to spawn subprocess for the bounded-memory uniqueItems payload test');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        fclose($handle);
        self::assertSame(0, $exitCode, 'Subprocess must exit 0 after the expected uniqueItems rejection. Exit code: ' . $exitCode . '. stdout: ' . substr($stdout, 0, 1024) . ' | stderr: ' . substr($stderr, 0, 1024));
        self::assertStringContainsString('SUBPROCESS_REJECTED DuplicateItemsError', $stdout, 'A 900001-item all-duplicate payload (8100019 bytes, below the 10485760-byte default body cap) must be rejected by uniqueItems schema validation in a subprocess bounded to 128M. Exit code: ' . $exitCode . '. stdout: ' . substr($stdout, 0, 1024) . ' | stderr: ' . substr($stderr, 0, 1024));
    }

    #[Test]
    public function memory_stays_bounded_on_uniqueitems_deduplication(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString(self::SPEC)
            ->build();

        $large = [];
        foreach (range(1, 50_000) as $i) {
            $large[] = 'tag-' . $i;
        }

        $payload = json_encode(['tags' => $large], JSON_THROW_ON_ERROR);

        $request = $this->factory
            ->createServerRequest('POST', '/tags')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->factory->createStream($payload));

        $before = memory_get_usage();
        try {
            $validator->validateRequest($request);
        } catch (ValidationException|BodyTooLargeException) {
        }
        $after = memory_get_usage();

        $delta = $after - $before;

        self::assertLessThan(
            100 * 1024 * 1024,
            $delta,
            'Memory delta during 50k-element uniqueItems validation must stay bounded (under 100 MB).',
        );
    }

    #[Test]
    public function rejects_payload_above_default_json_body_cap(): void
    {
        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString(self::SPEC)
            ->build();

        $oversized = '{"tags":["' . str_repeat('a', 11 * 1024 * 1024) . '"]}';

        $request = $this->factory
            ->createServerRequest('POST', '/tags')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->factory->createStream($oversized));

        $caught = null;
        try {
            $validator->validateRequest($request);
        } catch (BodyTooLargeException $e) {
            $caught = $e;
        }

        self::assertNotNull(
            $caught,
            'A payload above the default 10 MB JSON body cap must be rejected by BodyReader::readSafely.',
        );
    }
}
