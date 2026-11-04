<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Exception;

use Duyler\OpenApi\Validator\Exception\ConstError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConstErrorTest extends TestCase
{
    #[Test]
    public function keyword_returns_const(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertSame('const', $exception->keyword());
    }

    #[Test]
    public function data_path_returns_correct_value(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertSame('/field', $exception->dataPath());
    }

    #[Test]
    public function schema_path_returns_correct_value(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertSame('/properties/field', $exception->schemaPath());
    }

    #[Test]
    public function message_returns_exception_message(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        $expectedMessage = 'Value ""different-value"" does not match const value ""test-value"" at /field';
        self::assertSame($expectedMessage, $exception->message());
    }

    #[Test]
    public function params_returns_const_value(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        $params = $exception->params();

        self::assertIsArray($params);
        self::assertArrayHasKey('expected', $params);
        self::assertArrayHasKey('actual', $params);
        self::assertSame('test-value', $params['expected']);
        self::assertSame('different-value', $params['actual']);
    }

    #[Test]
    public function suggestion_returns_correct_value(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertSame('Use const value: "test-value"', $exception->suggestion());
    }

    #[Test]
    public function get_type_returns_const(): void
    {
        $exception = new ConstError(
            expected: 'test-value',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertSame('const', $exception->keyword());
    }

    #[Test]
    public function handles_object_values(): void
    {
        $expected = ['name' => 'test'];
        $actual = ['name' => 'different'];

        $exception = new ConstError(
            expected: $expected,
            actual: $actual,
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        $params = $exception->params();
        self::assertSame($expected, $params['expected']);
        self::assertSame($actual, $params['actual']);
    }

    #[Test]
    public function handles_null_values(): void
    {
        $exception = new ConstError(
            expected: null,
            actual: 'value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        $params = $exception->params();
        self::assertNull($params['expected']);
        self::assertSame('value', $params['actual']);
    }

    #[Test]
    public function masked_error_hides_expected_value_from_message_params_and_suggestion(): void
    {
        $exception = new ConstError(
            expected: 'SUPER_SECRET_CONST_VALUE_9x9',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
            maskExpectedValue: true,
        );

        self::assertSame(
            'Value ""different-value"" does not match the const value defined in the external schema document at /field',
            $exception->message(),
        );
        self::assertSame(['actual' => 'different-value'], $exception->params());
        self::assertSame(
            'Use the const value defined in the external schema document',
            $exception->suggestion(),
        );
        self::assertStringNotContainsString('SUPER_SECRET_CONST_VALUE_9x9', $exception->message());
        self::assertStringNotContainsString('SUPER_SECRET_CONST_VALUE_9x9', $exception->suggestion());
    }

    #[Test]
    public function unmasked_branch_keeps_expected_value_in_all_channels(): void
    {
        $exception = new ConstError(
            expected: 'SUPER_SECRET_CONST_VALUE_9x9',
            actual: 'different-value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertStringContainsString('SUPER_SECRET_CONST_VALUE_9x9', $exception->message());
        self::assertStringContainsString('SUPER_SECRET_CONST_VALUE_9x9', $exception->suggestion());
        self::assertSame('SUPER_SECRET_CONST_VALUE_9x9', $exception->params()['expected']);
    }

    #[Test]
    public function handles_json_encode_failure_for_expected(): void
    {
        $resource = fopen('php://memory', 'r');

        $exception = new ConstError(
            expected: $resource,
            actual: 'value',
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertStringContainsString('null', $exception->getMessage());
        self::assertStringContainsString('Use const value: null', $exception->suggestion());

        fclose($resource);
    }

    #[Test]
    public function handles_json_encode_failure_for_actual(): void
    {
        $resource = fopen('php://memory', 'r');

        $exception = new ConstError(
            expected: 'value',
            actual: $resource,
            dataPath: '/field',
            schemaPath: '/properties/field',
        );

        self::assertStringContainsString('null', $exception->getMessage());

        fclose($resource);
    }
}
