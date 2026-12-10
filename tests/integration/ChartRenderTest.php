<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Data_Visualization;
use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-SEC-006: a real database exercise name cannot break out of the inline
 * chart script, and the chart loads the local pinned Chart.js asset.
 */
final class ChartRenderTest extends IntegrationTestCase
{
    private int $exerciseId = 0;

    protected function tearDown(): void
    {
        if ($this->exerciseId > 0) {
            $this->deleteFixtureExercise($this->exerciseId);
        }

        parent::tearDown();
    }

    public function test_adversarial_exercise_name_is_encoded_and_chart_is_local(): void
    {
        $attack = '</script><script>alert(1)</script>';
        $name = 'fixture_chart_' . wp_generate_password(6, false) . $attack;
        $this->exerciseId = $this->createFixtureExercise($name);

        $html = (new ASTCC_Data_Visualization(new ASTCC_Database_Manager()))
            ->display_data_graph(['exercises' => $name]);

        $this->assertStringNotContainsString($attack, $html);
        $this->assertStringNotContainsString('</script><script>', $html);
        $this->assertStringContainsString(
            '\u003C\/script\u003E\u003Cscript\u003Ealert(1)\u003C\/script\u003E',
            $html
        );
        $this->assertStringContainsString(
            '/js/vendor/chart.js/chart.min.js?ver=3.9.1',
            $html
        );
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);
    }
}
