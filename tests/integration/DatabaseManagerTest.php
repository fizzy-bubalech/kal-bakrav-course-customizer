<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use PHPUnit\Framework\Attributes\Group;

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
        $this->assertSame('COUNT', $row['exercise_type']);
        $this->assertSame('42', (string) $row['max']);
        $this->assertSame('3', (string) $row['min']);
        $this->assertSame('fixture description', $row['exercise_description']);

        $this->deleteFixtureExercise((int) $row['exercise_id']);
    }

    public function test_update_exercise_min_persists_value(): void
    {
        $id = $this->createFixtureExercise('fixture_min_' . wp_generate_password(6, false), 'COUNT', 1, 90);

        $this->manager->update_exercise_min($id, 7);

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

    /**
     * ASTCC-BUG-003: the method must report success or failure to its caller.
     */
    #[Group('known-bug')]
    public function test_update_exercise_min_returns_a_result(): void
    {
        $id = $this->createFixtureExercise('fixture_ret_' . wp_generate_password(6, false));

        $result = $this->manager->update_exercise_min($id, 5);

        $this->assertTrue($result === true || is_wp_error($result), 'Expected true or WP_Error, got ' . gettype($result));

        $this->deleteFixtureExercise($id);
    }
}
