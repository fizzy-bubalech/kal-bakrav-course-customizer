<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\SQLtypes;

/**
 * ASTCC-BUG-004: schema work belongs to a versioned upgrade, not to every request.
 */
final class MigrationQueriesTest extends IntegrationTestCase
{
    private mixed $previousDbVersion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousDbVersion = get_option(ASTCC_Database_Manager::DB_VERSION_OPTION, false);
    }

    protected function tearDown(): void
    {
        if ($this->previousDbVersion === false) {
            delete_option(ASTCC_Database_Manager::DB_VERSION_OPTION);
        } else {
            update_option(ASTCC_Database_Manager::DB_VERSION_OPTION, $this->previousDbVersion, false);
        }

        parent::tearDown();
    }

    /** @param list<array{0: string}> $queries */
    private static function schemaQueries(array $queries): array
    {
        return array_values(array_filter(
            $queries,
            static fn (array $query): bool => (bool) preg_match('/information_schema|ALTER\s+TABLE|CREATE\s+TABLE|SHOW\s+INDEX/i', (string) $query[0])
        ));
    }

    public function test_current_version_does_not_inspect_schema_on_a_normal_request(): void
    {
        global $wpdb;

        update_option(ASTCC_Database_Manager::DB_VERSION_OPTION, ASTCC_Database_Manager::DB_VERSION, false);
        $manager = new class extends ASTCC_Database_Manager {
            public int $upgradeRuns = 0;

            public function custom_create_db_tables(): bool
            {
                $this->upgradeRuns++;

                return parent::custom_create_db_tables();
            }
        };

        $wpdb->queries = [];

        $this->assertTrue($manager->maybe_upgrade_schema());
        $this->assertSame(0, $manager->upgradeRuns);
        $this->assertSame([], self::schemaQueries($wpdb->queries));
    }

    public function test_missing_version_runs_exactly_one_successful_upgrade_and_stores_version(): void
    {
        global $wpdb;

        delete_option(ASTCC_Database_Manager::DB_VERSION_OPTION);
        $manager = new class extends ASTCC_Database_Manager {
            public int $upgradeRuns = 0;

            public function custom_create_db_tables(): bool
            {
                $this->upgradeRuns++;

                return parent::custom_create_db_tables();
            }
        };

        try {
            $this->assertTrue($manager->maybe_upgrade_schema());
            $this->assertSame(1, $manager->upgradeRuns);
            $this->assertSame(
                ASTCC_Database_Manager::DB_VERSION,
                (int) get_option(ASTCC_Database_Manager::DB_VERSION_OPTION, 0)
            );

            $wpdb->queries = [];
            $this->assertTrue($manager->maybe_upgrade_schema());
            $this->assertSame(1, $manager->upgradeRuns, 'A stored current version must not run the upgrade again.');
            $this->assertSame([], self::schemaQueries($wpdb->queries));
        } finally {
            delete_option(ASTCC_Database_Manager::DB_VERSION_OPTION);
        }
    }

    public function test_add_column_is_idempotent_for_an_existing_column(): void
    {
        $manager = new ASTCC_Database_Manager();

        $this->assertTrue($manager->add_column('exercises', 'exercise_description', SQLtypes::VARCHAR, 300, ''));
        $this->assertTrue($manager->add_column('exercises', 'exercise_description', SQLtypes::VARCHAR, 300, ''));

        global $wpdb;
        $count = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s AND column_name = %s',
                $wpdb->prefix . 'exercises',
                'exercise_description'
            )
        );

        $this->assertSame(1, (int) $count);
    }

    public function test_change_result_datatype_skips_alter_when_already_text(): void
    {
        global $wpdb;

        $manager = new ASTCC_Database_Manager();
        $wpdb->queries = [];

        $this->assertTrue($manager->change_result_datatype_in_result_table());

        $alters = array_values(array_filter(
            $wpdb->queries,
            static fn (array $query): bool => (bool) preg_match('/ALTER\s+TABLE/i', (string) $query[0])
        ));
        $this->assertSame([], $alters, 'TEXT result column must not be altered again.');
    }

    public function test_current_tables_contain_every_schema_column(): void
    {
        global $wpdb;

        $expected_exercises = [
            'exercise_id',
            'exercise_name',
            'is_time',
            'min',
            'max',
            'exercise_type',
            'exercise_description',
        ];
        $actual_exercises = array_map(
            'strval',
            $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s',
                    $wpdb->prefix . 'exercises'
                )
            )
        );

        $this->assertSame([], array_values(array_diff($expected_exercises, $actual_exercises)));
        $this->assertContains('result', array_map(
            'strval',
            $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s',
                    $wpdb->prefix . 'results'
                )
            )
        ));
    }
}
