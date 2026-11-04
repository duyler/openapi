<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Schema\Parser;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Schema\Parser\Internal\ArraySchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\CompositionSchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\ExtrasSchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\ObjectSchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\ObjectTypeHelper;
use Duyler\OpenApi\Schema\Parser\Internal\ResourceSchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\ScalarSchemaKeywordParser;
use Duyler\OpenApi\Schema\Parser\Internal\XmlSchemaKeywordParser;
use Duyler\OpenApi\Validator\Dto\DialectProfile;

use Closure;

use function is_array;
use function is_bool;

final readonly class SchemaFromArrayConverter
{
    private ScalarSchemaKeywordParser $scalarParser;
    private XmlSchemaKeywordParser $xmlParser;

    public function __construct(
        string $documentVersion = '',
        DeprecationLogger $deprecationLogger = new DeprecationLogger(),
        ?DialectProfile $dialectProfile = null,
        private ArraySchemaKeywordParser $arrayParser = new ArraySchemaKeywordParser(),
        private ObjectSchemaKeywordParser $objectParser = new ObjectSchemaKeywordParser(),
        private CompositionSchemaKeywordParser $compositionParser = new CompositionSchemaKeywordParser(),
        private ResourceSchemaKeywordParser $resourceParser = new ResourceSchemaKeywordParser(),
        private ExtrasSchemaKeywordParser $extrasParser = new ExtrasSchemaKeywordParser(),
        private bool $markExternal = false,
    ) {
        $profile = $dialectProfile ?? DialectProfile::forOpenApi31();
        $this->scalarParser = new ScalarSchemaKeywordParser($documentVersion, $deprecationLogger, $profile);
        $this->xmlParser = new XmlSchemaKeywordParser($documentVersion, $deprecationLogger);
    }

    public function fromArray(bool|array $data): Schema
    {
        if (is_bool($data)) {
            return $data ? new Schema() : new Schema(not: new Schema());
        }

        $recurse = $this->recurseClosure();
        $xml = isset($data['xml']) && is_array($data['xml'])
            ? $this->xmlParser->build(ObjectTypeHelper::asStringMixedMapOrNull($data['xml']) ?? [])
            : null;
        $extras = $this->extrasParser->build($data)['extras'];

        return new Schema(
            ...$this->scalarParser->build($data),
            ...$this->arrayParser->build($data, $recurse),
            ...$this->objectParser->build($data, $recurse),
            ...$this->compositionParser->build($data, $recurse),
            ...$this->resourceParser->build($data, $recurse),
            xml: $xml,
            extras: $extras,
            isExternal: $this->markExternal,
        );
    }

    /** @return Closure(bool|array): Schema */
    private function recurseClosure(): Closure
    {
        $converter = $this;

        return static fn(bool|array $data): Schema => $converter->fromArray($data);
    }
}
