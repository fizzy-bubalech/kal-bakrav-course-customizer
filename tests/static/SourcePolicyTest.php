<?php

declare(strict_types=1);

namespace ASTCC\Tests\StaticAnalysis;

use ASTCC\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Policy tests over the source tree.
 *
 * These encode the maintainer's intended rules, not today's code. They are in the
 * `known-bug` group so they run as expected failures until the owning ticket is
 * fixed, then they become the regression guard.
 */
final class SourcePolicyTest extends TestCase
{
    /** @return list<string> */
    private function phpFiles(string $directory = ''): array
    {
        $root = dirname(__DIR__, 2) . '/src/' . ltrim($directory, '/');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        $files = [];
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            if (str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }
            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }

    /** @return array<string, string> path => contents */
    private function sources(string $directory = ''): array
    {
        $sources = [];
        foreach ($this->phpFiles($directory) as $path) {
            $sources[str_replace(dirname(__DIR__, 2) . '/', '', $path)] = (string) file_get_contents($path);
        }

        return $sources;
    }

    /** @return array<string, list<string>> file => matching lines */
    private function findMatches(string $pattern): array
    {
        $hits = [];
        foreach ($this->sources() as $file => $contents) {
            if (preg_match_all($pattern, $contents, $found, PREG_OFFSET_CAPTURE)) {
                foreach ($found[0] as [$match, $offset]) {
                    $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
                    $hits[$file][] = "line {$line}: " . trim($match);
                }
            }
        }

        return $hits;
    }

    /**
     * Extract a method body with balanced braces.
     */
    private function methodBody(string $contents, string $method): string
    {
        $start = strpos($contents, 'function ' . $method . '(');
        if ($start === false) {
            return '';
        }

        $brace = strpos($contents, '{', $start);
        if ($brace === false) {
            return '';
        }

        $depth = 0;
        $length = strlen($contents);
        for ($index = $brace; $index < $length; $index++) {
            if ($contents[$index] === '{') {
                $depth++;
                continue;
            }
            if ($contents[$index] !== '}') {
                continue;
            }
            $depth--;
            if ($depth === 0) {
                return substr($contents, $brace, $index - $brace + 1);
            }
        }

        return substr($contents, $brace);
    }

    /**
     * ASTCC-SEC-001: no first-party PHP logging during request processing.
     */
    public function test_request_data_is_never_logged(): void
    {
        $hits = $this->findMatches('/\berror_log\s*\(/');

        $this->assertSame([], $hits, 'First-party PHP logging found: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-SEC-004: no debug HTML comments in rendered output.
     */
    public function test_no_debug_html_comments_are_emitted(): void
    {
        $hits = $this->findMatches('/[\'"](?:<!--\s*(?:Debug|Error)|<!--Error)/');

        $this->assertSame([], $hits, 'Debug HTML is emitted: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-SEC-005: no logged-out AJAX surface.
     */
    public function test_no_nopriv_ajax_handlers(): void
    {
        $hits = $this->findMatches('/wp_ajax_nopriv_/');

        $this->assertSame([], $hits, 'Logged-out AJAX registered: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-001: WP_Error must be fully qualified inside the namespace.
     */
    public function test_wp_error_is_fully_qualified(): void
    {
        $hits = $this->findMatches('/new\s+WP_Error\s*\(/');

        $this->assertSame([], $hits, 'Unqualified WP_Error instantiations: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-004: schema changes must not run during request initialization.
     * Declarations inside the versioned upgrade routine are allowed.
     */
    public function test_migrations_do_not_run_on_every_request(): void
    {
        $hits = [];
        foreach ($this->sources() as $file => $contents) {
            foreach (['__construct', 'init_hooks'] as $method) {
                $body = $this->methodBody($contents, $method);
                if (preg_match_all('/(?:->|::)\s*(add_min_max_columns|add_exercise_type_column|add_exercise_description_column|change_result_datatype_in_result_table|custom_create_db_tables|install_or_upgrade_schema)\s*\(/', $body)) {
                    $hits[$file][] = "in {$method}()";
                }
            }
        }

        $this->assertSame([], $hits, 'Migration calls ran during request initialization: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-004: activation schema must be the full current production schema.
     */
    public function test_activation_schema_defines_current_columns(): void
    {
        $path = dirname(__DIR__, 2) . '/src/includes/class-astcc-database-manager.php';
        $body = $this->methodBody((string) file_get_contents($path), 'custom_create_db_tables');

        $this->assertMatchesRegularExpression('/min\s+INT\(5\)\s+DEFAULT\s+1/i', $body);
        $this->assertMatchesRegularExpression('/max\s+INT\(5\)\s+DEFAULT\s+86400/i', $body);
        $this->assertMatchesRegularExpression("/exercise_type\\s+VARCHAR\\(10\\)\\s+DEFAULT\\s+'COUNT'/i", $body);
        $this->assertMatchesRegularExpression("/exercise_description\\s+VARCHAR\\(300\\)\\s+DEFAULT\\s+''/i", $body);
        $this->assertMatchesRegularExpression('/result\s+TEXT(?:\s+DEFAULT\s+NULL)?/i', $body);
    }

    /**
     * ASTCC-PERF-001: activation must create the result and exercise indexes.
     */
    public function test_activation_schema_defines_lookup_indexes(): void
    {
        $path = dirname(__DIR__, 2) . '/src/includes/class-astcc-database-manager.php';
        $body = $this->methodBody((string) file_get_contents($path), 'custom_create_db_tables');

        $this->assertMatchesRegularExpression(
            '/KEY\s+astcc_results_user_exercise_date\s*\(\s*user_id\s*,\s*exercise_id\s*,\s*result_date\s*(?:,\s*result_id\s*)?\)/i',
            $body
        );
        $this->assertMatchesRegularExpression(
            '/KEY\s+astcc_exercises_name\s*\(\s*exercise_name\s*\)/i',
            $body
        );
        $this->assertStringNotContainsString('UNIQUE KEY astcc_exercises_name', $body);
    }

    /**
     * ASTCC-SEC-007: the per-user redirect option must not autoload.
     */
    #[Group('known-bug')]
    public function test_redirect_option_disables_autoload(): void
    {
        $hits = $this->findMatches("/update_option\\s*\\(\\s*'quiz_completion_redirect_'/");

        $this->assertSame([], $hits, 'Redirect option stored with autoload: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-011: the activation notice must be dismissible and not permanent.
     */
    #[Group('known-bug')]
    public function test_activation_notice_is_stateful(): void
    {
        $hits = $this->findMatches('/function\s+activation_notice\s*\([^)]*\)\s*\{(?:(?!get_option|get_transient).){0,400}?echo/s');

        $this->assertSame([], $hits, 'Activation notice ignores stored state: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-013: deleting an exercise must confirm the affected result count.
     */
    #[Group('known-bug')]
    public function test_delete_exercise_checks_dependent_results(): void
    {
        $hits = $this->findMatches('/function\s+delete_exercise\s*\([^)]*\)\s*\{(?:(?!COUNT\s*\(|get_var).){0,400}?delete/s');

        $this->assertSame([], $hits, 'delete_exercise cascades without checking: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-SEC-008: uninstall must ask before dropping student data.
     */
    #[Group('known-bug')]
    public function test_uninstall_requires_opt_in(): void
    {
        $path = dirname(__DIR__, 2) . '/src/uninstall.php';
        $contents = (string) file_get_contents($path);

        $dropsData = (bool) preg_match('/DROP\s+TABLE/i', $contents);
        $checksOptIn = (bool) preg_match('/(get_option|get_site_option)\s*\(/i', $contents);

        $this->assertFalse($dropsData && !$checksOptIn, 'uninstall.php drops student tables unconditionally.');
    }

}
