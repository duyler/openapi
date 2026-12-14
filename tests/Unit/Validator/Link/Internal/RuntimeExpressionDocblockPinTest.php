<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Link\Internal;

use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Validator\Link\Internal\ExpressionData;
use Duyler\OpenApi\Validator\Link\Internal\RuntimeExpressionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function array_map;
use function explode;
use function implode;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function sort;
use function str_starts_with;
use function trim;

#[CoversClass(RuntimeExpressionEvaluator::class)]
final class RuntimeExpressionDocblockPinTest extends TestCase
{
    private const array CANONICAL_FORMS = [
        '$url',
        '$method',
        '$statusCode',
        '$request.path.{name}',
        '$request.query.{name}',
        '$request.header.{name}',
        '$request.body[#/{pointer}]',
        '$response.body[#/{pointer}]',
        '$response.header[.{name}|#/pointer]',
        '$response.query[.{name}|#/pointer]',
    ];

    #[Test]
    public function docblock_expression_forms_equal_the_canonical_set(): void
    {
        $docComment = new ReflectionMethod(OpenApiValidatorInterface::class, 'resolveLinkWithContext')->getDocComment();

        self::assertNotFalse($docComment);

        $expected = self::CANONICAL_FORMS;
        $actual = self::extractForms(self::docblockProse($docComment));

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    #[Test]
    #[DataProvider('provideNormalizedExpressions')]
    public function normalized_expression_resolves_to_the_expected_value(string $expression, string|int|array $expected): void
    {
        self::assertSame($expected, new RuntimeExpressionEvaluator()->resolve($expression, self::fixtureData()));
    }

    #[Test]
    #[DataProvider('provideFailClosedExpressions')]
    public function unresolvable_expression_fails_closed(string $expression, mixed $expected): void
    {
        self::assertSame($expected, new RuntimeExpressionEvaluator()->resolve($expression, self::fixtureData()));
    }

    public static function provideNormalizedExpressions(): iterable
    {
        return [
            'url' => ['$url', 'https://api.example.com/v1/pets'],
            'method' => ['$method', 'POST'],
            'status code' => ['$statusCode', 201],
            'request path name' => ['$request.path.sample', 'path-value'],
            'request query name' => ['$request.query.sample', 'query-value'],
            'request header name' => ['$request.header.sample', 'request-header-value'],
            'request body whole' => ['$request.body', ['sample' => 'request-body-value']],
            'request body pointer' => ['$request.body#/sample', 'request-body-value'],
            'response body whole' => ['$response.body', ['sample' => 'response-body-value']],
            'response body pointer' => ['$response.body#/sample', 'response-body-value'],
            'response header name' => ['$response.header.sample', 'response-header-value'],
            'response header pointer' => ['$response.header#/sample', 'response-header-value'],
            'response query name' => ['$response.query.sample', 'query-value'],
            'response query pointer' => ['$response.query#/sample', 'query-value'],
        ];
    }

    public static function provideFailClosedExpressions(): iterable
    {
        return [
            'response scope has no path source' => ['$response.path.sample', null],
            'unknown form is returned as is' => ['$unknown.thing', '$unknown.thing'],
            'missing pointer key resolves to null' => ['$request.body#/missing', null],
        ];
    }

    private static function fixtureData(): ExpressionData
    {
        return new ExpressionData(
            url: 'https://api.example.com/v1/pets',
            method: 'POST',
            requestBody: ['sample' => 'request-body-value'],
            requestHeaders: ['sample' => 'request-header-value'],
            queryParams: ['sample' => 'query-value'],
            pathParams: ['sample' => 'path-value'],
            body: ['sample' => 'response-body-value'],
            headers: ['sample' => 'response-header-value'],
            statusCode: 201,
        );
    }

    private static function docblockProse(string $docComment): string
    {
        $proseLines = [];
        $inAnnotations = false;

        foreach (explode("\n", substr($docComment, 3, -2)) as $line) {
            $stripped = (string) preg_replace('/^\s*\*\s?/', '', $line);
            $trimmed = trim($stripped);

            if ('' === $trimmed) {
                continue;
            }

            if (str_starts_with($trimmed, '@')) {
                $inAnnotations = true;

                continue;
            }

            if ($inAnnotations && str_starts_with($stripped, ' ')) {
                continue;
            }

            $proseLines[] = $trimmed;
        }

        return implode(' ', $proseLines);
    }

    private static function extractForms(string $prose): array
    {
        $joined = (string) preg_replace('/\$[A-Za-z0-9_.\-]+\K\s+(?=[#\[])/', '', $prose);

        preg_match_all('/\$(?:url|method|statusCode|request|response)[^,\s]*/', $joined, $matches);

        return array_map(static fn(string $form): string => rtrim($form, ',.'), $matches[0]);
    }
}
