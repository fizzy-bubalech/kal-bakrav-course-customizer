<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;

final class DatabaseManagerTest extends IntegrationTestCase
{
    private ASTCC_Database_Manager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = new ASTCC_Database_Manager();
    }

    public function test_add_exercise_persists_every_column(): void
    {
        $name = 'fixture_add_' . wp_generate_password(6, false);
        $this->manager->add_exercise($name, false, 3, 42, 'COUNT', 'fixture description');

        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}exercises WHERE exercise_name = %s", $name),
            ARRAY_A
        );

        $this->assertIsArray($row);
        $this->assertSame($name, $row['exercise_name']);
        $this->assertSame('0', (string) $row['is_time']);
        $this->assertSame('COUNT', $row['exercise_type']);
        $this->assertSame('42', (string) $row['max']);
        $this->assertSame('3', (string) $row['min']);
        $this->assertSame('fixture description', $row['exercise_description']);

        $this->deleteFixtureExercise((int) $row['exercise_id']);
    }

    public function test_update_exercise_min_persists_value(): void
    {
        $id = $this->createFixtureExercise('fixture_min_' . wp_generate_password(6, false), 'COUNT', 1, 90);

        $result = $this->manager->update_exercise_min($id, 7);

        $this->assertSame(1, $result);
        $row = $this->manager->get_exercise_by_id($id);
        $this->assertSame('7', (string) $row['min']);

        $this->deleteFixtureExercise($id);
    }

    public function test_add_column_is_idempotent(): void
    {
        $id = $this->createFixtureExercise('fixture_col_' . wp_generate_password(6, false));

        // The column exists already; a second call must be a no-op, not an error.
        $this->manager->add_column('exercises', 'exercise_description', \CourseCustomizer\SQLtypes::VARCHAR, 300, '');

        global $wpdb;
        $count = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s AND column_name = %s',
                $wpdb->prefix . 'exercises',
                'exercise_description'
            )
        );

        $this->assertSame(1, (int) $count);
        $this->deleteFixtureExercise($id);
    }

    /** @see ASTCC-BUG-001 */
    public function test_update_custom_table_entry_rejects_unknown_table(): void
    {
        $result = $this->manager->update_custom_table_entry(
            'fixture_missing_' . wp_generate_password(6, false),
            ['min' => 1],
            ['exercise_id' => 1]
        );

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('invalid_table', $result->get_error_code());
    }

    /** @see ASTCC-BUG-001 */
    public function test_update_custom_table_entry_rejects_empty_data(): void
    {
        $result = $this->manager->update_custom_table_entry('exercises', [], ['exercise_id' => 1]);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('invalid_data', $result->get_error_code());
    }

    /** @see ASTCC-BUG-001 */
    public function test_update_custom_table_entry_rejects_empty_where(): void
    {
        $result = $this->manager->update_custom_table_entry('exercises', ['min' => 1], []);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('invalid_where', $result->get_error_code());
    }

    /** @see ASTCC-BUG-001 */
    public function test_update_custom_table_entry_reports_database_error(): void
    {
        $id = $this->createFixtureExercise('fixture_bad_update_' . wp_generate_password(6, false));

        try {
            $result = $this->manager->update_custom_table_entry(
                'exercises',
                ['fixture_missing_column' => 'x'],
                ['exercise_id' => $id]
            );

            $this->assertInstanceOf(\WP_Error::class, $result);
            $this->assertSame('update_failed', $result->get_error_code());

            global $wpdb;
            $this->assertNotSame('', $wpdb->last_error);

            $message = $result->get_error_message();
            $this->assertStringContainsString('Database update failed', $message);
            $this->assertStringContainsString($wpdb->last_error, $message);
        } finally {
            $this->deleteFixtureExercise($id);
        }
    }

    /**
     * ASTCC-BUG-001: update_custom_table_entry must catch \Throwable, not a
     * namespaced Exception class that never matches.
     */
    public function test_update_custom_table_entry_converts_throwable_to_wp_error(): void
    {
        $wpdb = new class {
            public string $prefix = 'ini_';
            public string $last_error = '';

            public function prepare(string $query, ...$args): string
            {
                return $query;
            }

            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }

            public function get_var(string $query): string
            {
                return 'ini_exercises';
            }

            public function update(...$args): void
            {
                throw new \RuntimeException('injected database failure');
            }
        };

        $property = new \ReflectionProperty(ASTCC_Database_Manager::class, 'wpdb');
        $property->setValue($this->manager, $wpdb);

        try {
            $result = $this->manager->update_custom_table_entry(
                'exercises',
                ['min' => 1],
                ['exercise_id' => 1]
            );

            $this->assertInstanceOf(\WP_Error::class, $result);
            $this->assertSame('update_error', $result->get_error_code());
            $this->assertStringContainsString('injected database failure', $result->get_error_message());
        } finally {
            global $wpdb;
            $property->setValue($this->manager, $wpdb);
        }
    }

    /** @see ASTCC-SEC-002 */
    public function test_multi_result_insert_rolls_back_when_one_row_fails(): void
    {
        $user = get_user_by('login', 'e2e_student');
        $this->assertNotFalse($user);
        $id = $this->createFixtureExercise('fixture_tx_' . wp_generate_password(6, false));

        try {
            $base = [
                'user_id' => (int) $user->ID,
                'result' => '5',
                'result_date' => '2026-12-10 12:00:00',
                'is_metric' => 1,
            ];
            $results = [
                $base + ['exercise_id' => $id],
                $base + ['exercise_id' => 999999999],
            ];

            $this->assertFalse($this->manager->insert_results_into_wp_results_table($results));

            global $wpdb;
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}results WHERE user_id = %d AND exercise_id = %d",
                $user->ID,
                $id
            ));
            $this->assertSame(0, $count, 'First row must roll back when the second insert fails');
        } finally {
            $this->deleteFixtureExercise($id);
        }
    }

    /**
     * ASTCC-BUG-003: unchanged values are a successful no-op, not a failure.
     */
    public function test_update_exercise_min_reports_noop_as_zero(): void
    {
        $id = $this->createFixtureExercise('fixture_noop_' . wp_generate_password(6, false), 'COUNT', 4, 90);

        $result = $this->manager->update_exercise_min($id, 4);

        $this->assertSame(0, $result);
        $this->assertNotInstanceOf(\WP_Error::class, $result);

        $this->deleteFixtureExercise($id);
    }

    /**
     * ASTCC-BUG-003: the result must carry database failures back to the caller.
     */
    public function test_update_exercise_min_returns_wp_error_on_database_failure(): void
    {
        $wpdb = new class {
            public string $prefix = 'ini_';
            public string $last_error = '';

            public function prepare(string $query, ...$args): string
            {
                return $query;
            }

            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }

            public function get_var(string $query): string
            {
                return 'ini_exercises';
            }

            public function get_row(string $query, $output = null): array
            {
                return [
                    'exercise_id' => 1,
                    'exercise_name' => 'fixture',
                    'is_time' => 0,
                    'min' => 1,
                    'max' => 90,
                ];
            }

            public function update(...$args): bool
            {
                $this->last_error = 'injected update failure';

                return false;
            }
        };

        $property = new \ReflectionProperty(ASTCC_Database_Manager::class, 'wpdb');
        $property->setValue($this->manager, $wpdb);

        try {
            $result = $this->manager->update_exercise_min(1, 5);

            $this->assertInstanceOf(\WP_Error::class, $result);
            $this->assertSame('update_failed', $result->get_error_code());
            $this->assertStringContainsString('injected update failure', $result->get_error_message());
        } finally {
            global $wpdb;
            $property->setValue($this->manager, $wpdb);
        }
    }

    /**
     * ASTCC-BUG-003: update_exercise propagates the write result and uses the
     * explicit nullable signature.
     */
    public function test_update_exercise_propagates_result(): void
    {
        $id = $this->createFixtureExercise('fixture_update_' . wp_generate_password(6, false), 'COUNT', 1, 90);

        $result = $this->manager->update_exercise($id, 'fixture_renamed', null, 2, null);

        $this->assertSame(1, $result);
        $row = $this->manager->get_exercise_by_id($id);
        $this->assertSame('fixture_renamed', $row['exercise_name']);
        $this->assertSame('2', (string) $row['min']);
        $this->assertSame('90', (string) $row['max']);

        $this->deleteFixtureExercise($id);
    }
}
