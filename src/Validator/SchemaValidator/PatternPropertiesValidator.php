<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\Internal\ValidationContextInit;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Exception\InvalidPatternException;
use Duyler\OpenApi\Validator\Exception\PregRuntimeException;
use Duyler\OpenApi\Validator\Schema\JsonShape;
use Override;

use function array_keys;
use function is_string;
use function sprintf;

final readonly class PatternPropertiesValidator extends AbstractSchemaValidator implements KeywordApplicable, VocabularyAware
{
    /**
     * @return list<string>
     */
    #[Override]
    public function vocabularyUris(): array
    {
        return [VocabularyAware::VOCAB_APPLICATOR];
    }

    #[Override]
    public function isApplicable(Schema $schema): bool
    {
        return null !== $schema->patternProperties && [] !== $schema->patternProperties;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        if (null === $schema->patternProperties || [] === $schema->patternProperties) {
            return;
        }

        $values = JsonShape::objectValues($data);

        if (null === $values) {
            return;
        }

        /** @var array<string, Schema> $patternProperties */
        $patternProperties = $schema->patternProperties;
        $normalizedPatterns = $this->normalizePatterns($patternProperties);
        $this->applyPatterns($values, $patternProperties, $normalizedPatterns, $context);
    }

    /**
     * @param array<string, Schema> $patternProperties
     * @return array<string, string>
     */
    private function normalizePatterns(array $patternProperties): array
    {
        $regexValidator = $this->regexValidator();
        /** @var array<string, string> $normalizedPatterns */
        $normalizedPatterns = [];

        foreach ($patternProperties as $pattern => $propertySchema) {
            if ('' === $pattern) {
                continue;
            }

            $normalized = $regexValidator->normalize($pattern);
            $normalizedPatterns[$pattern] = $normalized;

            $regexValidator->validate($normalized, "pattern property '{$pattern}'");
        }

        return $normalizedPatterns;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, Schema> $patternProperties
     * @param array<string, string> $normalizedPatterns
     */
    private function applyPatterns(array $data, array $patternProperties, array $normalizedPatterns, ?ValidationContext $context): void
    {
        $validator = $this->createSchemaValidator();
        $nullableAsType = $context?->nullableAsType ?? true;
        $pregExecutor = $this->pregExecutor();

        foreach (array_keys($data) as $propertyName) {
            if (false === is_string($propertyName)) {
                continue;
            }

            /** @var array-key|array<array-key, mixed> $propertyValue */
            $propertyValue = $data[$propertyName];

            foreach ($normalizedPatterns as $pattern => $normalizedPattern) {
                if ('' === $normalizedPattern) {
                    continue;
                }

                try {
                    $matched = 1 === $pregExecutor->match($normalizedPattern, $propertyName);
                } catch (PregRuntimeException $exception) {
                    throw new InvalidPatternException(
                        pattern: $pattern,
                        reason: sprintf('Pattern property validation failed: %s', $exception->getMessage()),
                    );
                }

                if (false === $matched) {
                    continue;
                }

                $propertySchema = $patternProperties[$pattern];

                $context ??= ValidationContext::fromInit(new ValidationContextInit(pool: $this->pool(), nullableAsType: $nullableAsType));

                $context->enterBreadcrumb($propertyName);

                try {
                    $validator->validate($propertyValue, $propertySchema, $context);
                } finally {
                    $context->leaveBreadcrumb();
                }

                $context->markPropertyEvaluated($propertyName);
            }
        }
    }
}
