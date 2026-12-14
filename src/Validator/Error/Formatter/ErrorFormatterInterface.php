<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Error\Formatter;

use Duyler\OpenApi\Validator\Exception\ValidationErrorInterface;
use Duyler\OpenApi\Validator\Exception\ValidationException;

interface ErrorFormatterInterface
{
    public function format(ValidationErrorInterface $error): string;

    /**
     * @param array<int, ValidationErrorInterface> $errors
     */
    public function formatMultiple(array $errors): string;

    public function formatException(ValidationException $exception): string;
}
