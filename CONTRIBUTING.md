# Contributing to Duyler Package

Thank you for your interest in contributing! This document provides guidelines for contributing to the project.

## Running Tests

```bash
# Run all tests
make tests

# Run specific test suite
php vendor/bin/phpunit tests/Unit

# Generate coverage report
make coverage
```

The test suite must produce a clean run by definition: zero skipped, incomplete, deprecated, risky, or warning outcomes (enforced by the `failOn*` attributes in `phpunit.xml`, including `failOnSkipped="true"`). The excluded sections of the vendored JSON-Schema-Test-Suite do not generate test cases at all (see [Vendored test fixtures](#vendored-test-fixtures)); a failing test must not be skipped. If the environment cannot support a full run (see [Vendored test fixtures](#vendored-test-fixtures) for the requirements), the run must fail with a stated reason instead of skipping tests silently. Exclude lists for individual tests or environments are not maintained.

## Code Style

This project follows PER-CS coding standard.

```bash
# Fix code style automatically
make cs-fix
```

## Static Analysis

```bash
# Run Psalm static analyzer
make psalm
```

## Type Safety

- Always use `declare(strict_types=1);`
- All methods must have proper type hints
- No suppression of static analysis errors

## Writing Tests

- Use `#[Test]` attribute instead of `test_` prefix
- Follow snake_case for test method names
- Cover new code with tests
- Ensure all tests pass before submitting PR

## Vendored test fixtures

The directory `tests/Fixture/JsonSchemaTestSuite` vendors the official JSON-Schema-Test-Suite for draft 2020-12 and the draft 2020-12 metaschema. The upstream `tests/draft2020-12` section, `remotes/`, and `LICENSE` are copied into `draft2020-12/`, `remotes/`, and `LICENSE` under that directory, and the metaschema lives in `metaschema/`. The fixtures are committed to the repository, so running the tests does not require network access.

The Test-Suite pin is commit `89e83a74014617ffbe79a56d83d14d054cd11417` (recorded in `tests/Fixture/JsonSchemaTestSuite/VERSION`). It is updated with `make suite-update [COMMIT=<40-hex lowercase>]`; without `COMMIT` the default pin is checked and installed, and a run at the current pin is a no-op that exits with 0.

The metaschema pin is commit `f6fbd1936dd8a12c5f511bd77baf222e4515356e` of json-schema-spec (`schema.json` and `meta/*.json`) and is updated manually: fetch the files byte-for-byte from the canonical URIs `https://json-schema.org/draft/2020-12/schema` and `https://json-schema.org/draft/2020-12/meta/<name>`, then verify them against `tests/Fixture/JsonSchemaTestSuite/metaschema/draft2020-12/SHA256SUMS` (`sha256sum -c SHA256SUMS` run from the `metaschema/draft2020-12` directory; on macOS use `shasum -a 256 -c`). When the pin changes, update `metaschema/VERSION` and regenerate `SHA256SUMS` in the same commit.

The `COMMIT` argument goes through a commit sha format guard: the check verifies the format (40 lowercase hex characters), not a content checksum. The integrity of the vendored content rests on the git history of the fixtures and on the SHA256SUMS verification for the metaschema.

Two suite sections, `optional/ecmascript-regex.json` and `optional/format/ecmascript-regex.json`, are classified `EXCLUDED` permanently: the package engine is the PCRE dialect, and ECMA-262 conformance is not provided. Excluded sections do not generate test cases. The `ACTIVE_SECTIONS` / `PENDING_SECTIONS` / `EXCLUDED_SECTIONS` classification in `tests/Integration/JsonSchemaSuite/JsonSchemaSuiteTest.php` is part of the re-pin mechanics: sections added upstream are classified the same way when the vendored pin is updated. Excluded sections stay excluded permanently: ECMA-262 conformance is not provided and will not be added.

A full suite run requires the extensions declared in `composer.json` (composer refuses the install when any of them is missing), `proc_open` allowed in the PHP configuration, and the dev dependencies installed (`composer install`). The make targets run inside Docker (image `duyler/php-zts:8.5`).

To update the vendored fixtures:

1. Run `make suite-update [COMMIT=<new 40-hex>]`; access to github.com is required only for this step.
2. Run the full test suite with `make tests`.
3. Classify new sections; the test run fails automatically until this is done. An unclassified section produces a per-case failure in `tests/Integration/JsonSchemaSuite/JsonSchemaSuiteTest.php` (see the `ACTIVE_SECTIONS`, `PENDING_SECTIONS`, and `EXCLUDED_SECTIONS` lists), and a mismatch between the lists and the fixture tree fails the completeness guard in `tests/Unit/Support/JsonSchemaSuiteSectionsTest.php`. Add the new sections to the classification.
4. Commit the fixtures, `VERSION`, the classification, and the updated `SUITE_DEFAULT_COMMIT` in `bin/fetch-json-schema-suite.sh` as a single commit.

## Submitting Changes

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add/update tests
5. Run `make tests`, `make psalm`, `make cs-fix`, `make rector`
6. Submit a pull request

## License

By contributing, you agree that your contributions will be licensed under the MIT License.
