<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Data_Visualization;
use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-BUG-007: the shortcode must render every control that
 * user-results-table.js binds to, with labels and escaped options.
 */
final class UserResultsTableRenderTest extends IntegrationTestCase
{
    private int $exerciseId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $user = get_user_by('login', 'e2e_student');
        if (!$user) {
            $this->markTestSkipped('e2e_student fixture user is missing');
        }

        wp_set_current_user((int) $user->ID);
    }

    protected function tearDown(): void
    {
        if ($this->exerciseId > 0) {
            $this->deleteFixtureExercise($this->exerciseId);
        }

        parent::tearDown();
    }

    public function test_renders_filter_search_message_and_pagination_controls(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression(
            '/<label for="filter-exercise"[^>]*>\s*Filter by exercise\s*<\/label>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<select id="filter-exercise"[^>]*>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<label for="search-input"[^>]*>\s*Search results\s*<\/label>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input type="search" id="search-input"[^>]*>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<button type="button" id="apply-filters"[^>]*>\s*Apply\s*<\/button>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<div id="message-container"[^>]*>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<label for="current-page-selector"[^>]*>\s*Current page\s*<\/label>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input class="current-page" id="current-page-selector"[^>]*>/',
            $html
        );

        foreach (['first-page', 'prev-page', 'next-page', 'last-page'] as $class) {
            $this->assertMatchesRegularExpression(
                '/<button type="button" class="' . $class . ' button"[^>]*>/',
                $html,
                "Pagination control {$class} must be a button."
            );
        }
    }

    public function test_renders_escaped_exercise_options(): void
    {
        $rawName = 'fixture_<script>alert("x")</script>_' . wp_generate_password(6, false);
        $this->exerciseId = $this->createFixtureExercise($rawName);

        $html = $this->render();

        $this->assertStringContainsString(
            'value="' . $this->exerciseId . '"',
            $html
        );
        $this->assertStringContainsString(esc_html($rawName), $html);
        $this->assertStringNotContainsString('<script>alert("x")</script>', $html);
        $this->assertStringContainsString('All exercises', $html);
    }

    private function render(): string
    {
        $visualization = new ASTCC_Data_Visualization(new ASTCC_Database_Manager());

        return $visualization->display_user_results_table([]);
    }
}
