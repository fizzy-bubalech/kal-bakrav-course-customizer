<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-PERF-001: result and exercise indexes belong to the versioned upgrade.
 */
final class IndexMigrationTest extends IntegrationTestCase
{
    private mixed $previousDbVersion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousDbVersion = get_option(ASTCC_Database_Manager::DB_VERSION_OPTION, false);
    }

    protected function tearDown(): void
    {
        $this->restoreIndexes();

        if ($this->previousDbVersion === false) {
            delete_option(ASTCC_Database_Manager::DB_VERSION_OPTION);
        } else {
            update_option(ASTCC_Database_Manager::DB_VERSION_OPTION, $this->previousDbVersion, false);
        }

        parent::tearDown();
    }

    /**
     * @return list<array<string, string>>
     */
    private function indexRows(string $table, string $indexName): array
    {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                'SHOW INDEX FROM `' . $wpdb->prefix . $table . '` WHERE Key_name = %s',
                $indexName
            ),
            ARRAY_A
        );
    }

    private function dropIndex(string $table, string $indexName): void
    {
        global $wpdb;

        $wpdb->query('ALTER TABLE `' . $wpdb->prefix . $table . '` DROP INDEX `' . $indexName . '`');
    }

    private function restoreIndexes(): void
    {
        $manager = new ASTCC_Database_Manager();
        $manager->ensure_required_indexes();
    }

    public function test_current_schema_has_the_expected_index_definitions(): void
    {
        $results = $this->indexRows('results', ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX);
        $exercises = $this->indexRows('exercises', ASTCC_Database_Manager::EXERCISES_NAME_INDEX);

        $this->assertNotSame([], $results, 'Results lookup index is missing from the current schema.');
        $this->assertNotSame([], $exercises, 'Exercise name index is missing from the current schema.');

        $resultColumns = array_map(
            static fn (array $row): string => (string) $row['Column_name'],
            $results
        );
        $exerciseColumns = array_map(
            static fn (array $row): string => (string) $row['Column_name'],
            $exercises
        );

        $this->assertSame(
            ['user_id', 'exercise_id', 'result_date', 'result_id'],
            $resultColumns,
            'Results index must keep the required lookup columns first and result_id as the ordering suffix.'
        );
        $this->assertSame(['exercise_name'], $exerciseColumns);
        $this->assertSame('1', (string) $results[0]['Non_unique'], 'Results lookup index must be nonunique.');
        $this->assertSame(
            '1',
            (string) $exercises[0]['Non_unique'],
            'Exercise name index must be nonunique so duplicate exercise names stay legal.'
        );
    }

    public function test_missing_index_upgrade_adds_it_once_and_stores_version(): void
    {
        global $wpdb;

        try {
            $this->dropIndex('results', ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX);
            $this->assertSame([], $this->indexRows('results', ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX));

            update_option(ASTCC_Database_Manager::DB_VERSION_OPTION, ASTCC_Database_Manager::DB_VERSION - 1, false);

            $manager = new ASTCC_Database_Manager();
            $this->assertTrue($manager->maybe_upgrade_schema());
            $this->assertSame(
                ASTCC_Database_Manager::DB_VERSION,
                (int) get_option(ASTCC_Database_Manager::DB_VERSION_OPTION, 0)
            );

            $rows = $this->indexRows('results', ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX);
            $this->assertSame(
                ['user_id', 'exercise_id', 'result_date', 'result_id'],
                array_map(static fn (array $row): string => (string) $row['Column_name'], $rows),
                'Upgrade must recreate the index exactly once.'
            );
            $this->assertSame(
                [1, 2, 3, 4],
                array_map(static fn (array $row): int => (int) $row['Seq_in_index'], $rows)
            );

            $wpdb->queries = [];
            $this->assertTrue($manager->maybe_upgrade_schema());
            $this->assertSame([], array_values(array_filter(
                $wpdb->queries,
                static fn (array $query): bool => (bool) preg_match('/ALTER\s+TABLE|SHOW\s+INDEX/i', (string) $query[0])
            )), 'A current version must not run index DDL or index metadata checks.');
        } finally {
            $this->restoreIndexes();
        }
    }

    public function test_ensure_required_indexes_is_idempotent(): void
    {
        global $wpdb;

        try {
            $this->dropIndex('exercises', ASTCC_Database_Manager::EXERCISES_NAME_INDEX);

            $manager = new ASTCC_Database_Manager();
            $this->assertTrue($manager->ensure_required_indexes());

            $wpdb->queries = [];
            $this->assertTrue($manager->ensure_required_indexes());
            $this->assertSame([], array_values(array_filter(
                $wpdb->queries,
                static fn (array $query): bool => (bool) preg_match('/ALTER\s+TABLE/i', (string) $query[0])
            )), 'An existing index must not be added again.');
        } finally {
            $this->restoreIndexes();
        }
    }

    public function test_result_lookup_query_plan_uses_the_lookup_index(): void
    {
        global $wpdb;

        $explain = $wpdb->get_row(
            $wpdb->prepare(
                "EXPLAIN SELECT result FROM {$wpdb->prefix}results
                 WHERE user_id = %d AND exercise_id = %d
                 ORDER BY result_date DESC",
                1,
                1
            ),
            ARRAY_A
        );

        $this->assertIsArray($explain);
        $this->assertSame(ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX, $explain['key']);
        $this->assertSame('ref', $explain['type']);
    }

    public function test_exercise_name_query_plan_uses_the_name_index(): void
    {
        global $wpdb;

        $explain = $wpdb->get_row(
            $wpdb->prepare(
                "EXPLAIN SELECT * FROM {$wpdb->prefix}exercises WHERE exercise_name = %s",
                'fixture-nonexistent'
            ),
            ARRAY_A
        );

        $this->assertIsArray($explain);
        $this->assertSame(ASTCC_Database_Manager::EXERCISES_NAME_INDEX, $explain['key']);
        $this->assertSame('ref', $explain['type']);
    }
}
