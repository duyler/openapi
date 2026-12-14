<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator;

interface ContentDecoderInterface
{
    public function decodeBase64(string $data): string|false;
}
