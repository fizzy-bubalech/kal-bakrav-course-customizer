<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Data_Visualization;
use CourseCustomizer\ASTCC_Database_Manager;
use Mockery;

/**
 * ASTCC-SEC-006: chart data must be JS-safe, and Chart.js must load from the
 * pinned local vendor copy instead of a CDN.
 */
final class DataVisualizationOutputTest extends TestCase
{
    private const SOURCE_ROOT = __DIR__ . '/../../src/';

    /** @var list<int> */
    private array $jsonFlags = [];

    /** @param array<string, array<int, array<string, string>>> $data */
    private function visualization(array $data): ASTCC_Data_Visualization
    {
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('add_action')->justReturn(null);
        Functions\when('shortcode_atts')->alias(
            static fn(array $defaults, array $atts): array =>
                array_merge($defaults, $atts)
        );
        Functions\when('plugins_url')->alias(
            static fn(string $path = '', string $plugin = ''): string =>
                'https://example.test/plugin/' . ltrim($path, '/')
        );
        Functions\when('esc_url')->returnArg();
        Functions\when('wp_json_encode')->alias(
            function (mixed $value, int $flags = 0): string|false {
                $this->jsonFlags[] = $flags;

                return json_encode($value, $flags);
            }
        );

        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('get_exercises_results')
            ->once()
            ->andReturn($data);

        return new ASTCC_Data_Visualization($manager);
    }

    public function test_chart_data_cannot_break_out_of_inline_script(): void
    {
        $attack = '</script><script>alert(1)</script>';
        $html = $this->visualization([
            $attack => [
                [
                    'exercise_type' => 'COUNT',
                    'result' => '7',
                    'result_date' => gmdate('Y-m-d H:i:s'),
                ],
            ],
        ])->display_data_graph(['exercises' => 'fixture']);

        $this->assertStringNotContainsString($attack, $html);
        $this->assertStringNotContainsString('</script><script>', $html);
        $this->assertStringContainsString(
            '\u003C\/script\u003E\u003Cscript\u003Ealert(1)\u003C\/script\u003E',
            $html
        );
        $this->assertSame(
            [
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
            ],
            $this->jsonFlags
        );
    }

    public function test_chart_uses_local_pinned_asset_not_a_cdn(): void
    {
        $html = $this->visualization([])->display_data_graph(
            ['exercises' => 'fixture']
        );

        $this->assertStringContainsString(
            'src="https://example.test/plugin/js/vendor/chart.js/chart.min.js?ver=3.9.1"',
            $html
        );
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);

        $asset = realpath(
            self::SOURCE_ROOT . 'js/vendor/chart.js/chart.min.js'
        );
        $license = realpath(self::SOURCE_ROOT . 'js/vendor/chart.js/LICENSE.md');
        $this->assertNotFalse($asset);
        $this->assertNotFalse($license);
        $this->assertSame(
            'fbc45926e6b46845a0f905552a0e0b1331049bff1115ecf94dbe0904d895e710',
            hash_file('sha256', $asset)
        );
        $this->assertStringContainsString(
            'window.Chart=',
            (string) file_get_contents($asset)
        );
        $this->assertStringContainsString(
            'The MIT License (MIT)',
            (string) file_get_contents($license)
        );
    }
}
