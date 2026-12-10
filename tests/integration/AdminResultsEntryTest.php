<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Admin;
use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-BUG-008: the admin add-result form must validate through the shared
 * exercise validator, convert datetime-local values, and show the outcome.
 */
final class AdminResultsEntryTest extends IntegrationTestCase
{
    private ASTCC_Database_Manager $manager;
    private ASTCC_Admin $admin;
    private int $adminId;
    private int $studentId;
    /** @var array<string, int> */
    private array $exercises = [];

    protected function setUp(): void
    {
        parent::setUp();

        $admin = get_user_by('login', 'e2e_admin');
        $student = get_user_by('login', 'e2e_student');
        if (!$admin || !$student) {
            $this->markTestSkipped('e2e_admin and e2e_student fixture users are required');
        }

        $this->adminId = (int) $admin->ID;
        $this->studentId = (int) $student->ID;
        wp_set_current_user($this->adminId);

        if (!function_exists('settings_errors')) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }

        // Settings notices persist per request. Each test starts clean.
        unset($GLOBALS['wp_settings_errors']);

        $this->manager = new ASTCC_Database_Manager();
        $this->admin = new ASTCC_Admin($this->manager);

        $suffix = wp_generate_password(6, false);
        $this->exercises = [
            'COUNT' => $this->createFixtureExercise('fixture_admin_count_' . $suffix, 'COUNT', 1, 10),
            'TIME' => $this->createFixtureExercise('fixture_admin_time_' . $suffix, 'TIME', 0, 7200),
            'TEXT' => $this->createFixtureExercise('fixture_admin_text_' . $suffix, 'TEXT', 1, 20),
        ];
    }

    protected function tearDown(): void
    {
        global $wpdb;

        try {
            foreach ($this->exercises as $exerciseId) {
                $wpdb->delete(
                    $wpdb->prefix . 'results',
                    ['exercise_id' => $exerciseId],
                    ['%d']
                );
                $this->deleteFixtureExercise($exerciseId);
            }
        } finally {
            unset($GLOBALS['wp_settings_errors']);
            wp_set_current_user(0);
            parent::tearDown();
        }
    }

    /**
     * Submit the real admin form handler and capture the rendered page.
     *
     * @param array<string, mixed> $overrides
     */
    private function submitResult(array $overrides = []): string
    {
        $_POST = array_merge(
            [
                'add_result' => 'Add Result',
                'astcc_results_nonce' => wp_create_nonce('nonce'),
                'user_id' => (string) $this->studentId,
                'exercise_id' => (string) $this->exercises['COUNT'],
                'result' => '5',
                'result_date' => '2026-12-10T12:34',
                'is_metric' => '1',
            ],
            $overrides
        );
        $_REQUEST = $_POST;

        ob_start();
        try {
            $this->admin->display_results_page();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function resultRows(int $exerciseId, int $userId = 0): array
    {
        global $wpdb;

        if ($userId > 0) {
            return $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}results
                     WHERE exercise_id = %d AND user_id = %d
                     ORDER BY result_id DESC",
                    $exerciseId,
                    $userId
                ),
                ARRAY_A
            );
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}results WHERE exercise_id = %d ORDER BY result_id DESC",
                $exerciseId
            ),
            ARRAY_A
        );
    }

    private function expectedMysqlDate(string $localDate): string
    {
        $date = \DateTime::createFromFormat('Y-m-d\TH:i', $localDate, wp_timezone());
        $this->assertNotFalse($date);

        return $date->format('Y-m-d H:i:s');
    }

    public function test_count_result_is_accepted_and_persisted(): void
    {
        try {
            $output = $this->submitResult(['result' => '7']);

            $this->assertStringContainsString('notice-success', $output);
            $this->assertStringContainsString('Result added.', $output);
            $rows = $this->resultRows($this->exercises['COUNT'], $this->studentId);
            $this->assertCount(1, $rows);
            $this->assertSame('7', $rows[0]['result']);
            $this->assertSame($this->expectedMysqlDate('2026-12-10T12:34'), $rows[0]['result_date']);
            $this->assertSame(1, (int) $rows[0]['is_metric']);
        } finally {
            $this->deleteResultsFor('COUNT');
        }
    }

    public function test_time_result_is_converted_to_seconds(): void
    {
        try {
            $output = $this->submitResult([
                'exercise_id' => (string) $this->exercises['TIME'],
                'result' => '01:02:03',
            ]);

            $this->assertStringContainsString('Result added.', $output);
            $rows = $this->resultRows($this->exercises['TIME'], $this->studentId);
            $this->assertCount(1, $rows);
            $this->assertSame('3723', $rows[0]['result']);
        } finally {
            $this->deleteResultsFor('TIME');
        }
    }

    public function test_text_result_is_sanitized(): void
    {
        try {
            $output = $this->submitResult([
                'exercise_id' => (string) $this->exercises['TEXT'],
                'result' => '<b>hello</b>',
            ]);

            $this->assertStringContainsString('Result added.', $output);
            $rows = $this->resultRows($this->exercises['TEXT'], $this->studentId);
            $this->assertCount(1, $rows);
            $this->assertSame('hello', $rows[0]['result']);
        } finally {
            $this->deleteResultsFor('TEXT');
        }
    }

    public function test_out_of_range_result_is_rejected_without_insert(): void
    {
        try {
            $output = $this->submitResult(['result' => '11']);

            $this->assertStringContainsString('notice-error', $output);
            $this->assertStringContainsString('Result not added:', $output);
            $this->assertSame([], $this->resultRows($this->exercises['COUNT'], $this->studentId));
        } finally {
            $this->deleteResultsFor('COUNT');
        }
    }

    public function test_invalid_calendar_date_is_rejected_without_insert(): void
    {
        try {
            $output = $this->submitResult([
                'result' => '5',
                'result_date' => '2026-02-30T10:00',
            ]);

            $this->assertStringContainsString('valid date and time', $output);
            $this->assertSame([], $this->resultRows($this->exercises['COUNT'], $this->studentId));
        } finally {
            $this->deleteResultsFor('COUNT');
        }
    }

    public function test_unknown_user_is_rejected_without_insert(): void
    {
        try {
            $output = $this->submitResult(['user_id' => '999999999']);

            $this->assertStringContainsString('selected user does not exist', $output);
            $this->assertSame([], $this->resultRows($this->exercises['COUNT']));
        } finally {
            $this->deleteResultsFor('COUNT');
        }
    }

    public function test_unknown_exercise_is_rejected_without_insert(): void
    {
        $unknownExerciseId = 999999991;
        try {
            $output = $this->submitResult([
                'exercise_id' => (string) $unknownExerciseId,
            ]);

            $this->assertStringContainsString('selected exercise does not exist', $output);
            $this->assertSame([], $this->resultRows($unknownExerciseId));
        } finally {
            global $wpdb;
            $wpdb->delete(
                $wpdb->prefix . 'results',
                ['exercise_id' => $unknownExerciseId],
                ['%d']
            );
        }
    }

    private function deleteResultsFor(string $type): void
    {
        global $wpdb;

        $wpdb->delete(
            $wpdb->prefix . 'results',
            ['exercise_id' => $this->exercises[$type]],
            ['%d']
        );
    }
}
