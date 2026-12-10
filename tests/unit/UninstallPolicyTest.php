<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Uninstaller;

/**
 * ASTCC-SEC-008 uninstall policy tests.
 *
 * These tests never load WordPress and never open a database connection. The global
 * $wpdb is replaced with a query-log fake, and get_option/delete_option/delete_transient
 * are stubbed, so no SQL can reach the staging or production main tables.
 */
final class UninstallPolicyTest extends TestCase
{
    /** @var object */
    private $wpdb;

    /** @var list<string> */
    private array $deletedOptions = [];

    /** @var list<string> */
    private array $deletedTransients = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->wpdb = new class {
            public string $prefix = 'ini_';
            public string $options = 'ini_options';

            /** @var list<string> */
            public array $queries = [];

            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }

            public function prepare(string $query, ...$args): string
            {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }

                foreach ($args as $arg) {
                    $position = strpos($query, '%s');
                    if ($position === false) {
                        break;
                    }
                    $escaped = "'" . str_replace("'", "''", (string) $arg) . "'";
                    $query = substr_replace($query, $escaped, $position, 2);
                }

                return $query;
            }

            public function query(string $sql): int
            {
                $this->queries[] = $sql;
                return 1;
            }
        };

        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    private function stubUninstallerFunctions(bool|int|string|null $optIn): void
    {
        Functions\when('get_option')->alias(
            static function (string $name, $default = false) use ($optIn) {
                return $name === ASTCC_Uninstaller::OPT_IN_OPTION ? $optIn : $default;
            }
        );
        Functions\when('delete_option')->alias(function (string $name): bool {
            $this->deletedOptions[] = $name;
            return true;
        });
        Functions\when('delete_transient')->alias(function (string $name): bool {
            $this->deletedTransients[] = $name;
            return true;
        });
    }

    /** @return list<string> */
    private function queries(): array
    {
        return $this->wpdb->queries;
    }

    /** @see ASTCC-SEC-008 */
    public function test_absent_opt_in_preserves_student_tables(): void
    {
        $this->stubUninstallerFunctions(false);

        ASTCC_Uninstaller::uninstall();

        foreach ($this->queries() as $query) {
            $this->assertDoesNotMatchRegularExpression('/DROP\s+TABLE/i', $query);
            $this->assertStringNotContainsString('ini_results', $query);
            $this->assertStringNotContainsString('ini_exercises', $query);
        }

        $this->assertContains(ASTCC_Uninstaller::DB_VERSION_OPTION, $this->deletedOptions);
        $this->assertContains(ASTCC_Uninstaller::OPT_IN_OPTION, $this->deletedOptions);
        $this->assertContains(
            ASTCC_Uninstaller::ACTIVATION_NOTICE_TRANSIENT,
            $this->deletedTransients
        );
    }

    /** @see ASTCC-SEC-008 */
    public function test_explicit_opt_in_drops_only_plugin_tables_and_cleans_state(): void
    {
        $this->stubUninstallerFunctions('1');

        ASTCC_Uninstaller::uninstall();

        $queries = $this->queries();
        $this->assertCount(2, $queries);

        $optionCleanup = $queries[0];
        $this->assertStringStartsWith('DELETE FROM ini_options', $optionCleanup);
        $this->assertStringContainsString(
            "'quiz\\_completion\\_redirect\\_%'",
            $optionCleanup
        );
        $this->assertStringContainsString("'astcc\\_submission\\_%'", $optionCleanup);

        $this->assertSame(
            'DROP TABLE IF EXISTS ini_results, ini_exercises',
            $queries[1]
        );

        $this->assertContains(ASTCC_Uninstaller::DB_VERSION_OPTION, $this->deletedOptions);
        $this->assertContains(ASTCC_Uninstaller::OPT_IN_OPTION, $this->deletedOptions);
        $this->assertContains(
            ASTCC_Uninstaller::ACTIVATION_NOTICE_TRANSIENT,
            $this->deletedTransients
        );
    }

    /** @see ASTCC-SEC-008 */
    public function test_explicit_keep_value_preserves_student_tables(): void
    {
        $this->stubUninstallerFunctions('0');

        ASTCC_Uninstaller::uninstall();

        foreach ($this->queries() as $query) {
            $this->assertDoesNotMatchRegularExpression('/DROP\s+TABLE/i', $query);
            $this->assertStringNotContainsString('ini_results', $query);
            $this->assertStringNotContainsString('ini_exercises', $query);
        }
    }
}
