<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\SchemaValidator;

/** @internal */
interface VocabularyAware
{
    public const string VOCAB_VALIDATION = 'https://json-schema.org/draft/2020-12/vocab/validation';
    public const string VOCAB_APPLICATOR = 'https://json-schema.org/draft/2020-12/vocab/applicator';
    public const string VOCAB_UNEVALUATED = 'https://json-schema.org/draft/2020-12/vocab/unevaluated';
    public const string VOCAB_META_DATA = 'https://json-schema.org/draft/2020-12/vocab/meta-data';
    public const string VOCAB_CONTENT = 'https://json-schema.org/draft/2020-12/vocab/content';
    public const string VOCAB_FORMAT_ANNOTATION = 'https://json-schema.org/draft/2020-12/vocab/format-annotation';
    public const string VOCAB_FORMAT_ASSERTION = 'https://json-schema.org/draft/2020-12/vocab/format-assertion';

    /** @return list<string> */
    public function vocabularyUris(): array;
}
