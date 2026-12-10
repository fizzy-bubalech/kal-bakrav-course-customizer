<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Admin;
use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-BUG-003: the inline min edit endpoint must translate the database result
 * into the WordPress AJAX contract without reporting false success or failure.
 */
final class AdminInlineEditTest extends IntegrationTestCase
{
    private ASTCC_Database_Manager $manager;
    private ASTCC_Admin $admin;
    private int $exerciseId;

    protected function setUp(): void
    {
        parent::setUp();

        $user = get_user_by('login', 'e2e_admin');
        if (!$user) {
            $this->markTestSkipped('e2e_admin fixture user is missing');
        }
        wp_set_current_user((int) $user->ID);

        $this->manager = new ASTCC_Database_Manager();
        $this->admin = new ASTCC_Admin($this->manager);
        $this->exerciseId = $this->createFixtureExercise(
            'fixture_inline_' . wp_generate_password(6, false),
            'COUNT',
            3,
            30
        );
    }

    protected function tearDown(): void
    {
        $this->deleteFixtureExercise($this->exerciseId);
        wp_set_current_user(0);

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function callInlineEdit(mixed $minValue, ?ASTCC_Admin $admin = null): array
    {
        $_POST = [
            'nonce' => wp_create_nonce('exercise_inline_edit_nonce'),
            'exercise_id' => $this->exerciseId,
            'min_value' => $minValue,
        ];
        $_REQUEST = $_POST;

        $this->interceptWpDie();
        ob_start();
        try {
            ($admin ?? $this->admin)->handle_inline_edit();
            $this->fail('handle_inline_edit() returned instead of ending the request');
        } catch (\RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $response = json_decode((string) $output, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);

        return $response;
    }

    private function storedMin(): int
    {
        $row = $this->manager->get_exercise_by_id($this->exerciseId);
        $this->assertIsArray($row);

        return (int) $row['min'];
    }

    public function test_changed_value_reports_success_and_persists(): void
    {
        $response = $this->callInlineEdit('5');

        $this->assertTrue($response['success']);
        $this->assertSame(5, $response['data']['new_value']);
        $this->assertSame('Successfully updated', $response['data']['message']);
        $this->assertSame(5, $this->storedMin());
    }

    public function test_unchanged_value_reports_success(): void
    {
        $response = $this->callInlineEdit('3');

        // update_exercise_min() returns integer 0 for a no-op. That is success.
        $this->assertTrue($response['success']);
        $this->assertSame(3, $response['data']['new_value']);
        $this->assertSame(3, $this->storedMin());
    }

    public function test_database_failure_reports_error(): void
    {
        $failing = new class extends ASTCC_Database_Manager {
            public function __construct()
            {
            }

            public function get_exercise_by_id(int $exercise_id): ?array
            {
                return [
                    'exercise_id' => $exercise_id,
                    'exercise_name' => 'fixture',
                    'is_time' => 0,
                    'min' => 3,
                    'max' => 30,
                ];
            }

            public function update_exercise_min(int $exercise_id, ?int $min): int|\WP_Error
            {
                return new \WP_Error('update_failed', 'Database update failed');
            }
        };

        $response = $this->callInlineEdit('5', new ASTCC_Admin($failing));

        $this->assertFalse($response['success']);
        $this->assertSame('Database update failed', $response['data']['message']);
        $this->assertSame(3, $this->storedMin());
    }

    public function test_value_above_existing_max_is_rejected(): void
    {
        $response = $this->callInlineEdit('31');

        $this->assertFalse($response['success']);
        $this->assertSame(
            'Minimum value cannot be greater than the maximum value',
            $response['data']['message']
        );
        $this->assertSame(30, $response['data']['max']);
        $this->assertSame(3, $this->storedMin());
    }

    public function test_fraction_is_rejected_without_truncation(): void
    {
        $response = $this->callInlineEdit('5.5');

        $this->assertFalse($response['success']);
        $this->assertSame('Minimum value must be an integer', $response['data']['message']);
        $this->assertSame(3, $this->storedMin());
    }

    public function test_negative_value_is_rejected(): void
    {
        $response = $this->callInlineEdit('-1');

        $this->assertFalse($response['success']);
        $this->assertSame('Minimum value must be a non-negative integer', $response['data']['message']);
        $this->assertSame(3, $this->storedMin());
    }

    public function test_non_scalar_value_is_rejected(): void
    {
        $response = $this->callInlineEdit(['5']);

        $this->assertFalse($response['success']);
        $this->assertSame('Minimum value must be an integer', $response['data']['message']);
        $this->assertSame(3, $this->storedMin());
    }
}
