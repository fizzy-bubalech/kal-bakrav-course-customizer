<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Admin;
use CourseCustomizer\ASTCC_Database_Manager;
use Mockery;

require_once dirname(__DIR__, 2) . '/src/includes/class-astcc-admin.php';

/**
 * ASTCC-BUG-012: the reports page must load its DualListbox dependency from a
 * pinned local copy, before reports-page.js, and the partial must not load a
 * raw CDN copy by itself.
 */
final class AdminReportsAssetsTest extends TestCase
{
    private const SOURCE_ROOT = __DIR__ . '/../../src/';

    /** @return array{0: string, 1: string} */
    private function localAsset(string $relativePath): array
    {
        $path = realpath(self::SOURCE_ROOT . $relativePath);
        $this->assertNotFalse($path, "Missing local asset: {$relativePath}");

        return [$path, (string) file_get_contents($path)];
    }

    public function test_reports_page_enqueues_pinned_local_library_before_page_script(): void
    {
        $scripts = [];
        $styles = [];

        Functions\when('plugin_dir_path')->alias(
            static fn(string $file): string => self::SOURCE_ROOT
        );
        Functions\when('plugins_url')->alias(
            static fn(string $path = '', string $plugin = ''): string =>
                'https://example.test/plugin/' . $path
        );
        Functions\when('admin_url')->justReturn('https://example.test/wp-admin/admin-ajax.php');
        Functions\when('wp_create_nonce')->justReturn('nonce');
        Functions\when('wp_localize_script')->justReturn(true);
        Functions\when('wp_nonce_field')->justReturn(null);
        Functions\when('submit_button')->alias(
            static function (): void {
                echo '<button type="submit">Generate Report</button>';
            }
        );
        Functions\when('esc_url')->returnArg();
        Functions\when('esc_attr')->returnArg();
        Functions\when('esc_html')->returnArg();
        Functions\when('wp_enqueue_script')->alias(
            static function (
                string $handle,
                string $src = '',
                array $deps = [],
                string|bool $version = false,
                bool $inFooter = false
            ) use (&$scripts): void {
                $scripts[$handle] = compact('src', 'deps', 'version', 'inFooter');
            }
        );
        Functions\when('wp_enqueue_style')->alias(
            static function (
                string $handle,
                string $src = '',
                array $deps = [],
                string|bool $version = false
            ) use (&$styles): void {
                $styles[$handle] = compact('src', 'deps', 'version');
            }
        );

        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('get_all_exercises')->once()->andReturn([
            [
                'exercise_id' => 7,
                'exercise_name' => 'Fixture exercise',
                'exercise_type' => 'TEXT',
            ],
        ]);

        ob_start();
        try {
            (new ASTCC_Admin($manager))->display_reports_page();
        } finally {
            $html = (string) ob_get_clean();
        }

        $this->assertArrayHasKey('dual-listbox', $scripts);
        $this->assertSame('2.0.0', $scripts['dual-listbox']['version']);
        $this->assertSame([], $scripts['dual-listbox']['deps']);
        $this->assertSame(
            'https://example.test/plugin/admin/vendor/dual-listbox/dual-listbox.js',
            $scripts['dual-listbox']['src']
        );

        $this->assertArrayHasKey('dual-listbox-css', $styles);
        $this->assertSame('2.0.0', $styles['dual-listbox-css']['version']);
        $this->assertSame(
            'https://example.test/plugin/admin/vendor/dual-listbox/dual-listbox.css',
            $styles['dual-listbox-css']['src']
        );

        $this->assertArrayHasKey('reports-page', $scripts);
        $this->assertSame(['dual-listbox'], $scripts['reports-page']['deps']);

        [$jsPath, $js] = $this->localAsset('admin/vendor/dual-listbox/dual-listbox.js');
        [$cssPath, $css] = $this->localAsset('admin/vendor/dual-listbox/dual-listbox.css');
        $this->localAsset('admin/vendor/dual-listbox/LICENSE');

        $this->assertSame(
            'c9b0827c91b09ffa0c719df12e181b0f7b4be291baec84daf64a27df38deade8',
            hash_file('sha256', $jsPath)
        );
        $this->assertSame(
            '8afb8e2018873877db15a5344a07797e8d2fdf4144d1e9ce5a98889d0cdb2bc4',
            hash_file('sha256', $cssPath)
        );
        $this->assertStringContainsString('window.DualListbox', $js);
        $this->assertStringContainsString('.dual-listbox', $css);

        $this->assertStringContainsString('class="select1"', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);
        $this->assertStringNotContainsString('<script', $html);
    }
}
