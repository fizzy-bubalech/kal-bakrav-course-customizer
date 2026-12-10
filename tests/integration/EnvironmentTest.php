<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

/**
 * Sanity checks that the harness is loading the real site, not a mock.
 */
final class EnvironmentTest extends IntegrationTestCase
{
    public function test_wordpress_is_loaded(): void
    {
        $this->assertSame('7.2', get_bloginfo('version'));
        $this->assertTrue(function_exists('learndash_get_quiz_questions'), 'LearnDash must be active');
    }

    public function test_runtime_php_matches_production_minor(): void
    {
        $this->assertSame(
            '8.3',
            PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'The plugin targets PHP 8.3 and the staging site must match the production minor'
        );
    }

    public function test_plugin_tables_exist(): void
    {
        global $wpdb;

        $this->assertSame('ini_', $wpdb->prefix);

        foreach (['exercises', 'results'] as $table) {
            $name = $wpdb->prefix . $table;
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name)));
            $this->assertSame($name, $found, "Missing table {$name}");
        }
    }

    public function test_plugin_classes_are_loaded(): void
    {
        $this->assertTrue(class_exists(\CourseCustomizer\ASTCC_Database_Manager::class));
        $this->assertTrue(class_exists(\CourseCustomizer\ASTCC_Reports::class));
    }
}
