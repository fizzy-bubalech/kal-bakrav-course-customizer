<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Utilities;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Contract source: maintainer answers 2026-12-09.
 *
 * COUNT: integer inside the exercise's min..max, zero allowed when min is 0.
 * TIME:  MM:SS from the two UI boxes, total seconds inside min..max.
 * TEXT:  tags stripped, length <= max.
 */
final class UtilitiesValidationTest extends TestCase
{
    private ASTCC_Utilities $utilities;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('sanitize_text_field')->alias(
            static fn(string $value): string => trim(strip_tags($value))
        );
        $this->utilities = new ASTCC_Utilities();
    }

    /** @return array<string, array{string, bool}> */
    public static function countAnswers(): array
    {
        return [
            'one' => ['1', true],
            'upper bound' => ['9999', true],
            'zero' => ['0', true],
            'above upper bound' => ['10000', false],
            'negative' => ['-1', false],
            'decimal' => ['1.5', false],
            'letters' => ['abc', false],
            'empty' => ['', false],
            'quoted number' => ['"42"', false],
            'padded number' => [' 42 ', true],
        ];
    }

    #[DataProvider('countAnswers')]
    public function test_count_answers(string $answer, bool $expected): void
    {
        $this->assertSame($expected, (bool) $this->utilities->validate_quiz_answers($answer, false));
    }

    /** @return array<string, array{string, bool}> */
    public static function timeAnswers(): array
    {
        return [
            'minutes and seconds' => ['5:30', true],
            'leading zero minutes' => ['0:05', true],
            'hours minutes seconds' => ['1:02:03', true],
            'max within 24h' => ['23:59:59', true],
            'fifty nine minutes' => ['59:59', true],
            'over 24h' => ['24:00:00', true],
            'bare seconds' => ['90', false],
            'garbage' => ['ab:cd', false],
            'empty' => ['', false],
            'seconds above 59' => ['5:60', false],
        ];
    }

    #[DataProvider('timeAnswers')]
    public function test_time_answers(string $answer, bool $expected): void
    {
        $this->assertSame($expected, (bool) $this->utilities->validate_quiz_answers($answer, true));
    }

    /** @return array<string, array{string, int|false}> */
    public static function timeConversions(): array
    {
        return [
            'minutes seconds' => ['5:30', 330],
            'hours minutes seconds' => ['1:02:03', 3723],
            'zeroes' => ['0:00', 0],
            'bare seconds' => ['90', false],
            'empty' => ['', false],
            'four parts' => ['1:2:3:4', false],
        ];
    }

    #[DataProvider('timeConversions')]
    public function test_time_to_seconds(string $input, int|false $expected): void
    {
        $this->assertSame($expected, $this->utilities->time_to_seconds($input));
    }

    /**
     * Answer 1: zero is a legitimate result (no single push-up).
     *
     * @see ASTCC-SEC-002
     */
    public function test_zero_is_valid_count_when_range_allows_it(): void
    {
        $this->assertTrue((bool) $this->utilities->validate_quiz_answers('0', false));
    }

    /**
     * Answer A: the ceiling comes from the exercise's max in seconds, not 24h.
     *
     * @see ASTCC-BUG-005
     */
    public function test_time_beyond_24_hours_is_valid_when_exercise_allows_it(): void
    {
        $this->assertTrue((bool) $this->utilities->validate_quiz_answers('25:00:00', true));
    }

    /**
     * Answer 2: bare seconds are ambiguous and must not validate.
     *
     * @see ASTCC-BUG-005
     */
    public function test_bare_seconds_are_rejected(): void
    {
        $this->assertFalse((bool) $this->utilities->validate_quiz_answers('5', true));
    }

    /**
     * Answer A + 2: non-numeric time parts must be rejected, not coerced.
     *
     * @see ASTCC-BUG-005
     */
    public function test_time_to_seconds_rejects_non_numeric_parts(): void
    {
        $this->assertFalse($this->utilities->time_to_seconds('ab:cd'));
    }

    /**
     * Answer 3: TEXT answers are stripped of tags and length-checked.
     *
     * No server-side TEXT validation exists yet, so this cannot be asserted.
     *
     * @see ASTCC-SEC-002
     */
    public function test_text_answer_has_tags_stripped_and_length_enforced(): void
    {
        $validated = $this->utilities->validate_result_for_exercise('<b>חבר</b>', [
            'exercise_type' => 'TEXT',
            'min' => 1,
            'max' => 10,
        ]);

        $this->assertSame(['success' => true, 'value' => 'חבר'], $validated);
    }

    /** @see ASTCC-SEC-002 */
    public function test_text_answer_outside_length_bounds_is_rejected(): void
    {
        $validated = $this->utilities->validate_result_for_exercise('too long', [
            'exercise_type' => 'TEXT',
            'min' => 1,
            'max' => 4,
        ]);

        $this->assertFalse($validated['success']);
    }

    /** @see ASTCC-SEC-002 */
    public function test_count_uses_exercise_bounds(): void
    {
        $exercise = ['exercise_type' => 'COUNT', 'min' => 0, 'max' => 5];

        $this->assertSame(
            ['success' => true, 'value' => 0],
            $this->utilities->validate_result_for_exercise('0', $exercise)
        );
        $this->assertFalse($this->utilities->validate_result_for_exercise('6', $exercise)['success']);
    }

    /** @see ASTCC-SEC-002 */
    public function test_time_uses_exercise_bounds_beyond_twenty_four_hours(): void
    {
        $exercise = ['exercise_type' => 'TIME', 'min' => 1, 'max' => 90000];

        $this->assertSame(
            ['success' => true, 'value' => 90000],
            $this->utilities->validate_result_for_exercise('25:00:00', $exercise)
        );
        $this->assertFalse($this->utilities->validate_result_for_exercise('25:00:01', $exercise)['success']);
    }

    /** @see ASTCC-SEC-002 */
    public function test_unknown_type_is_rejected(): void
    {
        $this->assertFalse($this->utilities->validate_result_for_exercise('20', [
            'exercise_type' => 'UNKNOWN',
            'min' => 1,
            'max' => 20,
        ])['success']);
    }

    /** @see ASTCC-SEC-002 */
    public function test_array_answer_is_rejected(): void
    {
        $this->assertFalse($this->utilities->validate_result_for_exercise(['20'], [
            'exercise_type' => 'COUNT',
            'min' => 1,
            'max' => 20,
        ])['success']);
    }
}
