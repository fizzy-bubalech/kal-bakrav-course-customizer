<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Admin;
use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-SEC-005: admin AJAX endpoints require manage_options on every call.
 *
 * A valid nonce is not authorization. These tests use real fixture accounts and
 * capture the echoed JSON contract, matching the other endpoint integration tests.
 */
final class AdminAjaxAuthorizationTest extends IntegrationTestCase
{
    private ASTCC_Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new ASTCC_Admin(new ASTCC_Database_Manager());
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        $_GET = [];
        parent::tearDown();
    }

    private function fixtureUser(string $login): int
    {
        $user = get_user_by('login', $login);
        if (!$user) {
            $this->markTestSkipped("{$login} fixture user is missing");
        }

        return (int) $user->ID;
    }

    /** @return array<string, mixed> */
    private function callFilteredResults(): array
    {
        $_GET = [
            'nonce' => wp_create_nonce('course_customizer_results_nonce'),
        ];
        $_REQUEST = $_GET;

        $this->interceptWpDie();
        ob_start();
        try {
            $this->admin->handle_ajax_request();
            $this->fail('handle_ajax_request() returned instead of ending the request');
        } catch (\RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } catch (\TypeError | \ArgumentCountError $error) {
            $this->fail('Endpoint caused a PHP type error: ' . $error->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $response = json_decode((string) $output, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);

        return $response;
    }

    /** @return array<string, mixed> */
    private function callDeleteResult(): array
    {
        $_POST = [
            'nonce' => wp_create_nonce('course_customizer_results_nonce'),
            'result_id' => '1',
        ];
        $_REQUEST = $_POST;

        $this->interceptWpDie();
        ob_start();
        try {
            $this->admin->handle_delete_result();
            $this->fail('handle_delete_result() returned instead of ending the request');
        } catch (\RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } catch (\TypeError | \ArgumentCountError $error) {
            $this->fail('Endpoint caused a PHP type error: ' . $error->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $response = json_decode((string) $output, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);

        return $response;
    }

    public function test_admin_can_read_filtered_results(): void
    {
        wp_set_current_user($this->fixtureUser('e2e_admin'));

        $response = $this->callFilteredResults();

        // handle_ajax_request() passes the raw result-row list to wp_send_json().
        $this->assertIsArray($response);
        if ($response !== []) {
            $this->assertIsArray($response[0]);
            foreach (['result_id', 'user_name', 'exercise_name', 'result_date'] as $key) {
                $this->assertArrayHasKey($key, $response[0]);
            }
        }
    }

    public function test_student_is_rejected_without_results(): void
    {
        wp_set_current_user($this->fixtureUser('e2e_student'));

        $response = $this->callFilteredResults();

        $this->assertSame(
            ['success' => false, 'data' => ['message' => 'Unauthorized']],
            $response
        );
    }

    public function test_student_cannot_delete_results(): void
    {
        wp_set_current_user($this->fixtureUser('e2e_student'));

        $response = $this->callDeleteResult();

        $this->assertSame(
            ['success' => false, 'data' => ['message' => 'Unauthorized']],
            $response
        );
    }
}
