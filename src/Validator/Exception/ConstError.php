<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Exception;

use function sprintf;

final class ConstError extends AbstractValidationError
{
    public function __construct(
        mixed $expected,
        mixed $actual,
        string $dataPath,
        string $schemaPath,
        bool $maskExpectedValue = false,
    ) {
        $expectedJson = json_encode($expected);
        $actualJson = json_encode($actual);

        if (false === $expectedJson) {
            $expectedJson = 'null';
        }

        if (false === $actualJson) {
            $actualJson = 'null';
        }

        if ($maskExpectedValue) {
            parent::__construct(
                message: sprintf(
                    'Value "%s" does not match the const value defined in the external schema document at %s',
                    $actualJson,
                    $dataPath,
                ),
                keyword: 'const',
                dataPath: $dataPath,
                schemaPath: $schemaPath,
                params: ['actual' => $actual],
                suggestion: 'Use the const value defined in the external schema document',
            );

            return;
        }

        $message = sprintf('Value "%s" does not match const value "%s" at %s', $actualJson, $expectedJson, $dataPath);

        parent::__construct(
            message: $message,
            keyword: 'const',
            dataPath: $dataPath,
            schemaPath: $schemaPath,
            params: ['expected' => $expected, 'actual' => $actual],
            suggestion: sprintf('Use const value: %s', $expectedJson),
        );
    }
}
