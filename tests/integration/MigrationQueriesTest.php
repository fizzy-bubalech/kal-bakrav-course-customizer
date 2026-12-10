<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use PHPUnit\Framework\Attributes\Group;

/**
 * ASTCC-PERF-001 / ASTCC-BUG-004: schema work must be part of an upgrade routine,
 * not part of every request.
 */
final class MigrationQueriesTest extends IntegrationTestCase
{
    #[Group('known-bug')]
    public function test_migration_helpers_do_not_inspect_schema_on_a_normal_request(): void
    {
        global $wpdb;

        $wpdb->queries = [];

        $manager = new ASTCC_Database_Manager();
        $manager->add_min_max_columns();
        $manager->add_exercise_type_column();
        $manager->add_exercise_description_column();

        $schemaQueries = array_filter(
            $wpdb->queries,
            static fn (array $query): bool => (bool) preg_match('/information_schema|ALTER\s+TABLE|CREATE\s+TABLE/i', (string) $query[0])
        );

        $this->assertSame(
            [],
            array_values($schemaQueries),
            'Schema inspection ran on a normal request: ' . json_encode(array_map(static fn ($q) => $q[0], $schemaQueries), JSON_PRETTY_PRINT)
        );
    }
}
