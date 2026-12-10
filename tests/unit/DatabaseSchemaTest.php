<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ExerciseTypes;
use CourseCustomizer\SQLtypes;

/**
 * ASTCC-BUG-004: version gating and schema query construction without WordPress.
 */
final class DatabaseSchemaTest extends TestCase
{
    /**
     * @param array<string, mixed> $options
     */
    private function manager(array &$options, bool $upgradeSucceeds = true): ASTCC_Database_Manager
    {
        Functions\when('get_option')->alias(
            static function (string $name, mixed $default = false) use (&$options): mixed {
                return $options[$name] ?? $default;
            }
        );
        Functions\when('update_option')->alias(
            static function (string $name, mixed $value) use (&$options): bool {
                $options[$name] = $value;

                return true;
            }
        );

        return new class ($upgradeSucceeds) extends ASTCC_Database_Manager {
            public int $upgradeRuns = 0;

            public function __construct(private bool $upgradeSucceeds)
            {
                parent::__construct();
            }

            public function custom_create_db_tables(): bool
            {
                $this->upgradeRuns++;

                return $this->upgradeSucceeds;
            }

            public function add_min_max_columns(): bool
            {
                return $this->upgradeSucceeds;
            }

            public function add_exercise_type_column(): bool
            {
                return $this->upgradeSucceeds;
            }

            public function add_exercise_description_column(): bool
            {
                return $this->upgradeSucceeds;
            }

            public function change_result_datatype_in_result_table(): bool
            {
                return $this->upgradeSucceeds;
            }

            public function ensure_required_indexes(): bool
            {
                return $this->upgradeSucceeds;
            }
        };
    }

    private function managerWithWpdb(object $wpdb): ASTCC_Database_Manager
    {
        $manager = new ASTCC_Database_Manager();
        $property = new \ReflectionProperty(ASTCC_Database_Manager::class, 'wpdb');
        $property->setValue($manager, $wpdb);

        return $manager;
    }

    private function fakeWpdb(bool $columnExists = false, ?string $resultType = null, bool $querySucceeds = true): object
    {        return new class ($columnExists, $resultType, $querySucceeds) {
            public string $prefix = 'ini_';
            public string $dbname = 'ini_db';
            public string $last_error = '';
            /** @var list<string> */
            public array $queries = [];

            public function __construct(
                private bool $columnExists,
                private ?string $resultType,
                private bool $querySucceeds
            ) {
            }

            public function get_charset_collate(): string
            {
                return '';
            }

            public function prepare(string $query, mixed ...$args): string
            {
                $index = 0;

                return (string) preg_replace_callback(
                    '/%[sdi]/',
                    static function (array $match) use (&$index, $args): string {
                        $value = $args[$index++] ?? '';

                        return match ($match[0]) {
                            '%s' => "'" . addslashes((string) $value) . "'",
                            '%i' => '`' . (string) $value . '`',
                            default => (string) $value,
                        };
                    },
                    $query
                );
            }

            public function get_results(string $query): array
            {
                return $this->columnExists ? [['COLUMN_NAME' => 'existing']] : [];
            }

            public function get_var(string $query): ?string
            {
                return $this->resultType;
            }

            public function query(string $query): int|bool
            {
                if (!$this->querySucceeds) {
                    return false;
                }

                $this->queries[] = $query;

                return 0;
            }
        };
    }

    public function test_current_version_does_not_run_upgrade(): void
    {
        $options = [ASTCC_Database_Manager::DB_VERSION_OPTION => ASTCC_Database_Manager::DB_VERSION];
        $manager = $this->manager($options);

        $this->assertTrue($manager->maybe_upgrade_schema());
        $this->assertSame(0, $manager->upgradeRuns);
    }

    public function test_older_version_runs_upgrade_once_and_stores_version(): void
    {
        $options = [ASTCC_Database_Manager::DB_VERSION_OPTION => 0];
        $manager = $this->manager($options);

        $this->assertTrue($manager->maybe_upgrade_schema());
        $this->assertSame(1, $manager->upgradeRuns);
        $this->assertSame(ASTCC_Database_Manager::DB_VERSION, $options[ASTCC_Database_Manager::DB_VERSION_OPTION]);
        $this->assertTrue($manager->maybe_upgrade_schema());
        $this->assertSame(1, $manager->upgradeRuns);
    }

    public function test_failed_upgrade_does_not_store_version(): void
    {
        $options = [ASTCC_Database_Manager::DB_VERSION_OPTION => 0];
        $manager = $this->manager($options, false);

        $this->assertFalse($manager->maybe_upgrade_schema());
        $this->assertSame(0, $options[ASTCC_Database_Manager::DB_VERSION_OPTION]);
    }

    public function test_add_column_rejects_unknown_table_and_unsafe_identifier(): void
    {
        $wpdb = $this->fakeWpdb();
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertFalse($manager->add_column('users', 'min', SQLtypes::INT));
        $this->assertFalse($manager->add_column('exercises', 'min; DROP TABLE results', SQLtypes::INT));
        $this->assertSame([], $wpdb->queries);
    }

    public function test_add_column_omits_size_for_text_and_preserves_enum_default(): void
    {
        $wpdb = $this->fakeWpdb();
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->add_column('exercises', 'note', SQLtypes::TEXT, 255, ExerciseTypes::COUNT));

        $this->assertCount(1, $wpdb->queries);
        $this->assertStringContainsString('`note` TEXT NULL DEFAULT \'COUNT\'', $wpdb->queries[0]);
        $this->assertStringNotContainsString('TEXT(255)', $wpdb->queries[0]);
    }

    public function test_add_column_returns_true_when_column_already_exists(): void
    {
        $wpdb = $this->fakeWpdb(true);
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->add_column('exercises', 'exercise_description', SQLtypes::VARCHAR, 300, ''));
        $this->assertSame([], $wpdb->queries);
    }

    public function test_add_column_reports_query_failure(): void
    {
        $wpdb = $this->fakeWpdb(false, null, false);
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertFalse($manager->add_column('results', 'note', SQLtypes::BLOB));
    }

    public function test_change_result_datatype_skips_alter_for_text(): void
    {
        $wpdb = $this->fakeWpdb(false, 'text');
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->change_result_datatype_in_result_table());
        $this->assertSame([], $wpdb->queries);
    }

    public function test_change_result_datatype_alters_non_text_and_reports_failure(): void
    {
        $wpdb = $this->fakeWpdb(false, 'varchar');
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->change_result_datatype_in_result_table());
        $this->assertCount(1, $wpdb->queries);
        $this->assertStringContainsString('MODIFY COLUMN `result` TEXT', $wpdb->queries[0]);

        $failing = $this->managerWithWpdb($this->fakeWpdb(false, 'varchar', false));
        $this->assertFalse($failing->change_result_datatype_in_result_table());
    }

    /** @param list<string> $existingIndexes */
    private function indexWpdb(array $existingIndexes, bool $querySucceeds = true): object
    {
        return new class ($existingIndexes, $querySucceeds) {
            public string $prefix = 'ini_';
            public string $last_error = '';
            /** @var list<string> */
            public array $queries = [];

            /** @param list<string> $existingIndexes */
            public function __construct(
                private array $existingIndexes,
                private bool $querySucceeds
            ) {
            }

            public function prepare(string $query, mixed ...$args): string
            {
                $index = 0;

                return (string) preg_replace_callback(
                    '/%[sdi]/',
                    static function (array $match) use (&$index, $args): string {
                        $value = $args[$index++] ?? '';

                        return match ($match[0]) {
                            '%s' => "'" . addslashes((string) $value) . "'",
                            '%i' => '`' . (string) $value . '`',
                            default => (string) $value,
                        };
                    },
                    $query
                );
            }

            public function get_results(string $query): array
            {
                foreach ($this->existingIndexes as $indexName) {
                    if (str_contains($query, "'" . $indexName . "'")) {
                        return [['Key_name' => $indexName]];
                    }
                }

                return [];
            }

            public function query(string $query): int|bool
            {
                if (!$this->querySucceeds) {
                    return false;
                }

                $this->queries[] = $query;

                return 0;
            }
        };
    }

    public function test_required_indexes_adds_each_missing_index_once(): void
    {
        $wpdb = $this->indexWpdb([]);
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->ensure_required_indexes());

        $this->assertCount(2, $wpdb->queries);
        $this->assertStringContainsString(
            'ADD INDEX `astcc_results_user_exercise_date` (`user_id`, `exercise_id`, `result_date`, `result_id`)',
            $wpdb->queries[0]
        );
        $this->assertStringContainsString(
            'ADD INDEX `astcc_exercises_name` (`exercise_name`)',
            $wpdb->queries[1]
        );
    }

    public function test_required_indexes_skips_indexes_that_already_exist(): void
    {
        $wpdb = $this->indexWpdb([
            ASTCC_Database_Manager::RESULTS_LOOKUP_INDEX,
            ASTCC_Database_Manager::EXERCISES_NAME_INDEX,
        ]);
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertTrue($manager->ensure_required_indexes());
        $this->assertSame([], $wpdb->queries);
    }

    public function test_required_indexes_reports_add_failure(): void
    {
        $wpdb = $this->indexWpdb([], false);
        $manager = $this->managerWithWpdb($wpdb);

        $this->assertFalse($manager->ensure_required_indexes());
    }

    public function test_index_upgrade_failure_does_not_store_version(): void
    {
        $options = [ASTCC_Database_Manager::DB_VERSION_OPTION => ASTCC_Database_Manager::DB_VERSION - 1];
        $manager = new class ($options) extends ASTCC_Database_Manager {
            /** @var array<string, mixed> */
            public array $options;

            /** @param array<string, mixed> $options */
            public function __construct(array $options)
            {
                $this->options = $options;
                parent::__construct();
            }

            public function custom_create_db_tables(): bool
            {
                return true;
            }

            public function add_min_max_columns(): bool
            {
                return true;
            }

            public function add_exercise_type_column(): bool
            {
                return true;
            }

            public function add_exercise_description_column(): bool
            {
                return true;
            }

            public function change_result_datatype_in_result_table(): bool
            {
                return true;
            }

            public function ensure_required_indexes(): bool
            {
                return false;
            }
        };

        Functions\when('get_option')->alias(
            static function (string $name, mixed $default = false) use ($manager): mixed {
                return $manager->options[$name] ?? $default;
            }
        );
        Functions\when('update_option')->alias(
            static function (string $name, mixed $value) use ($manager): bool {
                $manager->options[$name] = $value;

                return true;
            }
        );

        $this->assertFalse($manager->maybe_upgrade_schema());
        $this->assertSame(
            ASTCC_Database_Manager::DB_VERSION - 1,
            $manager->options[ASTCC_Database_Manager::DB_VERSION_OPTION]
        );
    }
}
