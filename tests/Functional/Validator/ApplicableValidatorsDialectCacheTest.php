<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Functional\Validator;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use Duyler\OpenApi\Validator\Schema\Internal\PropertiesAndItemsDispatcher;
use Duyler\OpenApi\Validator\Schema\StatelessValidatorDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sprintf;

use const JSON_THROW_ON_ERROR;

#[CoversClass(PropertiesAndItemsDispatcher::class)]
#[CoversClass(StatelessValidatorDispatcher::class)]
final class ApplicableValidatorsDialectCacheTest extends TestCase
{
    private const string METASCHEMA_NO_VALIDATION_URI = 'http://localhost:1234/draft2020-12/metaschema-no-validation.json';

    private const string RESTRICTED_SUBJECT_REF = '#/components/schemas/RestrictedSubject';

    private const string CANONICAL_SUBJECT_REF = '#/components/schemas/CanonicalSubject';

    #[Test]
    public function canonical_subject_enforces_minimum_after_restricted_subject_was_validated_first(): void
    {
        $validator = self::buildValidator();

        $restrictedSucceeded = false;
        try {
            $validator->validateSchema(self::violatingData(), self::RESTRICTED_SUBJECT_REF);
            $restrictedSucceeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected restricted dialect to skip minimum, got: %s', $e->getMessage()));
        }

        self::assertTrue($restrictedSucceeded);

        $this->expectException(ValidationException::class);
        $validator->validateSchema(self::violatingData(), self::CANONICAL_SUBJECT_REF);
    }

    #[Test]
    public function restricted_subject_skips_minimum_after_canonical_subject_was_validated_first(): void
    {
        $validator = self::buildValidator();

        $canonicalThrew = false;
        try {
            $validator->validateSchema(self::violatingData(), self::CANONICAL_SUBJECT_REF);
        } catch (ValidationException) {
            $canonicalThrew = true;
        }

        self::assertTrue($canonicalThrew);

        $restrictedSucceeded = false;
        try {
            $validator->validateSchema(self::violatingData(), self::RESTRICTED_SUBJECT_REF);
            $restrictedSucceeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected restricted dialect to skip minimum after canonical validation, got: %s', $e->getMessage()));
        }

        self::assertTrue($restrictedSucceeded);
    }

    #[Test]
    public function canonical_subject_accepts_valid_data_after_restricted_subject_was_validated_first(): void
    {
        $validator = self::buildValidator();

        $restrictedSucceeded = false;
        try {
            $validator->validateSchema(self::violatingData(), self::RESTRICTED_SUBJECT_REF);
            $restrictedSucceeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected restricted dialect to skip minimum, got: %s', $e->getMessage()));
        }

        self::assertTrue($restrictedSucceeded);

        $canonicalSucceeded = false;
        try {
            $validator->validateSchema(self::validData(), self::CANONICAL_SUBJECT_REF);
            $canonicalSucceeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected canonical dialect to accept valid data, got: %s', $e->getMessage()));
        }

        self::assertTrue($canonicalSucceeded);
    }

    private static function buildValidator(): OpenApiValidatorInterface
    {
        return OpenApiValidatorBuilder::create()
            ->withDocument(self::METASCHEMA_NO_VALIDATION_URI, self::noValidationMetaschema())
            ->fromJsonString(self::specDocument())
            ->build();
    }

    private static function specDocument(): string
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Dialect Cache API',
                'version' => '1.0.0',
            ],
            'components' => [
                'schemas' => [
                    'RestrictedSubject' => [
                        '$schema' => self::METASCHEMA_NO_VALIDATION_URI,
                        'type' => 'object',
                        'properties' => [
                            'shared' => ['$ref' => '#/components/schemas/Shared'],
                        ],
                    ],
                    'CanonicalSubject' => [
                        'type' => 'object',
                        'properties' => [
                            'shared' => ['$ref' => '#/components/schemas/Shared'],
                        ],
                    ],
                    'Shared' => [
                        'properties' => [
                            'numberProperty' => ['minimum' => 10],
                        ],
                        'allOf' => [
                            ['properties' => ['compositionalProperty' => ['minimum' => 10]]],
                        ],
                    ],
                ],
            ],
        ];

        return self::encode($document);
    }

    private static function noValidationMetaschema(): string
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Metaschema without validation vocabulary',
                'version' => '1.0.0',
            ],
            '$self' => self::METASCHEMA_NO_VALIDATION_URI,
            'components' => [
                'schemas' => [
                    'Subject' => [
                        '$id' => self::METASCHEMA_NO_VALIDATION_URI,
                        '$vocabulary' => [
                            'https://json-schema.org/draft/2020-12/vocab/applicator' => true,
                            'https://json-schema.org/draft/2020-12/vocab/core' => true,
                        ],
                    ],
                ],
            ],
        ];

        return self::encode($document);
    }

    /**
     * @return array<string, array<string, array<string, int>>>
     */
    private static function violatingData(): array
    {
        return ['shared' => ['numberProperty' => 1, 'compositionalProperty' => 1]];
    }

    /**
     * @return array<string, array<string, array<string, int>>>
     */
    private static function validData(): array
    {
        return ['shared' => ['numberProperty' => 20, 'compositionalProperty' => 20]];
    }

    /**
     * @param array<array-key, mixed> $document
     */
    private static function encode(array $document): string
    {
        return (string) json_encode($document, JSON_THROW_ON_ERROR);
    }
}
