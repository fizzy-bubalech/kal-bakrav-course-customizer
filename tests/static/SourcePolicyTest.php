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
     * ASTCC-TOOL-005: the plugin metadata must match the production platform.
     */
    public function test_plugin_header_declares_production_platform(): void
    {
        $header = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/course-customizer-php8.1.php',
            false,
            null,
            0,
            1024
        );

        $this->assertMatchesRegularExpression('/^ \* Plugin Name: Course Customizer$/m', $header);
        $this->assertMatchesRegularExpression('/^ \* Requires at least: 7\.2$/m', $header);
        $this->assertMatchesRegularExpression('/^ \* Requires PHP: 8\.3$/m', $header);
        $this->assertMatchesRegularExpression('/^ \* License: AGPL-3\.0-or-later$/m', $header);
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
     * ASTCC-SEC-006: JS data must use wp_json_encode() with hex escaping.
     */
    public function test_inline_script_data_is_hex_encoded(): void
    {
        $hits = $this->findMatches('/(?<!wp_)json_encode\s*\(/');
        $this->assertSame([], $hits, 'Raw json_encode() found: ' . json_encode($hits, JSON_PRETTY_PRINT));

        $path = dirname(__DIR__, 2) . '/src/includes/class-astcc-data-visualization.php';
        $contents = (string) file_get_contents($path);
        $this->assertMatchesRegularExpression(
            '/wp_json_encode\s*\(\s*\$regular_chart_data\s*,\s*\$json_flags\s*\)/',
            $contents
        );
        $this->assertMatchesRegularExpression(
            '/JSON_HEX_TAG\s*\|\s*JSON_HEX_AMP\s*\|\s*JSON_HEX_APOS\s*\|\s*JSON_HEX_QUOT/',
            $contents
        );
    }

    /**
     * ASTCC-SEC-006: first-party code must not load third-party assets from a CDN.
     */
    public function test_no_cdn_asset_urls_remain(): void
    {
        $hits = $this->findMatches(
            '/https?:\/\/(?:cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com)/'
        );

        $this->assertSame([], $hits, 'CDN asset URL found: ' . json_encode($hits, JSON_PRETTY_PRINT));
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
        $main = (string) file_get_contents(dirname(__DIR__, 2) . '/src/course-customizer-php8.1.php');
        $init = $this->methodBody($main, 'init_hooks');
        $this->assertNotSame('', $init, 'init_hooks() must exist so this guard cannot pass vacuously.');
        $this->assertDoesNotMatchRegularExpression(
            '/(?:->|::)\s*(?:add_min_max_columns|add_exercise_type_column|add_exercise_description_column|change_result_datatype_in_result_table|custom_create_db_tables|install_or_upgrade_schema)\s*\(/',
            $init,
            'Migrating schema from init_hooks() runs on every request.'
        );

        $manager = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/includes/class-astcc-database-manager.php'
        );
        $upgrade = $this->methodBody($manager, 'run_schema_upgrade');
        $this->assertNotSame('', $upgrade, 'The versioned schema upgrade must exist.');
        $this->assertMatchesRegularExpression('/custom_create_db_tables\s*\(/', $upgrade);
        $this->assertMatchesRegularExpression('/ensure_required_indexes\s*\(/', $upgrade);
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

    /** @return list<string> complete calls to a global function */
    private function functionCalls(string $contents, string $function): array
    {
        $calls = [];
        $offset = 0;
        $pattern = '/\b' . preg_quote($function, '/') . '\s*\(/';

        while (preg_match($pattern, $contents, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1];
            $open = strpos($contents, '(', $start);
            if ($open === false) {
                break;
            }

            $depth = 0;
            $length = strlen($contents);
            for ($index = $open; $index < $length; $index++) {
                if ($contents[$index] === '(') {
                    $depth++;
                    continue;
                }
                if ($contents[$index] !== ')') {
                    continue;
                }
                $depth--;
                if ($depth === 0) {
                    $calls[] = substr($contents, $start, $index - $start + 1);
                    $offset = $index + 1;
                    continue 2;
                }
            }

            break;
        }

        return $calls;
    }

    /** @return list<string> top-level arguments inside a call */
    private function callArguments(string $call): array
    {
        $open = strpos($call, '(');
        if ($open === false) {
            return [];
        }
        $arguments = substr($call, $open + 1, -1);

        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $escaped = false;
        $length = strlen($arguments);
        for ($index = 0; $index < $length; $index++) {
            $character = $arguments[$index];

            if ($quote !== null) {
                $current .= $character;
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote = $character;
                $current .= $character;
                continue;
            }
            if (str_contains('([{', $character)) {
                $depth++;
                $current .= $character;
                continue;
            }
            if (str_contains(')]}', $character)) {
                $depth--;
                $current .= $character;
                continue;
            }
            if ($character === ',' && $depth === 0) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }

            $current .= $character;
        }

        if ($current !== '' || $parts !== []) {
            $parts[] = trim($current);
        }

        return $parts;
    }

    /**
     * ASTCC-SEC-007: the per-user redirect option must not autoload.
     *
     * WordPress defaults update_option() to autoload=true, so a correct fix either
     * stops using an option or passes an explicit false third argument.
     */
    #[Group('known-bug')]
    public function test_redirect_option_disables_autoload(): void
    {
        $hits = [];
        foreach ($this->sources() as $file => $contents) {
            foreach ($this->functionCalls($contents, 'update_option') as $call) {
                $arguments = $this->callArguments($call);
                if (!isset($arguments[0]) || !preg_match('/^[\'\"]quiz_completion_redirect_/', $arguments[0])) {
                    continue;
                }

                $autoload = strtolower($arguments[2] ?? 'true');
                if ($autoload !== 'false') {
                    $hits[$file][] = $call;
                }
            }
        }

        $this->assertSame([], $hits, 'Redirect option stored with autoload: ' . json_encode($hits, JSON_PRETTY_PRINT));
    }

    /**
     * ASTCC-BUG-011: the activation notice must be stateful, dismissible, and
     * consumed so it never shows on every admin page forever.
     */
    public function test_activation_notice_is_stateful(): void
    {
        $hits = $this->findMatches('/function\s+activation_notice\s*\([^)]*\)\s*\{(?:(?!get_transient|get_option).){0,400}?echo/s');

        $this->assertSame([], $hits, 'Activation notice ignores stored state: ' . json_encode($hits, JSON_PRETTY_PRINT));

        $path = dirname(__DIR__, 2) . '/src/course-customizer-php8.1.php';
        $contents = (string) file_get_contents($path);
        $body = $this->methodBody($contents, 'activation_notice');

        $this->assertMatchesRegularExpression('/get_transient\s*\(/', $body);
        $this->assertMatchesRegularExpression('/delete_transient\s*\(/', $body);
        $this->assertMatchesRegularExpression(
            '/register_activation_hook\s*\(__FILE__\s*,\s*\[\s*\$this\s*,\s*"queue_activation_notice"\s*,?\s*\]\s*\)/',
            $contents
        );
        $this->assertMatchesRegularExpression('/set_transient\s*\(/', $this->methodBody($contents, 'queue_activation_notice'));
    }

    /**
     * ASTCC-BUG-011: the course style guard must mark the style as enqueued.
     */
    public function test_course_style_guard_sets_enqueued_flag(): void
    {
        $path = dirname(__DIR__, 2) . '/src/course-customizer-php8.1.php';
        $body = $this->methodBody((string) file_get_contents($path), 'course_page_style');

        $this->assertMatchesRegularExpression('/\$style_enqueued\s*=\s*true\s*;/', $body);
    }

    /**
     * ASTCC-BUG-013: deleting an exercise must check the affected result count
     * before it deletes the row. A helper whose name contains "count" is allowed,
     * so a correct refactor is not rejected by the shape of the source.
     */
    #[Group('known-bug')]
    public function test_delete_exercise_checks_dependent_results(): void
    {
        $path = dirname(__DIR__, 2) . '/src/includes/class-astcc-database-manager.php';
        $body = $this->methodBody((string) file_get_contents($path), 'delete_exercise');

        $this->assertNotSame('', $body, 'delete_exercise() is missing.');
        $this->assertMatchesRegularExpression(
            '/(?:COUNT\s*\(|get_var\s*\(|[a-z_]*count[a-z_]*\s*\()/i',
            $body,
            'delete_exercise() must check dependent results before deleting.'
        );
    }

    /**
     * ASTCC-SEC-008: uninstall must ask before dropping student data.
     */
    public function test_uninstall_requires_opt_in(): void
    {
        $path = dirname(__DIR__, 2) . '/src/uninstall.php';
        $contents = (string) file_get_contents($path);

        $this->assertStringNotContainsString('DROP TABLE', $contents);

        $policyPath = dirname(__DIR__, 2) . '/src/includes/class-astcc-uninstaller.php';
        $policy = (string) file_get_contents($policyPath);

        $this->assertMatchesRegularExpression('/get_option\s*\(/', $policy);
        $this->assertMatchesRegularExpression(
            '/if\s*\(\s*\$delete_data\s*\)\s*\{\s*self::drop_custom_tables\s*\(/',
            $policy
        );
        $this->assertStringContainsString(
            'DROP TABLE IF EXISTS {$wpdb->prefix}results, {$wpdb->prefix}exercises',
            $policy
        );
    }

    /**
     * ASTCC-SEC-008: the existing settings page owns the explicit opt-in form.
     */
    public function test_uninstall_opt_in_form_uses_capability_and_nonce(): void
    {
        $admin = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/includes/class-astcc-admin.php'
        );
        $this->assertStringContainsString('astcc_uninstall_settings', $admin);
        $this->assertStringContainsString('current_user_can("manage_options")', $admin);
        $this->assertMatchesRegularExpression(
            '/update_option\s*\(\s*ASTCC_Uninstaller::OPT_IN_OPTION,[\s\S]*?false\s*\)/',
            $admin
        );

        $form = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/admin/partials/course-customizer-admin-display.php'
        );
        $this->assertStringContainsString('name="astcc_uninstall_delete_data"', $form);
        $this->assertStringContainsString(
            'wp_nonce_field("astcc_uninstall_settings", "astcc_uninstall_nonce")',
            $form
        );
        $this->assertStringContainsString('Student data is kept by default.', $form);
    }

}
