<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Error;

use Duyler\OpenApi\Validator\Error\Internal\ValidationContextInit;
use Duyler\OpenApi\Validator\Error\ValidationContext;
use Duyler\OpenApi\Validator\Schema\Internal\SchemaDialect;
use Duyler\OpenApi\Validator\SchemaValidator\VocabularyAware;
use Duyler\OpenApi\Validator\ValidatorPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ValidationContext::class)]
final class ValidationContextDialectStackTest extends TestCase
{
    #[Test]
    public function empty_stack_returns_full_dialect(): void
    {
        $context = $this->context();

        self::assertTrue($context->currentDialect()->isFull());
    }

    #[Test]
    public function entered_dialect_becomes_current(): void
    {
        $context = $this->context();
        $dialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_CONTENT => true]);

        $context->enterDialectScope($dialect);

        self::assertSame($dialect, $context->currentDialect());
    }

    #[Test]
    public function leave_restores_previous_top_in_lifo_order(): void
    {
        $context = $this->context();
        $outer = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_CONTENT => true]);
        $inner = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_META_DATA => true]);

        $context->enterDialectScope($outer);
        $context->enterDialectScope($inner);

        self::assertSame($inner, $context->currentDialect());

        $context->leaveDialectScope();

        self::assertSame($outer, $context->currentDialect());
    }

    #[Test]
    public function leave_on_empty_stack_keeps_full_dialect_default(): void
    {
        $context = $this->context();

        $context->leaveDialectScope();

        self::assertTrue($context->currentDialect()->isFull());
    }

    #[Test]
    public function fork_for_branch_inherits_copy_of_dialect_stack(): void
    {
        $context = $this->context();
        $dialect = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_META_DATA => true]);
        $context->enterDialectScope($dialect);

        $fork = $context->forkForBranch();

        self::assertSame($dialect, $fork->currentDialect());

        $context->leaveDialectScope();

        self::assertSame($dialect, $fork->currentDialect());
    }

    #[Test]
    public function leave_in_finally_keeps_previous_dialect_when_validation_throws(): void
    {
        $context = $this->context();
        $outer = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_CONTENT => true]);
        $inner = SchemaDialect::fromVocabulary([VocabularyAware::VOCAB_META_DATA => true]);
        $context->enterDialectScope($outer);

        $caught = null;

        try {
            try {
                $context->enterDialectScope($inner);

                throw new RuntimeException('validator failure');
            } finally {
                $context->leaveDialectScope();
            }
        } catch (RuntimeException $e) {
            $caught = $e;
        }

        self::assertNotNull($caught);
        self::assertSame($outer, $context->currentDialect());
    }

    private function context(): ValidationContext
    {
        return ValidationContext::fromInit(new ValidationContextInit(pool: new ValidatorPool()));
    }
}
