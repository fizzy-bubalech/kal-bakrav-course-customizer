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
        ];

        foreach ($scripts as $script) {
            $result = $this->runCommand(['bash', '-n', $script]);
            $this->assertSame(
                0,
                $result['status'],
                "{$script} has a shell syntax error: {$result['stderr']}"
            );
        }

        $result = $this->runCommand(['php', '-l', 'tests/scripts/check-known-bugs.php']);
        $this->assertSame(
            0,
            $result['status'],
            "check-known-bugs.php has a PHP syntax error: {$result['stderr']}"
        );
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
}
