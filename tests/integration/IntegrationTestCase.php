<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use PHPUnit\Framework\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('wp_die_ajax_handler');
        remove_all_filters('wp_die_handler');
        parent::tearDown();
    }

    /** Creates a throwaway exercise so tests never touch real rows. */
    protected function createFixtureExercise(string $name, string $type = 'COUNT', int $min = 1, int $max = 90): int
    {
        global $wpdb;
        $wpdb->insert(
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

        return (int) $wpdb->insert_id;
    }

    protected function deleteFixtureExercise(int $id): void
    {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'exercises', ['exercise_id' => $id], ['%d']);
    }

    /** Converts wp_send_json's wp_die() exit into a catchable exception. */
    protected function interceptWpDie(): void
    {
        if (!defined('DOING_AJAX')) {
            define('DOING_AJAX', true);
        }

        $handler = static fn () => static function (): void {
            throw new \RuntimeException('wp_die');
        };

        add_filter('wp_die_ajax_handler', $handler);
        add_filter('wp_die_handler', $handler);
    }
}
