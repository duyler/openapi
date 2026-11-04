<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Schema\Parser;

use Duyler\OpenApi\Schema\Exception\InvalidSchemaException;
use Duyler\OpenApi\Schema\OpenApiDocument;
use Duyler\OpenApi\Schema\Parser\YamlParser;
use Duyler\OpenApi\Validator\Exception\SpecTooLargeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function chr;
use function ord;

final class YamlParserTest extends TestCase
{
    private YamlParser $parser;

    protected function setUp(): void
    {
        $this->parser = new YamlParser();
    }

    #[Test]
    public function parse_valid_openapi_3_0_schema(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
paths:
  /users:
    get:
      summary: List users
      responses:
        '200':
          description: A list of users
          content:
            application/json:
              schema:
                type: array
                items:
                  type: object
                  properties:
                    id:
                      type: integer
                    name:
                      type: string
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertInstanceOf(OpenApiDocument::class, $document);
        $this->assertSame('3.0.3', $document->openapi);
        $this->assertSame('Sample API', $document->info->title);
        $this->assertSame('1.0.0', $document->info->version);
    }

    #[Test]
    public function parse_valid_openapi_3_1_schema(): void
    {
        $yaml = <<<'YAML'
openapi: 3.1.0
info:
  title: Sample API
  version: 1.0.0
  contact:
    name: API Support
    email: support@example.com
paths: {}
components:
  schemas:
    User:
      type: object
      properties:
        id:
          type: integer
        name:
          type: string
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertInstanceOf(OpenApiDocument::class, $document);
        $this->assertSame('3.1.0', $document->openapi);
        $this->assertNotNull($document->info->contact);
        $this->assertSame('API Support', $document->info->contact->name);
        $this->assertNotNull($document->components);
        $this->assertNotNull($document->components->schemas);
        $this->assertArrayHasKey('User', $document->components->schemas);
    }

    #[Test]
    public function parse_with_servers(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
servers:
  - url: https://api.example.com/v1
    description: Production server
  - url: https://staging-api.example.com/v1
    description: Staging server
paths: {}
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->servers);
        $this->assertCount(2, $document->servers->servers);
        $this->assertSame('https://api.example.com/v1', $document->servers->servers[0]->url);
        $this->assertSame('Production server', $document->servers->servers[0]->description);
    }

    #[Test]
    public function parse_with_tags(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
tags:
  - name: users
    description: User operations
  - name: posts
    description: Post operations
paths: {}
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->tags);
        $this->assertCount(2, $document->tags->tags);
        $this->assertSame('users', $document->tags->tags[0]->name);
        $this->assertSame('User operations', $document->tags->tags[0]->description);
    }

    #[Test]
    public function parse_with_security_requirements(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
paths: {}
security:
  - bearerAuth: []
  - apiKey: []
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->security);
        $this->assertCount(2, $document->security->requirements);
        $this->assertArrayHasKey('bearerAuth', $document->security->requirements[0] ?? []);
    }

    #[Test]
    public function parse_with_external_docs(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
externalDocs:
  url: https://docs.example.com
  description: Find more info here
paths: {}
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->externalDocs);
        $this->assertSame('https://docs.example.com', $document->externalDocs->url);
        $this->assertSame('Find more info here', $document->externalDocs->description);
    }

    #[Test]
    public function parse_invalid_yaml(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('Failed to parse YAML');

        $this->parser->parse('invalid: yaml: content:');
    }

    #[Test]
    public function parse_missing_openapi_version(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('OpenAPI version is required');

        $this->parser->parse("info:\n  title: Test\n  version: 1.0.0");
    }

    #[Test]
    public function parse_unsupported_version(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('Unsupported OpenAPI version: 2.0.0');

        $this->parser->parse("openapi: 2.0.0\ninfo:\n  title: Test\n  version: 1.0.0");
    }

    #[Test]
    public function parse_missing_info_title_and_version(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('Info object must have title and version');

        $this->parser->parse("openapi: 3.0.3\ninfo: {}");
    }

    #[Test]
    public function parse_root_not_array(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessage('OpenAPI version is required');

        $this->parser->parse('- not\n- an\n- array');
    }

    #[Test]
    public function parse_with_parameters(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
paths:
  /users/{id}:
    get:
      summary: Get user by ID
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: integer
      responses:
        '200':
          description: User found
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->paths);
        $this->assertArrayHasKey('/users/{id}', $document->paths->paths);
        $pathItem = $document->paths->paths['/users/{id}'];
        $this->assertNotNull($pathItem->get);
        $this->assertNotNull($pathItem->get->parameters);
        $this->assertCount(1, $pathItem->get->parameters->parameters);
        $this->assertSame('id', $pathItem->get->parameters->parameters[0]->name);
        $this->assertSame('path', $pathItem->get->parameters->parameters[0]->in);
        $this->assertTrue($pathItem->get->parameters->parameters[0]->required);
    }

    #[Test]
    public function parse_with_request_body(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
paths:
  /users:
    post:
      summary: Create user
      requestBody:
        description: User to create
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                name:
                  type: string
              required:
                - name
      responses:
        '201':
          description: User created
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->paths);
        $pathItem = $document->paths->paths['/users'];
        $this->assertNotNull($pathItem->post);
        $this->assertNotNull($pathItem->post->requestBody);
        $this->assertTrue($pathItem->post->requestBody->required);
        $this->assertSame('User to create', $pathItem->post->requestBody->description);
    }

    #[Test]
    public function parse_with_webhooks(): void
    {
        $yaml = <<<'YAML'
openapi: 3.1.0
info:
  title: Sample API
  version: 1.0.0
paths: {}
webhooks:
  newPet:
    post:
      requestBody:
        description: Information about a new pet
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                name:
                  type: string
      responses:
        '201':
          description: Pet created
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->webhooks);
        $this->assertArrayHasKey('newPet', $document->webhooks->webhooks);
        $this->assertNotNull($document->webhooks->webhooks['newPet']->post);
    }

    #[Test]
    public function parse_with_discriminator(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Sample API
  version: 1.0.0
components:
  schemas:
    Pet:
      type: object
      required:
        - petType
      properties:
        petType:
          type: string
      discriminator:
        propertyName: petType
        mapping:
          cat: '#/components/schemas/Cat'
          dog: '#/components/schemas/Dog'
    Cat:
      type: object
      properties:
        name:
          type: string
    Dog:
      type: object
      properties:
        name:
          type: string
paths: {}
YAML;

        $document = $this->parser->parse($yaml);

        $this->assertNotNull($document->components);
        $this->assertNotNull($document->components->schemas);
        $petSchema = $document->components->schemas['Pet'];
        $this->assertNotNull($petSchema->discriminator);
        $this->assertSame('petType', $petSchema->discriminator->propertyName);
        $this->assertNotNull($petSchema->discriminator->mapping);
        $this->assertArrayHasKey('cat', $petSchema->discriminator->mapping);
    }

    #[Test]
    public function parse_yaml_exceeding_size_limit_throws_spec_too_large_exception(): void
    {
        $parser = new YamlParser(maxSpecBytes: 256);

        $padding = str_repeat('a', 1024);
        $yaml = "openapi: 3.0.3\ninfo:\n  title: {$padding}\n  version: 1.0.0\npaths: {}\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('exceeds the configured maximum');

        $parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_under_size_limit_accepted(): void
    {
        $parser = new YamlParser(maxSpecBytes: 1_048_576);

        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Small API
  version: 1.0.0
paths: {}
YAML;

        $document = $parser->parse($yaml);

        $this->assertSame('3.0.3', $document->openapi);
    }

    #[Test]
    public function parse_yaml_exceeding_depth_limit_throws_spec_too_large_exception(): void
    {
        $parser = new YamlParser(maxSpecDepth: 10);

        $lines = ['openapi: 3.0.3', 'info:', '  title: Test', '  version: 1.0.0', 'paths: {}', 'components:', '  schemas:', '    Deep:'];
        $current = '      ';
        for ($i = 0; $i < 20; ++$i) {
            $current .= '  ';
            $lines[] = $current . 'nested:';
        }
        $lines[] = $current . '  type: string';

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('depth');

        $parser->parse(implode("\n", $lines));
    }

    #[Test]
    public function parse_yaml_under_depth_limit_accepted(): void
    {
        $parser = new YamlParser(maxSpecDepth: 100);

        $lines = ['openapi: 3.0.3', 'info:', '  title: Nested', '  version: 1.0.0', 'paths: {}', 'components:', '  schemas:', '    Deep:'];
        $current = '      ';
        for ($i = 0; $i < 10; ++$i) {
            $current .= '  ';
            $lines[] = $current . 'level' . $i . ':';
        }
        $lines[] = $current . '  type: string';

        $document = $parser->parse(implode("\n", $lines));

        $this->assertSame('3.0.3', $document->openapi);
    }

    #[Test]
    public function parse_uses_default_one_megabyte_size_limit_when_omitted(): void
    {
        $parser = new YamlParser();

        $yaml = str_repeat('# comment', 100);

        $this->expectException(InvalidSchemaException::class);

        $parser->parse($yaml);
    }

    #[Test]
    public function parse_size_check_runs_before_yaml_decode_so_oversized_attack_payload_is_never_decoded(): void
    {
        $parser = new YamlParser(maxSpecBytes: 100);

        $oversized = str_repeat('a', 10_000);

        $this->expectException(SpecTooLargeException::class);

        $parser->parse($oversized);
    }

    #[Test]
    public function parse_yaml_exceeding_anchor_count_throws_spec_too_large_exception(): void
    {
        $anchorLines = [];
        for ($i = 0; $i < 200; ++$i) {
            $anchorLines[] = "a{$i}: &a{$i} value{$i}";
        }
        $yaml = "openapi: 3.0.3\ninfo:\n  title: Anchor bomb\n  version: 1.0.0\npaths: {}\n" . implode("\n", $anchorLines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: too many anchors');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_exceeding_alias_count_throws_spec_too_large_exception(): void
    {
        $anchorLines = [];
        for ($i = 0; $i < 50; ++$i) {
            $anchorLines[] = "a{$i}: &a{$i} value{$i}";
        }
        $aliasLines = [];
        for ($i = 0; $i < 1500; ++$i) {
            $aliasLines[] = '  - *a' . ($i % 50);
        }
        $yaml = "openapi: 3.0.3\ninfo:\n  title: Alias bomb\n  version: 1.0.0\npaths: {}\n"
            . implode("\n", $anchorLines)
            . "\nbig_list:\n"
            . implode("\n", $aliasLines)
            . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: too many aliases');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_billion_laughs_payload_throws_before_yaml_parse(): void
    {
        $yaml = <<<'YAML'
openapi: 3.0.3
info:
  title: Billion laughs
  version: 1.0.0
paths: {}
components:
  schemas:
    a: &a ["x","x","x","x","x"]
    b: &b [*a,*a,*a,*a,*a]
    c: &c [*b,*b,*b,*b,*b]
    d: &d [*c,*c,*c,*c,*c]
    e: &e [*d,*d,*d,*d,*d]
    f: &f [*e,*e,*e,*e,*e]
    g: &g [*f,*f,*f,*f,*f]
    h: &h [*g,*g,*g,*g,*g]
    i: &i [*h,*h,*h,*h,*h]
    j: &j [*i,*i,*i,*i,*i]
    k: &k [*j,*j,*j,*j,*j]
YAML;

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_cyrillic_billion_laughs_payload_throws_before_yaml_parse(): void
    {
        $cyrillic = ['а', 'б', 'в', 'г', 'д', 'е', 'ж', 'з', 'и', 'к', 'л'];
        $lines = [
            'openapi: 3.0.3',
            'info:',
            '  title: Cyrillic billion laughs',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        $first = array_shift($cyrillic);
        $lines[] = "    {$first}: &{$first} [\"x\",\"x\",\"x\",\"x\",\"x\"]";
        $prev = $first;
        foreach ($cyrillic as $letter) {
            $lines[] = "    {$letter}: &{$letter} [*{$prev},*{$prev},*{$prev},*{$prev},*{$prev}]";
            $prev = $letter;
        }

        $yaml = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_multiline_billion_laughs_payload_throws_before_yaml_parse(): void
    {
        $lines = [
            'openapi: 3.0.3',
            'info:',
            '  title: Multi-line billion laughs',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
            '    a: &a',
            '      - "x"',
        ];

        foreach (range('b', 'k') as $letter) {
            $prev = chr(ord($letter) - 1);
            $lines[] = "    {$letter}: &{$letter}";
            $lines[] = "      - *{$prev}";
            $lines[] = "      - *{$prev}";
        }

        $yaml = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_punctuation_name_billion_laughs_payload_throws_before_yaml_parse(): void
    {
        $lines = [
            'openapi: 3.0.3',
            'info:',
            '  title: Punctuation billion laughs',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        for ($i = 0; $i < 11; ++$i) {
            $name = ".a{$i}";
            if (0 === $i) {
                $lines[] = "    {$name}: &{$name} [\"x\",\"x\",\"x\",\"x\",\"x\"]";
            } else {
                $prev = ".a" . ($i - 1);
                $lines[] = "    {$name}: &{$name} [*{$prev},*{$prev},*{$prev},*{$prev},*{$prev}]";
            }
        }

        $yaml = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_whitespace_char_billion_laughs_payload_throws_before_yaml_parse(): void
    {
        $lines = [
            'openapi: 3.0.3',
            'info:',
            '  title: Whitespace billion laughs',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        for ($i = 0; $i < 11; ++$i) {
            $name = "\x0Cn{$i}";
            if (0 === $i) {
                $lines[] = "    schema{$i}: &{$name} [\"x\",\"x\",\"x\",\"x\",\"x\"]";
            } else {
                $prev = "\x0Cn" . ($i - 1);
                $lines[] = "    schema{$i}: &{$name} [*{$prev},*{$prev},*{$prev},*{$prev},*{$prev}]";
            }
        }

        $yaml = implode("\n", $lines) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML anchor bomb detected: alias nesting too deep');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_legitimate_anchor_deduplication_accepted(): void
    {
        $lines = [
            'openapi: 3.0.3',
            'info:',
            '  title: Legit dedup',
            '  version: 1.0.0',
            'paths: {}',
            'components:',
            '  schemas:',
        ];

        for ($i = 0; $i < 50; ++$i) {
            $lines[] = "    Base{$i}: &base_{$i}";
            $lines[] = '      type: integer';
            $lines[] = "      description: 'Base schema {$i}'";
        }

        for ($i = 0; $i < 30; ++$i) {
            $lines[] = "    Schema{$i}:";
            $lines[] = '      type: object';
            $lines[] = '      properties:';
            $lines[] = '        f1: *base_' . (($i * 4) % 50);
            $lines[] = '        f2: *base_' . (($i * 4 + 1) % 50);
            $lines[] = '        f3: *base_' . (($i * 4 + 2) % 50);
            $lines[] = '        f4: *base_' . (($i * 4 + 3) % 50);
        }

        $yaml = implode("\n", $lines) . "\n";

        $document = $this->parser->parse($yaml);

        $this->assertSame('3.0.3', $document->openapi);
        $this->assertNotNull($document->components);
        $this->assertNotNull($document->components->schemas);
        $this->assertArrayHasKey('Base0', $document->components->schemas);
        $this->assertArrayHasKey('Base49', $document->components->schemas);
        $this->assertArrayHasKey('Schema0', $document->components->schemas);
        $this->assertArrayHasKey('Schema29', $document->components->schemas);
    }

    #[Test]
    public function parse_yaml_exceeding_inline_depth_throws_before_yaml_decode(): void
    {
        $yaml = "openapi: 3.1.0\ninfo:\n  title: deep\n  version: 1.0.0\npaths: {}\nx-bomb: "
            . str_repeat('[', 1000) . str_repeat(']', 1000) . "\n";

        $this->expectException(SpecTooLargeException::class);
        $this->expectExceptionMessage('YAML inline flow nesting too deep (actual: 1000, cap: 512)');

        $this->parser->parse($yaml);
    }

    #[Test]
    public function parse_yaml_with_moderate_inline_flow_depth_accepted(): void
    {
        $yaml = "openapi: 3.0.3\ninfo:\n  title: Flow ok\n  version: 1.0.0\npaths: {}\nx-flow: "
            . str_repeat('[', 90) . '1' . str_repeat(']', 90) . "\n";

        $document = $this->parser->parse($yaml);

        $this->assertSame('3.0.3', $document->openapi);
    }
}
