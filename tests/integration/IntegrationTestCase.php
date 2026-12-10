<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use PHPUnit\Framework\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    private string $lastWpDieMessage = '';

    /** @var array<int, int> */
    private array $fixtureExerciseIds = [];

    protected function tearDown(): void
    {
        try {
            remove_all_filters('wp_die_ajax_handler');
            remove_all_filters('wp_die_handler');
            $_POST = [];
            $_REQUEST = [];
            $this->lastWpDieMessage = '';
        } finally {
            // Every fixture created through createFixtureExercise() is removed here,
            // including when the test failed before its own cleanup line.
            $this->cleanupFixtureExercises();
            $this->fixtureExerciseIds = [];
            parent::tearDown();
        }
    }

    /**
     * Resolve a fixture account or fail the test.
     *
     * The integration suite requires these accounts. A missing account is a broken
     * staging setup, not a reason to hide the test as skipped.
     */
    protected function requireFixtureUser(string $login): \WP_User
    {
        $user = get_user_by('login', $login);
        if (!$user instanceof \WP_User) {
            $this->fail("Required integration fixture user is missing: {$login}");
        }

        return $user;
    }

    /** Creates a throwaway exercise so tests never touch real rows. */
    protected function createFixtureExercise(string $name, string $type = 'COUNT', int $min = 1, int $max = 90): int
    {
        global $wpdb;
        $inserted = $wpdb->insert(
            $wpdb->prefix . 'exercises',
            [
                'exercise_name' => $name,
                'is_time' => $type === 'TIME' ? 1 : 0,
                'min' => $min,
                'max' => $max,
                'exercise_type' => $type,
                'exercise_description' => 'integration fixture',
            ],
            ['%s', '%d', '%d', '%d', '%s', '%s']
        );
        $this->assertNotFalse($inserted, 'Could not insert integration fixture exercise.');

        $id = (int) $wpdb->insert_id;
        $this->assertGreaterThan(0, $id, 'Integration fixture exercise has no insert id.');
        $this->fixtureExerciseIds[$id] = $id;

        return $id;
    }

    protected function deleteFixtureExercise(int $id): void
    {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'results', ['exercise_id' => $id], ['%d']);
        $wpdb->delete($wpdb->prefix . 'exercises', ['exercise_id' => $id], ['%d']);
        unset($this->fixtureExerciseIds[$id]);
    }

    private function cleanupFixtureExercises(): void
    {
        foreach (array_keys($this->fixtureExerciseIds) as $id) {
            $this->deleteFixtureExercise((int) $id);
        }
    }

    /** Converts wp_send_json's wp_die() exit into a catchable exception. */
    protected function interceptWpDie(): void
    {
        if (!defined('DOING_AJAX')) {
            define('DOING_AJAX', true);
        }

        $handler = function (): callable {
            return function ($message = ''): void {
                $this->lastWpDieMessage = is_string($message) ? $message : '';
                throw new \RuntimeException('wp_die');
            };
        };

        add_filter('wp_die_ajax_handler', $handler);
        add_filter('wp_die_handler', $handler);
    }

    protected function lastWpDieJson(): array
    {
        $decoded = json_decode($this->lastWpDieMessage, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
