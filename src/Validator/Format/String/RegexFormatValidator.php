<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Format\String;

use Duyler\OpenApi\Validator\Exception\InvalidFormatException;
use Duyler\OpenApi\Validator\Exception\PregRuntimeException;
use Duyler\OpenApi\Validator\Internal\PatternDelimiter;
use Duyler\OpenApi\Validator\PregExecutor;
use Override;

use function strlen;

final readonly class RegexFormatValidator extends AbstractStringFormatValidator
{
    private const int MAX_PATTERN_LENGTH = 1024;

    public function __construct(
        private readonly PregExecutor $pregExecutor = new PregExecutor(),
    ) {}

    #[Override]
    protected function getFormatName(): string
    {
        return 'regex';
    }

    #[Override]
    protected function validateString(string $data): void
    {
        if (self::MAX_PATTERN_LENGTH < strlen($data)) {
            throw new InvalidFormatException('regex', $data, 'Invalid regular expression pattern');
        }

        try {
            $result = $this->pregExecutor->match(PatternDelimiter::wrap($data) . 'u', '');
        } catch (PregRuntimeException) {
            throw new InvalidFormatException('regex', $data, 'Invalid regular expression pattern');
        }

        if (false === $result) {
            throw new InvalidFormatException('regex', $data, 'Invalid regular expression pattern');
        }
    }
}
