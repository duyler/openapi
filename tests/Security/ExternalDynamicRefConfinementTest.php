<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Security;

use Duyler\OpenApi\Builder\Exception\BuilderException;
use Duyler\OpenApi\Builder\OpenApiValidatorBuilder;
use Duyler\OpenApi\Test\Support\FixtureLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function str_replace;

/**
 * @internal
 */
#[CoversClass(OpenApiValidatorBuilder::class)]
final class ExternalDynamicRefConfinementTest extends TestCase
{
    private const string DYNAMIC_REF_FILE_SCHEME_SPEC = <<<'YAML'
openapi: 3.1.0
info: {title: t, version: 1.0.0}
paths: {}
components:
  schemas:
    A:
      $dynamicRef: 'file:///etc/passwd'
YAML;

    private const string RECURSIVE_REF_SCHEMELESS_SPEC = <<<'YAML'
openapi: 3.1.0
info: {title: t, version: 1.0.0}
paths: {}
components:
  schemas:
    A:
      $recursiveRef: '/etc/passwd'
YAML;

    private const string DYNAMIC_REF_MISSING_FILE_SPEC = <<<'YAML'
openapi: 3.1.0
info: {title: t, version: 1.0.0}
paths: {}
components:
  schemas:
    A:
      $dynamicRef: 'file:///nonexistent/definitely-missing.yaml'
YAML;

    #[Test]
    public function dynamic_ref_with_file_scheme_is_rejected_on_build(): void
    {
        $this->expectException(BuilderException::class);
        $this->expectExceptionMessage(
            'Spec contains external $dynamicRef "file:///etc/passwd" but externalRefAllowedRoot is not set.',
        );

        OpenApiValidatorBuilder::create()
            ->fromYamlString(self::DYNAMIC_REF_FILE_SCHEME_SPEC)
            ->build();
    }

    #[Test]
    public function recursive_ref_with_schemeless_absolute_path_is_rejected_on_build(): void
    {
        $this->expectException(BuilderException::class);
        $this->expectExceptionMessage(
            'Spec contains external $recursiveRef "/etc/passwd" but externalRefAllowedRoot is not set.',
        );

        OpenApiValidatorBuilder::create()
            ->fromYamlString(self::RECURSIVE_REF_SCHEMELESS_SPEC)
            ->build();
    }

    #[Test]
    public function dynamic_ref_to_missing_file_is_rejected_on_build(): void
    {
        $this->expectException(BuilderException::class);
        $this->expectExceptionMessage(
            'Spec contains external $dynamicRef "file:///nonexistent/definitely-missing.yaml" '
            . 'but externalRefAllowedRoot is not set.',
        );

        OpenApiValidatorBuilder::create()
            ->fromYamlString(self::DYNAMIC_REF_MISSING_FILE_SPEC)
            ->build();
    }

    #[Test]
    public function rejection_messages_do_not_distinguish_file_existence(): void
    {
        $existingTargetMessage = $this->captureBuildMessage(self::DYNAMIC_REF_FILE_SCHEME_SPEC);
        $missingTargetMessage = $this->captureBuildMessage(self::DYNAMIC_REF_MISSING_FILE_SPEC);

        self::assertSame(
            str_replace('file:///etc/passwd', '', $existingTargetMessage),
            str_replace('file:///nonexistent/definitely-missing.yaml', '', $missingTargetMessage),
            'Detection must not turn file existence into an observable message difference (FS oracle).',
        );
    }

    #[Test]
    public function plain_ref_with_allowed_root_builds_and_keeps_ref_semantics(): void
    {
        $fixtureRoot = FixtureLocator::path('Security');

        $yaml = <<<'YAML'
openapi: 3.1.0
info: {title: t, version: 1.0.0}
paths: {}
components:
  schemas:
    Decoy:
      $ref: 'decoy-tokens.yaml'
YAML;

        $validator = OpenApiValidatorBuilder::create()
            ->fromYamlString($yaml)
            ->withExternalRefAllowedRoot($fixtureRoot)
            ->build();

        self::assertSame('3.1.0', $validator->getDocument()->openapi);
    }

    #[Test]
    public function registered_document_with_external_dynamic_ref_is_rejected_on_build(): void
    {
        $builder = OpenApiValidatorBuilder::create()
            ->fromYamlString($this->cleanSpecYaml())
            ->withDocument(
                'urn:inner:doc',
                '{"openapi": "3.1.0", "info": {"title": "inner", "version": "1.0.0"}, "paths": {}, '
                . '"components": {"schemas": {"A": {"$dynamicRef": "file:///etc/passwd"}}}}',
            );

        try {
            $builder->build();
            self::fail('Registered document with external $dynamicRef must throw BuilderException on build.');
        } catch (BuilderException $e) {
            self::assertStringContainsString(
                'Registered document "urn:inner:doc" contains external $dynamicRef "file:///etc/passwd"',
                $e->getMessage(),
            );
        }
    }

    private function captureBuildMessage(string $spec): string
    {
        try {
            OpenApiValidatorBuilder::create()
                ->fromYamlString($spec)
                ->build();

            self::fail('Spec with an external ref must not build without allowedRoot.');
        } catch (BuilderException $e) {
            return $e->getMessage();
        }
    }

    private function cleanSpecYaml(): string
    {
        return <<<'YAML'
openapi: 3.1.0
info: {title: t, version: 1.0.0}
paths: {}
components:
  schemas:
    Local:
      type: object
      properties:
        id:
          type: string
YAML;
    }
}
