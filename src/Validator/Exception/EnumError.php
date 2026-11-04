<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Exception;

use function count;
use function is_scalar;
use function sprintf;

final class EnumError extends AbstractValidationError
{
    public function __construct(
        array $allowedValues,
        mixed $actual,
        string $dataPath,
        string $schemaPath,
        bool $maskAllowedValues = false,
    ) {
        $actualJson = json_encode($actual);

        if (false === $actualJson) {
            $actualJson = 'null';
        }

        if ($maskAllowedValues) {
            parent::__construct(
                message: sprintf(
                    'Value "%s" is not in %d allowed values (values from an external document are hidden) at %s',
                    $actualJson,
                    count($allowedValues),
                    $dataPath,
                ),
                keyword: 'enum',
                dataPath: $dataPath,
                schemaPath: $schemaPath,
                params: ['allowed' => count($allowedValues), 'actual' => $actual],
                suggestion: 'Use one of the allowed values defined in the external schema document',
            );

            return;
        }

        $allowedValuesJson = json_encode($allowedValues);

        if (false === $allowedValuesJson) {
            $allowedValuesJson = 'null';
        }

        $allowedValuesStrings = array_map(
            fn($value) => is_scalar($value) ? (string) $value : json_encode($value),
            $allowedValues,
        );

        $message = sprintf('Value "%s" is not in allowed values: %s at %s', $actualJson, $allowedValuesJson, $dataPath);

        parent::__construct(
            message: $message,
            keyword: 'enum',
            dataPath: $dataPath,
            schemaPath: $schemaPath,
            params: ['allowed' => $allowedValues, 'actual' => $actual],
            suggestion: sprintf('Use one of the allowed values: %s', implode(', ', $allowedValuesStrings)),
        );
    }
}
