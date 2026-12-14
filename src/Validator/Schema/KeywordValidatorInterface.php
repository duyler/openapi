<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\ValidationContext;

interface KeywordValidatorInterface
{
    public function appliesTo(Schema $schema): bool;

    public function validate(mixed $data, Schema $schema, ValidationContext $context): void;
}
