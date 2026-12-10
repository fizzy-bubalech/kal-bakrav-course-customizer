<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;

/**
 * ASTCC-SEC-002 / ASTCC-BUG-009: the save endpoint must reject malformed payloads
 * gracefully and must not write anything for them.
 */
final class SaveQuizResultsGuardTest extends IntegrationTestCase
{
    private function student(): int
    {
        $user = get_user_by('login', 'e2e_student');
        if (!$user) {
            $this->markTestSkipped('e2e_student fixture user is missing');
        }

        return (int) $user->ID;
    }

    private function resultCountFor(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}results WHERE user_id = %d", $userId)
        );
    }

    /**
     * Sending quizData as an array must not fatal; a JSON error is the intended answer.
     */
    #[Group('known-bug')]
    public function test_array_payload_does_not_fatal(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);

        $_POST = [
            'nonce' => wp_create_nonce('my_ajax_nonce'),
            'quizData' => ['164' => '20'],
        ];
        $_REQUEST = $_POST;

        $this->interceptWpDie();
        $before = $this->resultCountFor($userId);

        try {
            course_customizer()->save_quiz_results();
            $this->fail('save_quiz_results() returned instead of ending the request');
        } catch (\RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } catch (\TypeError | \ArgumentCountError $e) {
            $this->fail('Malformed payload caused a PHP fatal: ' . $e->getMessage());
        }

        $this->assertSame($before, $this->resultCountFor($userId), 'Malformed payload wrote rows');
    }

    /**
     * A question id that does not belong to any exercise must be rejected before write.
     */
    #[Group('known-bug')]
    public function test_foreign_question_id_is_rejected(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);

        $_POST = [
            'nonce' => wp_create_nonce('my_ajax_nonce'),
            'quizData' => json_encode([999999999 => '20']),
        ];
        $_REQUEST = $_POST;

        $this->interceptWpDie();
        $before = $this->resultCountFor($userId);

        try {
            course_customizer()->save_quiz_results();
            $this->fail('save_quiz_results() returned instead of ending the request');
        } catch (\RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        }

        $this->assertSame($before, $this->resultCountFor($userId), 'Foreign question wrote rows');
    }
}
