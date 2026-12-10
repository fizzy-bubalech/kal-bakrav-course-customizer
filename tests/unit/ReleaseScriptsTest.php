<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;

/**
 * ASTCC-TOOL-002: release shell helpers must stay syntactically valid and keep
 * the activation-smoke lifecycle safe without needing a live WordPress site.
 */
final class ReleaseScriptsTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @param list<string> $command
     * @return array{status: int, stdout: string, stderr: string}
     */
    private function runCommand(array $command): array
    {
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes, $this->root());
        $this->assertIsResource($process);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        return [
            'status' => $status,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }

    public function test_shell_helpers_have_valid_syntax(): void
    {
        $scripts = [
            'tests/release/activation-smoke.sh',
            'tests/release/verify-archive.sh',
            'tests/scripts/run-known-bugs.sh',
            'workflow-scripts/graduate-release.sh',
        ];

        foreach ($scripts as $script) {
            $result = $this->runCommand(['bash', '-n', $script]);
            $this->assertSame(
                0,
                $result['status'],
                "{$script} has a shell syntax error: {$result['stderr']}"
            );
        }

        foreach (['tests/scripts/check-known-bugs.php', 'tests/fixtures/object-cache-probe.php'] as $script) {
            $result = $this->runCommand(['php', '-l', $script]);
            $this->assertSame(
                0,
                $result['status'],
                "{$script} has a PHP syntax error: {$result['stderr']}"
            );
        }
    }

    public function test_activation_smoke_uses_original_plugin_and_shared_host_guard(): void
    {
        $script = (string) file_get_contents($this->root() . '/tests/release/activation-smoke.sh');

        $this->assertStringContainsString(
            'ASTCC_ORIGINAL_PLUGIN:-course-customizer-php8.1/course-customizer-php8.1.php',
            $script
        );
        $this->assertStringContainsString('wp plugin list --status=active --field=name', $script);
        $this->assertStringNotContainsString('wp plugin deactivate --all', $script);
        $this->assertStringNotContainsString('wp plugin delete', $script);
        $this->assertStringContainsString('tests/fixtures/require-staging.php', $script);
        $this->assertStringContainsString('astcc_test_runtime();', $script);
    }

    public function test_activation_smoke_restores_original_before_artifact_cleanup(): void
    {
        $script = (string) file_get_contents($this->root() . '/tests/release/activation-smoke.sh');
        $cleanup = strpos($script, 'cleanup() {');
        $restore = strpos($script, 'wp plugin activate "$original_name"', (int) $cleanup);
        $deactivateArtifact = strpos($script, 'wp plugin deactivate "$slug"', (int) $cleanup);
        $removeDest = strpos($script, 'rm -rf "$dest"', (int) $cleanup);

        $this->assertNotFalse($cleanup);
        $this->assertNotFalse($restore);
        $this->assertNotFalse($deactivateArtifact);
        $this->assertNotFalse($removeDest);
        $this->assertLessThan($deactivateArtifact, $restore);
        $this->assertLessThan($removeDest, $deactivateArtifact);

        $deactivateOriginal = strpos($script, 'wp plugin deactivate "$original_name"');
        $activateArtifact = strpos($script, 'wp plugin activate "$slug"');
        $this->assertNotFalse($deactivateOriginal);
        $this->assertNotFalse($activateArtifact);
        $this->assertLessThan($activateArtifact, $deactivateOriginal);

        $this->assertStringContainsString(
            'wp plugin activate "$original_name" --skip-plugins',
            $script,
            'Original reactivation must skip loading the still-active artifact.'
        );
        $this->assertStringContainsString(
            'wp plugin deactivate "$slug" --skip-plugins',
            $script,
            'Artifact cleanup must not load plugin code while restoring state.'
        );
    }

    public function test_activation_smoke_does_not_hide_cleanup_failures(): void
    {
        $script = (string) file_get_contents($this->root() . '/tests/release/activation-smoke.sh');

        $this->assertStringContainsString('cleanup_status=1', $script);
        $this->assertStringContainsString('cleanup failed; inspect original plugin state manually', $script);
        $this->assertStringContainsString('exit_status=$cleanup_status', $script);
        $this->assertMatchesRegularExpression('/exit "\\$exit_status"/', $script);
    }

    public function test_graduate_release_script_keeps_safe_lifecycle(): void
    {
        $script = (string) file_get_contents($this->root() . '/workflow-scripts/graduate-release.sh');

        $this->assertStringContainsString('MODE="dry-run"', $script);
        $this->assertStringContainsString('--prepare-only', $script);
        $this->assertStringContainsString('--push', $script);
        $this->assertStringContainsString('--tag-only', $script);
        $this->assertStringContainsString('git merge --no-ff dev', $script);
        $this->assertStringContainsString('git merge --ff-only main', $script);
        $this->assertStringContainsString('git push "$REMOTE" main', $script);
        $this->assertStringContainsString('git push "$REMOTE" "$TARGET"', $script);
        $this->assertStringContainsString('just test-integration', $script);
        $this->assertStringContainsString('just test-e2e', $script);
        $this->assertStringContainsString('just sync', $script);
        $this->assertStringContainsString('ASTCC_ALLOW_DESTRUCTIVE_TESTS=1', $script);
        $this->assertStringContainsString('WP_ENVIRONMENT_TYPE=staging', $script);
        $this->assertStringContainsString(
            'run_in_staging ddev exec env \\',
            $script,
            'Activation smoke must receive its container WP_ROOT inside ddev.'
        );
        $this->assertStringContainsString('tests/release/verify-archive.sh', $script);
        $this->assertStringContainsString('tests/release/activation-smoke.sh', $script);
        $this->assertStringContainsString("--exclude='/vendor/'", $script);
        $this->assertStringNotContainsString('dev2main', $script);
        $this->assertStringNotContainsString('git reset', $script);
        $this->assertStringNotContainsString('git stash', $script);
        $this->assertStringNotContainsString('gh release', $script);
        $this->assertStringNotContainsString('docker ', $script);
    }

    public function test_e2e_job_is_serialized_after_integration(): void
    {
        $workflow = (string) file_get_contents($this->root() . '/.github/workflows/tests.yml');
        $e2e = strpos($workflow, "\n  e2e:");
        $this->assertNotFalse($e2e);
        $block = substr($workflow, (int) $e2e);

        $this->assertMatchesRegularExpression('/needs:\s*\[unit, integration\]/', $block);
        $this->assertMatchesRegularExpression(
            '/needs\.integration\.result == \'success\'/',
            $block
        );
    }

    public function test_playwright_helpers_survive_merge_resolution(): void
    {
        $db = (string) file_get_contents($this->root() . '/playwright/helpers/db.ts');
        $quiz = (string) file_get_contents($this->root() . '/playwright/helpers/quiz.ts');

        foreach ([
            'shellQuote',
            'wpCli',
            'objectCacheProbe',
            'sql',
            'latestResult',
            'countResults',
            'assertNoRowsLeft',
            'resetQuizAttempts',
            'purgeResults',
            'debugLogSize',
            'debugLogSince',
        ] as $helper) {
            $this->assertMatchesRegularExpression(
                '/\bfunction ' . preg_quote($helper, '/') . '\s*\(/',
                $db,
                "playwright/helpers/db.ts is missing {$helper}()"
            );
        }

        $assertHelper = strpos($db, 'function assertNoRowsLeft');
        $reset = strpos($db, 'function resetQuizAttempts');
        $this->assertNotFalse($assertHelper);
        $this->assertNotFalse($reset);
        $this->assertLessThan($reset, $assertHelper);
        $this->assertStringContainsString('Failed to clear ', $db);
        $this->assertStringContainsString('row(s) remain', $db);

        foreach (['requestAction', 'waitForAjaxAction', 'waitForCourseCustomizer', 'completeQuiz', 'openQuiz'] as $helper) {
            $this->assertMatchesRegularExpression(
                '/\b(?:async )?function ' . preg_quote($helper, '/') . '\s*\(/',
                $quiz,
                "playwright/helpers/quiz.ts is missing {$helper}()"
            );
        }
    }

    public function test_object_cache_probe_uses_direct_php_bootstrap(): void
    {
        $probe = (string) file_get_contents($this->root() . '/tests/fixtures/object-cache-probe.php');
        $argvClear = strpos($probe, "\$_SERVER['argv'] = [];");
        $wpLoad = strpos($probe, "require \$wpRoot . '/wp-load.php';");
        $this->assertNotFalse($argvClear);
        $this->assertNotFalse($wpLoad);
        $this->assertLessThan($wpLoad, $argvClear, 'argv must be cleared before wp-load.php');
        $this->assertStringContainsString('wp_using_ext_object_cache()', $probe);
        $this->assertStringContainsString('if (!wp_cache_flush())', $probe);
        $this->assertStringNotContainsString('wp_cache_flush() !== true', $probe);
        $this->assertStringContainsString('uPress WP_Object_Cache::flush()', $probe);

        $db = (string) file_get_contents($this->root() . '/playwright/helpers/db.ts');
        $this->assertStringContainsString("'ddev',\n    'exec',", $db);
        $this->assertStringNotContainsString("wpCli(['cache', 'flush'])", $db);
        $this->assertStringNotContainsString("wpCli(['eval', 'wp_cache_set", $db);
    }

    public function test_release_rsync_excludes_only_root_composer_vendor(): void
    {
        $workflow = (string) file_get_contents($this->root() . '/.github/workflows/release.yml');

        $this->assertStringContainsString("--exclude='/vendor/'", $workflow);
        $this->assertStringNotContainsString("--exclude='vendor'", $workflow);
    }

    public function test_root_anchored_rsync_keeps_first_party_vendor_assets(): void
    {
        $temp = sys_get_temp_dir() . '/astcc-rsync-' . bin2hex(random_bytes(6));
        $source = $temp . '/src';
        $destination = $temp . '/release';

        try {
            mkdir($source . '/vendor', 0777, true);
            mkdir($source . '/admin/vendor/dual-listbox', 0777, true);
            mkdir($source . '/js/vendor/chart.js', 0777, true);
            file_put_contents($source . '/vendor/composer-installed.php', 'root composer dependency');
            file_put_contents($source . '/admin/vendor/dual-listbox/dual-listbox.js', 'first-party admin asset');
            file_put_contents($source . '/js/vendor/chart.js/chart.min.js', 'first-party chart asset');

            $result = $this->runCommand([
                'rsync',
                '-a',
                '--exclude=/vendor/',
                $source . '/',
                $destination . '/',
            ]);

            $this->assertSame(0, $result['status'], $result['stderr']);
            $this->assertFileDoesNotExist($destination . '/vendor/composer-installed.php');
            $this->assertFileExists($destination . '/admin/vendor/dual-listbox/dual-listbox.js');
            $this->assertFileExists($destination . '/js/vendor/chart.js/chart.min.js');
        } finally {
            $this->runCommand(['rm', '-rf', $temp]);
        }
    }
}
