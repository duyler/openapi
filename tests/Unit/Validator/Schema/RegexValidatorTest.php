<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Test\Unit\Validator\Schema;

use Duyler\OpenApi\Validator\Exception\InvalidPatternException;
use Duyler\OpenApi\Validator\Internal\LruCache;
use Duyler\OpenApi\Validator\PregExecutor;
use Duyler\OpenApi\Validator\Schema\RegexValidator;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function hrtime;
use function preg_match;
use function sprintf;
use function count;
use function str_repeat;

final class RegexValidatorTest extends TestCase
{
    private RegexValidator $validator;

    #[Override]
    protected function setUp(): void
    {
        $this->validator = new RegexValidator();
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($this->validator);
    }

    #[Test]
    public function valid_pattern_passes(): void
    {
        $pattern = '/^test$/';
        $result = $this->validator->validate($pattern);
        self::assertSame($pattern, $result);
    }

    #[Test]
    public function valid_pattern_without_delimiters_passes(): void
    {
        $pattern = '^test$';
        $result = $this->validator->validate('/' . $pattern . '/');
        self::assertSame('/' . $pattern . '/', $result);
    }

    #[Test]
    public function invalid_pattern_throws_error(): void
    {
        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "[invalid":');
        $this->validator->validate('[invalid');
    }

    #[Test]
    public function invalid_pattern_with_unclosed_bracket_throws_error(): void
    {
        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "[0-9":');
        $this->validator->validate('[0-9');
    }

    #[Test]
    public function pattern_without_delimiters_normalized(): void
    {
        $result = $this->validator->normalize('^test$');
        self::assertSame('#^test$#u', $result);
    }

    #[Test]
    public function pattern_with_delimiters_not_normalized(): void
    {
        $result = $this->validator->normalize('/^test$/');
        self::assertSame('/^test$/u', $result);
    }

    #[Test]
    public function empty_pattern_valid(): void
    {
        $pattern = '//';
        $result = $this->validator->validate($pattern);
        self::assertSame($pattern, $result);
    }

    #[Test]
    public function complex_pattern_valid(): void
    {
        $pattern = '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/';
        $result = $this->validator->validate($pattern);
        self::assertSame($pattern, $result);
    }

    #[Test]
    public function pattern_with_modifiers_valid(): void
    {
        $pattern = '/test/i';
        $result = $this->validator->validate($pattern);
        self::assertSame($pattern, $result);
    }

    #[Test]
    public function pattern_with_field_name_included_in_exception(): void
    {
        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "[invalid": PCRE runtime error: PCRE error ');
        $this->validator->validate('[invalid', 'test field');
    }

    #[Test]
    public function throw_error_for_empty_pattern(): void
    {
        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Invalid regex pattern "": Empty pattern is not allowed');
        $this->validator->validate('');
    }

    #[Test]
    public function normalize_pattern_with_forward_slash(): void
    {
        $result = $this->validator->normalize('path/to/resource');

        self::assertSame('#path/to/resource#u', $result);

        self::assertSame(1, preg_match($result, 'path/to/resource'));
        self::assertSame(0, preg_match($result, 'other/value'));
    }

    #[Test]
    public function normalize_pattern_with_tilde(): void
    {
        $result = $this->validator->normalize('hello~world');

        self::assertSame('#hello~world#u', $result);

        self::assertSame(1, preg_match($result, 'hello~world'));
    }

    #[Test]
    public function normalize_pattern_with_hash(): void
    {
        $result = $this->validator->normalize('section#anchor');

        self::assertSame('~section#anchor~u', $result);

        self::assertSame(1, preg_match($result, 'section#anchor'));
    }

    #[Test]
    public function normalize_pattern_with_slash_tilde_and_hash(): void
    {
        $result = $this->validator->normalize('path/~value#frag');

        self::assertSame('!path/~value#frag!u', $result);

        self::assertSame(1, preg_match($result, 'path/~value#frag'));
    }

    #[Test]
    public function validate_pattern_with_slash_delimiters_and_forward_slash_inside(): void
    {
        $pattern = '/path\/to\/resource/';
        $result = $this->validator->validate($pattern);
        self::assertSame($pattern, $result);
    }

    #[Test]
    public function normalize_simple_path_pattern_works_with_preg_match(): void
    {
        $normalized = $this->validator->normalize('path/to/resource');

        self::assertSame(1, preg_match($normalized, '/some/path/to/resource/here'));
    }

    #[Test]
    public function normalize_already_delimited_pattern_gets_unicode_modifier(): void
    {
        $result = $this->validator->normalize('/^test$/');
        self::assertSame('/^test$/u', $result);
    }

    #[Test]
    public function normalize_hash_delimited_pattern_gets_unicode_modifier(): void
    {
        $result = $this->validator->normalize('#^test$#');
        self::assertSame('#^test$#u', $result);
    }

    #[Test]
    public function normalize_tilde_delimited_pattern_gets_unicode_modifier(): void
    {
        $result = $this->validator->normalize('~^test$~');
        self::assertSame('~^test$~u', $result);
    }

    #[Test]
    public function normalize_delimited_pattern_with_existing_unicode_modifier_unchanged(): void
    {
        $result = $this->validator->normalize('#^test$#u');
        self::assertSame('#^test$#u', $result);
    }

    #[Test]
    public function normalize_pattern_with_all_delimiter_candidates_and_slash(): void
    {
        $result = $this->validator->normalize('#~!|@%+;path/to/resource');

        self::assertSame('/#~!|@%+;path\/to\/resource/u', $result);

        self::assertSame(1, preg_match($result, '#~!|@%+;path/to/resource'));
        self::assertSame(0, preg_match($result, 'other/value'));
    }

    #[Test]
    public function normalize_pattern_with_pipe_at_and_slash(): void
    {
        $result = $this->validator->normalize('path|value@here/now');

        self::assertSame('#path|value@here/now#u', $result);

        self::assertSame(1, preg_match($result, 'path|value@here/now'));
    }

    #[Test]
    public function normalize_pattern_with_all_old_candidates_plus_slash(): void
    {
        $result = $this->validator->normalize('#~|path/to/resource');

        self::assertSame('!#~|path/to/resource!u', $result);

        self::assertSame(1, preg_match($result, '#~|path/to/resource'));
    }

    #[Test]
    public function normalize_returns_same_result_on_repeated_call(): void
    {
        $first = $this->validator->normalize('^cached$');
        $second = $this->validator->normalize('^cached$');

        self::assertSame($first, $second);
    }

    #[Test]
    public function clear_resets_normalize_cache(): void
    {
        $before = $this->validator->normalize('^cached$');

        $this->validator->clear();

        $after = $this->validator->normalize('^cached$');

        self::assertSame($before, $after);
        self::assertSame(1, $this->normalizeCacheSize());
    }

    #[Test]
    public function normalize_cache_does_not_affect_different_patterns(): void
    {
        $alpha = $this->validator->normalize('^alpha$');
        $beta = $this->validator->normalize('^beta$');

        self::assertNotSame($alpha, $beta);

        self::assertSame(1, preg_match($alpha, 'alpha'));
        self::assertSame(0, preg_match($alpha, 'beta'));

        self::assertSame(1, preg_match($beta, 'beta'));
        self::assertSame(0, preg_match($beta, 'alpha'));
    }

    #[Test]
    public function constructor_rejects_max_size_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Max size must be at least 1, got 0');

        new RegexValidator(0);
    }

    #[Test]
    public function constructor_accepts_max_size_of_one(): void
    {
        $validator = new RegexValidator(maxSize: 1);

        $validator->normalize('^a$');
        $validator->normalize('^b$');

        self::assertSame('#^b$#u', $validator->normalize('^b$'));
    }

    #[Test]
    public function normalize_pattern_starting_with_backslash_wraps_with_delimiter(): void
    {
        $result = $this->validator->normalize('\d+');

        self::assertSame('#\d+#u', $result);
        self::assertSame(1, preg_match($result, '123'));
    }

    #[Test]
    public function normalize_pattern_starting_with_space_wraps_with_delimiter(): void
    {
        $result = $this->validator->normalize(' test');

        self::assertSame('# test#u', $result);
        self::assertSame(1, preg_match($result, ' test'));
    }

    #[Test]
    public function normalize_pattern_with_single_occurrence_first_char_wraps_with_delimiter(): void
    {
        $result = $this->validator->normalize('#abc');

        self::assertNotSame('#abc', $result);
        self::assertSame(1, preg_match($result, '#abc'));
    }

    #[Test]
    public function normalize_delimited_pattern_with_valid_modifier_keeps_delimiters(): void
    {
        $result = $this->validator->normalize('#test#i');

        self::assertSame('#test#iu', $result);
    }

    #[Test]
    public function normalize_delimited_pattern_with_empty_modifier_keeps_delimiters(): void
    {
        $result = $this->validator->normalize('#test#');

        self::assertSame('#test#u', $result);
    }

    #[Test]
    public function normalize_pattern_with_invalid_modifier_chars_wraps_with_delimiter(): void
    {
        $result = $this->validator->normalize('#test#e');

        self::assertNotSame('#test#e', $result);
    }

    #[Test]
    public function normalize_translates_unicode_property_escape_to_category(): void
    {
        $result = $this->validator->normalize('^\\p{Letter}+$');

        self::assertSame('#^\\p{L}+$#u', $result);
        self::assertSame(1, preg_match($result, 'ÀBc'));
        self::assertSame(0, preg_match($result, '123'));
    }

    #[Test]
    public function normalize_translates_uppercase_unicode_property_escape_to_category(): void
    {
        $result = $this->validator->normalize('^\\P{Letter}+$');

        self::assertSame('#^\\P{L}+$#u', $result);
        self::assertSame(1, preg_match($result, '123'));
        self::assertSame(0, preg_match($result, 'ÀBc'));
    }

    #[Test]
    public function normalize_translates_all_known_unicode_category_aliases(): void
    {
        self::assertSame('#\\p{Lu}#u', $this->validator->normalize('\\p{Uppercase_Letter}'));
        self::assertSame('#\\p{Nd}#u', $this->validator->normalize('\\p{Decimal_Number}'));
        self::assertSame('#\\p{Cs}#u', $this->validator->normalize('\\p{Surrogate}'));
    }

    #[Test]
    public function normalize_keeps_unknown_unicode_property_name_untouched(): void
    {
        $result = $this->validator->normalize('^\\p{Unknown_Property}+$');

        self::assertSame('#^\\p{Unknown_Property}+$#u', $result);
    }

    #[Test]
    public function normalized_pattern_matches_non_bmp_code_points(): void
    {
        $result = $this->validator->normalize('^👍+$');

        self::assertSame('#^👍+$#u', $result);
        self::assertSame(1, preg_match($result, '👍'));
        self::assertSame(0, preg_match($result, 'a'));
    }

    #[Test]
    public function normalized_unicode_category_pattern_matches_astral_char(): void
    {
        $result = $this->validator->normalize('^\\p{Letter}{2}$');

        self::assertSame(1, preg_match($result, '𝐀a'));
        self::assertSame(0, preg_match($result, '𝄞'));
    }

    #[Test]
    public function constructor_rejects_negative_max_size(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RegexValidator(-3);
    }

    #[Test]
    public function eviction_keeps_normalize_cache_at_max_size_after_overflow(): void
    {
        $validator = new RegexValidator(maxSize: 3);

        $validator->normalize('p1');
        $validator->normalize('p2');
        $validator->normalize('p3');
        $validator->normalize('p4');

        self::assertSame(3, $this->normalizeCacheSize($validator));
    }

    #[Test]
    public function eviction_removes_least_recently_used_pattern(): void
    {
        $validator = new RegexValidator(maxSize: 3);

        $validator->normalize('p1');
        $validator->normalize('p2');
        $validator->normalize('p3');
        $validator->normalize('p1');
        $validator->normalize('p4');

        $keys = $this->normalizeCacheKeys($validator);

        self::assertContains('p1', $keys);
        self::assertContains('p3', $keys);
        self::assertContains('p4', $keys);
        self::assertNotContains('p2', $keys);
    }

    #[Test]
    public function default_capacity_holds_512_entries_and_evicts_on_513(): void
    {
        for ($i = 0; $i < 512; ++$i) {
            $this->validator->normalize(sprintf('pat%d', $i));
        }

        self::assertSame(512, $this->normalizeCacheSize());

        $this->validator->normalize('overflow');

        self::assertSame(512, $this->normalizeCacheSize());
        self::assertNotContains('pat0', $this->normalizeCacheKeys());
        self::assertContains('overflow', $this->normalizeCacheKeys());
    }

    #[Test]
    public function touch_promotes_pattern_to_most_recently_used(): void
    {
        $validator = new RegexValidator(maxSize: 2);

        $validator->normalize('p1');
        $validator->normalize('p2');
        $validator->normalize('p1');
        $validator->normalize('p3');

        $keys = $this->normalizeCacheKeys($validator);

        self::assertContains('p1', $keys);
        self::assertContains('p3', $keys);
        self::assertNotContains('p2', $keys);
    }

    #[Test]
    public function clear_empties_normalize_cache_and_allows_reuse(): void
    {
        $this->validator->normalize('^a$');
        $this->validator->normalize('^b$');

        self::assertSame(2, $this->normalizeCacheSize());

        $this->validator->clear();

        self::assertSame(0, $this->normalizeCacheSize());

        $result = $this->validator->normalize('^a$');

        self::assertSame('#^a$#u', $result);
        self::assertSame(1, $this->normalizeCacheSize());
    }

    #[Test]
    public function validate_does_not_populate_normalize_cache(): void
    {
        $this->validator->validate('/^test$/');

        self::assertSame(0, $this->normalizeCacheSize());
    }

    #[Test]
    public function pattern_length_limit_exceeded_throws_invalid_pattern_exception(): void
    {
        $tooLongPattern = '/' . str_repeat('a', 1025) . '/';

        $this->expectException(InvalidPatternException::class);
        $this->expectExceptionMessage('Pattern exceeds maximum length of 1024 bytes');

        $this->validator->normalize($tooLongPattern);
    }

    #[Test]
    public function pattern_length_just_at_limit_is_accepted(): void
    {
        $pattern = '/' . str_repeat('a', 1022) . '/';

        $result = $this->validator->validate($pattern);

        self::assertSame($pattern, $result);
    }

    #[Test]
    public function pattern_length_limit_reports_actual_pattern_size(): void
    {
        $tooLongPattern = '/' . str_repeat('b', 2048) . '/';

        try {
            $this->validator->normalize($tooLongPattern);
            self::fail('Expected InvalidPatternException on oversized pattern');
        } catch (InvalidPatternException $exception) {
            self::assertStringContainsString(
                'Pattern exceeds maximum length of 1024 bytes',
                $exception->getMessage(),
            );
        }
    }

    #[Test]
    public function validate_routes_catastrophic_backtracking_pattern_through_preg_executor(): void
    {
        $validator = new RegexValidator(pregExecutor: new PregExecutor(maxBacktracks: 1000));

        $pattern = '/(a+)+$/';

        $start = hrtime(true);
        $result = $validator->validate($pattern);
        $elapsedMilliseconds = (hrtime(true) - $start) / 1_000_000;

        self::assertSame($pattern, $result);
        self::assertLessThan(
            2000,
            $elapsedMilliseconds,
            sprintf('PregExecutor-backed validate() must remain fast; took %.2f ms', $elapsedMilliseconds),
        );
    }

    #[Test]
    public function constructor_accepts_preg_executor_argument(): void
    {
        $pregExecutor = new PregExecutor(maxBacktracks: 500);
        $validator = new RegexValidator(pregExecutor: $pregExecutor);

        self::assertSame('/^abc$/', $validator->validate('/^abc$/'));
    }

    /**
     * @return int<0, max>
     */
    private function normalizeCacheSize(?RegexValidator $validator = null): int
    {
        return count($this->normalizeCacheArray($validator ?? $this->validator));
    }

    /**
     * @return list<string>
     */
    private function normalizeCacheKeys(?RegexValidator $validator = null): array
    {
        /** @var array<string, string> $data */
        $data = $this->normalizeCacheArray($validator ?? $this->validator);

        return array_keys($data);
    }

    /**
     * @return array<string, string>
     */
    private function normalizeCacheArray(RegexValidator $validator): array
    {
        $reflection = new ReflectionClass($validator);
        $property = $reflection->getProperty('normalizeCache');

        /** @var LruCache<string, string> $lruCache */
        $lruCache = $property->getValue($validator);

        $lruReflection = new ReflectionClass($lruCache);
        $itemsProperty = $lruReflection->getProperty('items');

        /** @var array<string, string> $value */
        $value = $itemsProperty->getValue($lruCache);

        return $value;
    }
}
