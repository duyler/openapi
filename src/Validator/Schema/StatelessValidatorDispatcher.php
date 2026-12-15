<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema;

use Duyler\OpenApi\Schema\Model\Schema;
use Duyler\OpenApi\Validator\Error\Internal\ValidationContextInit;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Schema\Internal\ApplicableValidators;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialectResolver;
use Duyler\OpenApi\Validator\SchemaValidator\SchemaValidatorInterface;
use Duyler\OpenApi\Validator\ValidatorPool;
use Override;
use WeakMap;

final class StatelessValidatorDispatcher implements SchemaValidatorInterface
{
    /** @var WeakMap<Schema, list<SchemaValidatorInterface>> */
    private WeakMap $applicableValidators;

    /**
     * @param list<SchemaValidatorInterface> $validators
     */
    public function __construct(
        private readonly array $validators,
        private readonly ValidatorPool $pool,
        private readonly ?SchemaDialectResolver $dialectResolver = null,
    ) {
        /** @var WeakMap<Schema, list<SchemaValidatorInterface>> $applicableValidators */
        $applicableValidators = new WeakMap();
        $this->applicableValidators = $applicableValidators;
    }

    #[Override]
    public function validate(mixed $data, Schema $schema, ?ValidationContext $context = null): void
    {
        $context ??= ValidationContext::fromInit(new ValidationContextInit(pool: $this->pool));

        $context->incrementDepth();

        $entersDynamicScope = null !== $schema->id || $context->hasEmptyDynamicScope();

        if ($entersDynamicScope) {
            $context->enterDynamicScope($schema);
        }

        try {
            $context->annotateSchemaExtras($schema);

            $leavesDialectScope = false;

            if (null !== $schema->jsonSchemaDialect && null !== $this->dialectResolver) {
                $context->enterDialectScope($this->dialectResolver->resolve($schema->jsonSchemaDialect));
                $leavesDialectScope = true;
            }

            try {
                foreach ($this->applicableValidators($schema, $context->currentDialect()) as $validator) {
                    $validator->validate($data, $schema, $context);
                }
            } finally {
                if ($leavesDialectScope) {
                    $context->leaveDialectScope();
                }
            }
        } finally {
            if ($entersDynamicScope) {
                $context->leaveDynamicScope();
            }

            $context->decrementDepth();
        }
    }

    /**
     * @return list<SchemaValidatorInterface>
     */
    private function applicableValidators(Schema $schema, SchemaDialect $dialect): array
    {
        if (false === $dialect->isFull()) {
            return $this->computeApplicableValidators($schema, $dialect);
        }

        /** @var list<SchemaValidatorInterface> $cached */
        $cached = $this->applicableValidators[$schema] ?? $this->computeApplicableValidators($schema, $dialect);
        $this->applicableValidators[$schema] = $cached;

        return $cached;
    }

    /**
     * @return list<SchemaValidatorInterface>
     */
    private function computeApplicableValidators(Schema $schema, SchemaDialect $dialect): array
    {
        return ApplicableValidators::filter($this->validators, $schema, $dialect);
    }
}
