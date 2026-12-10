<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;

/**
 * ASTCC-SEC-006: every first-party exercise table value must be escaped.
 */
final class AdminExercisesOutputTest extends TestCase
{
    public function test_exercise_table_values_are_escaped(): void
    {
        Functions\when('wp_nonce_field')->justReturn(null);
        Functions\when('submit_button')->alias(
            static function (string $text = ''): void {
                echo '<button type="submit">' . $text . '</button>';
            }
        );
        Functions\when('esc_html')->alias(
            static fn(mixed $value): string => htmlspecialchars(
                (string) $value,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            )
        );
        Functions\when('esc_attr')->alias(
            static fn(mixed $value): string => htmlspecialchars(
                (string) $value,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            )
        );

        $attack = '</td><script>alert(1)</script>';
        $exercises = [
            [
                'exercise_id' => 9,
                'exercise_name' => $attack,
                'is_time' => true,
                'min' => '1' . $attack,
                'max' => '2' . $attack,
                'exercise_type' => $attack,
                'exercise_description' => $attack,
            ],
        ];

        ob_start();
        try {
            include dirname(__DIR__, 2) .
                '/src/admin/partials/course-customizer-exercises-display.php';
        } finally {
            $html = (string) ob_get_clean();
        }

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString($attack, $html);
        $this->assertStringContainsString(
            '&lt;/td&gt;&lt;script&gt;alert(1)&lt;/script&gt;',
            $html
        );
    }
}
