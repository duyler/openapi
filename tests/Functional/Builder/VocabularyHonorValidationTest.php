<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Functional\Builder;

use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Builder\OpenApiValidatorInterface;
use Duyler\OpenApi\Event\ArrayDispatcher;
use Duyler\OpenApi\Event\VocabularyDisabledWarningEvent;
use Duyler\OpenApi\Validator\Exception\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sprintf;

use const JSON_THROW_ON_ERROR;

final class VocabularyHonorValidationTest extends TestCase
{
    private const string METASCHEMA_NO_VALIDATION_URI = 'http://localhost:1234/draft2020-12/metaschema-no-validation.json';

    private const string METASCHEMA_OPTIONAL_VOCABULARY_URI = 'http://localhost:1234/draft2020-12/metaschema-optional-vocabulary.json';

    private const string CUSTOM_VOCABULARY_URI = 'http://localhost:1234/draft2020-12/vocab/custom';

    private const string SUBJECT_REF = '#/components/schemas/Subject';

    #[Test]
    public function no_validation_dialect_honors_invalid_number(): void
    {
        $validator = self::buildNoValidationSpec();

        $succeeded = false;
        try {
            $validator->validateSchema(['numberProperty' => 1], self::SUBJECT_REF);
            $succeeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected minimum to be ignored without validation vocabulary, got: %s', $e->getMessage()));
        }

        self::assertTrue($succeeded);
    }

    #[Test]
    public function no_validation_dialect_honors_valid_number(): void
    {
        $validator = self::buildNoValidationSpec();

        $succeeded = false;
        try {
            $validator->validateSchema(['numberProperty' => 20], self::SUBJECT_REF);
            $succeeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected valid number to pass, got: %s', $e->getMessage()));
        }

        self::assertTrue($succeeded);
    }

    #[Test]
    public function applicator_vocabulary_still_rejects_bad_property(): void
    {
        $validator = self::buildNoValidationSpec();

        $this->expectException(ValidationException::class);
        $validator->validateSchema(
            ['badProperty' => 'this property should not exist'],
            self::SUBJECT_REF,
        );
    }

    #[Test]
    public function optional_vocabulary_metastore_keeps_type_active_for_string_value(): void
    {
        $validator = self::buildOptionalVocabularySpec();

        $this->expectException(ValidationException::class);
        $validator->validateSchema('foobar', self::SUBJECT_REF);
    }

    #[Test]
    public function optional_vocabulary_metastore_accepts_number_value(): void
    {
        $validator = self::buildOptionalVocabularySpec();

        $succeeded = false;
        try {
            $validator->validateSchema(20, self::SUBJECT_REF);
            $succeeded = true;
        } catch (ValidationException $e) {
            self::fail(sprintf('Expected number value to pass, got: %s', $e->getMessage()));
        }

        self::assertTrue($succeeded);
    }

    #[Test]
    public function unrecognized_optional_vocabulary_emits_disabled_warning(): void
    {
        $vocabularyWarnings = [];
        $dispatcher = new ArrayDispatcher([
            VocabularyDisabledWarningEvent::class => [
                static function (VocabularyDisabledWarningEvent $event) use (&$vocabularyWarnings): void {
                    $vocabularyWarnings[] = $event;
                },
            ],
        ]);

        $validator = OpenApiValidatorBuilder::create()
            ->fromJsonString(self::specWithCustomVocabulary())
            ->withDocument(self::METASCHEMA_NO_VALIDATION_URI, self::noValidationMetaschema())
            ->withEventDispatcher($dispatcher)
            ->build();

        self::assertInstanceOf(OpenApiValidatorInterface::class, $validator);
        self::assertCount(1, $vocabularyWarnings);
        self::assertSame(self::CUSTOM_VOCABULARY_URI, $vocabularyWarnings[0]->vocabularyUri);
    }

    private static function buildNoValidationSpec(): OpenApiValidatorInterface
    {
        $subject = [
            '$id' => 'https://schema/using/no/validation',
            '$schema' => self::METASCHEMA_NO_VALIDATION_URI,
            'properties' => [
                'badProperty' => false,
                'numberProperty' => ['minimum' => 10],
            ],
        ];

        return self::buildSpecWithSubject($subject, self::noValidationMetaschema(), self::METASCHEMA_NO_VALIDATION_URI);
    }

    private static function buildOptionalVocabularySpec(): OpenApiValidatorInterface
    {
        $subject = [
            '$schema' => self::METASCHEMA_OPTIONAL_VOCABULARY_URI,
            'type' => 'number',
        ];

        return self::buildSpecWithSubject($subject, self::optionalVocabularyMetaschema(), self::METASCHEMA_OPTIONAL_VOCABULARY_URI);
    }

    private static function buildSpecWithSubject(
        array $subject,
        string $metaschemaDocument,
        string $metaschemaUri,
    ): OpenApiValidatorInterface {
        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Vocabulary Honor API',
                'version' => '1.0.0',
            ],
            'components' => [
                'schemas' => [
                    'Subject' => $subject,
                ],
            ],
        ];

        return OpenApiValidatorBuilder::create()
            ->withDocument($metaschemaUri, $metaschemaDocument)
            ->fromJsonString(self::encode($document))
            ->build();
    }

    private static function specWithCustomVocabulary(): string
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Vocabulary Honor API',
                'version' => '1.0.0',
            ],
            'components' => [
                'schemas' => [
                    'Subject' => [
                        'type' => 'object',
                        '$vocabulary' => [
                            self::CUSTOM_VOCABULARY_URI => false,
                        ],
                    ],
                ],
            ],
        ];

        return self::encode($document);
    }

    private static function noValidationMetaschema(): string
    {
        return self::metaschemaDocument(self::METASCHEMA_NO_VALIDATION_URI, [
            'https://json-schema.org/draft/2020-12/vocab/applicator' => true,
            'https://json-schema.org/draft/2020-12/vocab/core' => true,
        ]);
    }

    private static function optionalVocabularyMetaschema(): string
    {
        return self::metaschemaDocument(self::METASCHEMA_OPTIONAL_VOCABULARY_URI, [
            'https://json-schema.org/draft/2020-12/vocab/validation' => true,
            'https://json-schema.org/draft/2020-12/vocab/core' => true,
            self::CUSTOM_VOCABULARY_URI => false,
        ]);
    }

    /**
     * @param array<string, bool> $vocabulary
     */
    private static function metaschemaDocument(string $metaschemaUri, array $vocabulary): string
    {
        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Vocabulary Honor metaschema',
                'version' => '1.0.0',
            ],
            '$self' => $metaschemaUri,
            'components' => [
                'schemas' => [
                    'Subject' => [
                        '$id' => $metaschemaUri,
                        '$vocabulary' => $vocabulary,
                    ],
                ],
            ],
        ];

        return self::encode($document);
    }

    /**
     * @param array<array-key, mixed> $document
     */
    private static function encode(array $document): string
    {
        return (string) json_encode($document, JSON_THROW_ON_ERROR);
    }
}
