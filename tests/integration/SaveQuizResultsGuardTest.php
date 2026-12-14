<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

/**
 * ASTCC-SEC-002: real WordPress AJAX contract and persistence checks.
 */
final class SaveQuizResultsGuardTest extends IntegrationTestCase
{
    private const QUIZ_ID = 14339;
    private const SHARED_QUIZ_ID = 1366;
    private const SHARED_PRIMARY_COURSE_ID = 2988;
    private const SHARED_SECONDARY_COURSE_ID = 1504;
    private const FREE_FORM_QUIZ_ID = 3044;
    private const FREE_FORM_SECONDARY_COURSE_ID = 6744;
    private const SUBMISSION_ID = 'integration_submission_0001';

    private array $createdResultIds = [];
    private array $submissionLocks = [];
    /** @var list<array{user_id: int, course_id: int}> */
    private array $grantedCourseAccess = [];

    protected function tearDown(): void
    {
        global $wpdb;
        foreach ($this->createdResultIds as $resultId) {
            $wpdb->delete($wpdb->prefix . 'results', ['result_id' => $resultId], ['%d']);
        }
        foreach (array_unique($this->submissionLocks) as $lockName) {
            delete_option($lockName);
            wp_clear_scheduled_hook('astcc_delete_submission_lock', [$lockName]);
        }
        foreach ($this->grantedCourseAccess as $grant) {
            ld_update_course_access($grant['user_id'], $grant['course_id'], true);
        }
        $this->createdResultIds = [];
        $this->submissionLocks = [];
        $this->grantedCourseAccess = [];
        wp_set_current_user(0);

        parent::tearDown();
    }

    private function student(): int
    {
        $user = get_user_by('login', 'e2e_student');
        $this->assertNotFalse($user, 'e2e_student fixture user is required');

        return (int) $user->ID;
    }

    private function resultCountFor(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}results WHERE user_id = %d", $userId)
        );
    }

    private function preparePost(
        mixed $quizData,
        string $submissionId = self::SUBMISSION_ID,
        int $quizId = self::QUIZ_ID
    ): void {
        $_POST = [
            'nonce' => wp_create_nonce('my_ajax_nonce'),
            'quizData' => $quizData,
            'quiz_id' => $quizId,
            'submission_id' => $submissionId,
        ];
        $_REQUEST = $_POST;
    }

    private function callSave(): array
    {
        $this->interceptWpDie();
        ob_start();
        try {
            course_customizer()->save_quiz_results();
            $this->fail('save_quiz_results() returned instead of ending the request');
        } catch (\RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } catch (\TypeError | \ArgumentCountError $error) {
            $this->fail('Endpoint caused a PHP type error: ' . $error->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $response = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);

        return $response;
    }

    /** @return array{int, array} */
    private function questionFixture(int $quizId = self::QUIZ_ID): array
    {
        $questionMap = learndash_get_quiz_questions($quizId);
        $this->assertIsArray($questionMap);
        $this->assertNotSame([], $questionMap);

        foreach (array_values($questionMap) as $questionId) {
            $exercise = course_customizer()->quiz_handler->exercise_from_question_id((int) $questionId);
            if (is_array($exercise)) {
                return [(int) $questionId, $exercise];
            }
        }

        $this->fail('Fixture quiz has no mapped exercise questions.');
    }

    private function answerFor(array $exercise, bool $outsideBounds = false): string
    {
        $type = $exercise['exercise_type'];
        $min = (int) $exercise['min'];
        $max = (int) $exercise['max'];
        if ($type === 'TEXT') {
            return str_repeat('a', $outsideBounds ? $max + 1 : max(1, $min));
        }

        $seconds = $outsideBounds ? $max + 1 : $min;
        if ($type === 'COUNT') {
            return (string) $seconds;
        }

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public function test_array_payload_is_rejected_without_writes(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        $this->preparePost(['164' => '20']);
        $before = $this->resultCountFor($userId);

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertSame('Missing or invalid quiz data', $response['data']['message']);
        $this->assertSame($before, $this->resultCountFor($userId));
    }

    public function test_empty_answer_map_is_rejected_without_writes(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        $this->preparePost('{}', 'integration_empty_000001');
        $before = $this->resultCountFor($userId);

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertSame('Quiz data must be a non-empty answer map', $response['data']['message']);
        $this->assertSame($before, $this->resultCountFor($userId));
    }

    public function test_foreign_question_id_returns_exact_error(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        $this->preparePost(json_encode([999999999 => '20'], JSON_THROW_ON_ERROR), 'integration_foreign_0001');
        $before = $this->resultCountFor($userId);

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertSame('Invalid question ID: 999999999', $response['data']['message']);
        $this->assertSame($before, $this->resultCountFor($userId));
    }

    public function test_out_of_range_answer_is_rejected_without_writes(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        [$questionId, $exercise] = $this->questionFixture();
        $this->preparePost(
            json_encode([$questionId => $this->answerFor($exercise, true)], JSON_THROW_ON_ERROR),
            'integration_range_000001'
        );
        $before = $this->resultCountFor($userId);

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertStringContainsString('bounds', $response['data']['message']);
        $this->assertSame($before, $this->resultCountFor($userId));
    }

    public function test_valid_retry_is_idempotent_and_persists_once(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        [$questionId, $exercise] = $this->questionFixture();
        $this->preparePost(
            json_encode([$questionId => $this->answerFor($exercise)], JSON_THROW_ON_ERROR)
        );
        $before = $this->resultCountFor($userId);
        $this->submissionLocks[] = 'astcc_submission_' . hash(
            'sha256',
            $userId . '|' . self::QUIZ_ID . '|' . self::SUBMISSION_ID
        );

        $first = $this->callSave();
        $this->assertTrue($first['success']);
        $this->assertFalse($first['data']['duplicate']);
        $this->assertSame($before + 1, $this->resultCountFor($userId));

        global $wpdb;
        $this->createdResultIds[] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(result_id) FROM {$wpdb->prefix}results WHERE user_id = %d AND exercise_id = %d",
            $userId,
            $exercise['exercise_id']
        ));

        $second = $this->callSave();
        $this->assertTrue($second['success']);
        $this->assertTrue($second['data']['duplicate']);
        $this->assertSame($before + 1, $this->resultCountFor($userId));
    }

    public function test_logged_out_request_is_rejected(): void
    {
        wp_set_current_user(0);
        $this->preparePost('{"1":"20"}', 'integration_logged_out_01');

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertSame('Unauthorized', $response['data']['message']);
    }

    public function test_unauthorized_student_is_denied_for_shared_step_quiz(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        [$questionId, $exercise] = $this->questionFixture(self::SHARED_QUIZ_ID);
        $this->preparePost(
            json_encode([$questionId => $this->answerFor($exercise)], JSON_THROW_ON_ERROR),
            'integration_shared_deny_01',
            self::SHARED_QUIZ_ID
        );
        $before = $this->resultCountFor($userId);

        $response = $this->callSave();

        $this->assertFalse($response['success']);
        $this->assertSame('Quiz access denied', $response['data']['message']);
        $this->assertSame($before, $this->resultCountFor($userId));
    }

    public function test_secondary_shared_step_course_enrollment_persists_results(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        $this->assertFalse(
            sfwd_lms_has_access(self::SHARED_PRIMARY_COURSE_ID, $userId),
            'Fixture student must not be enrolled in the primary course'
        );

        ld_update_course_access($userId, self::SHARED_SECONDARY_COURSE_ID);
        $this->grantedCourseAccess[] = [
            'user_id' => $userId,
            'course_id' => self::SHARED_SECONDARY_COURSE_ID,
        ];

        // Confirm the legacy quiz-only call still fails against the primary course.
        $this->assertFalse(sfwd_lms_has_access(self::SHARED_QUIZ_ID, $userId));
        $this->assertTrue(sfwd_lms_has_access(self::SHARED_SECONDARY_COURSE_ID, $userId));

        [$questionId, $exercise] = $this->questionFixture(self::SHARED_QUIZ_ID);
        $submissionId = 'integration_shared_sec_001';
        $this->preparePost(
            json_encode([$questionId => $this->answerFor($exercise)], JSON_THROW_ON_ERROR),
            $submissionId,
            self::SHARED_QUIZ_ID
        );
        $before = $this->resultCountFor($userId);
        $this->submissionLocks[] = 'astcc_submission_' . hash(
            'sha256',
            $userId . '|' . self::SHARED_QUIZ_ID . '|' . $submissionId
        );

        $response = $this->callSave();

        $this->assertTrue($response['success']);
        $this->assertFalse($response['data']['duplicate']);
        $this->assertSame($before + 1, $this->resultCountFor($userId));

        global $wpdb;
        $this->createdResultIds[] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(result_id) FROM {$wpdb->prefix}results WHERE user_id = %d AND exercise_id = %d",
            $userId,
            $exercise['exercise_id']
        ));
    }

    public function test_free_form_secondary_course_enrollment_persists_results(): void
    {
        $userId = $this->student();
        wp_set_current_user($userId);
        $this->assertFalse(
            learndash_lesson_progression_enabled(self::FREE_FORM_SECONDARY_COURSE_ID),
            'Fixture secondary course should use free-form progression'
        );

        ld_update_course_access($userId, self::FREE_FORM_SECONDARY_COURSE_ID);
        $this->grantedCourseAccess[] = [
            'user_id' => $userId,
            'course_id' => self::FREE_FORM_SECONDARY_COURSE_ID,
        ];

        [$questionId, $exercise] = $this->questionFixture(self::FREE_FORM_QUIZ_ID);
        $submissionId = 'integration_freeform_0001';
        $this->preparePost(
            json_encode([$questionId => $this->answerFor($exercise)], JSON_THROW_ON_ERROR),
            $submissionId,
            self::FREE_FORM_QUIZ_ID
        );
        $before = $this->resultCountFor($userId);
        $this->submissionLocks[] = 'astcc_submission_' . hash(
            'sha256',
            $userId . '|' . self::FREE_FORM_QUIZ_ID . '|' . $submissionId
        );

        $response = $this->callSave();

        $this->assertTrue($response['success']);
        $this->assertSame($before + 1, $this->resultCountFor($userId));

        global $wpdb;
        $this->createdResultIds[] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(result_id) FROM {$wpdb->prefix}results WHERE user_id = %d AND exercise_id = %d",
            $userId,
            $exercise['exercise_id']
        ));
    }
}
