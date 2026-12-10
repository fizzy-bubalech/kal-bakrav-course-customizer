<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Shotcodes;
use Mockery;

final class ShortcodesTest extends TestCase
{
    /** @param list<int> $invalidQuizIds */
    private function shortcodes(
        array &$storedOptions,
        ?ASTCC_Database_Manager $manager = null,
        string $permalink = 'https://example.com/quiz',
        ?object $currentUser = null,
        array $invalidQuizIds = []
    ): ASTCC_Shotcodes {
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('shortcode_atts')->alias(
            static fn (array $defaults, array $atts): array => array_merge($defaults, $atts)
        );
        Functions\when('shortcode_parse_atts')->alias(
            static function (string $text): array {
                $attributes = [];
                if (preg_match_all(
                    '/([A-Za-z0-9_-]+)\s*=\s*"([^"]*)"/',
                    $text,
                    $matches,
                    PREG_SET_ORDER
                )) {
                    foreach ($matches as $match) {
                        $attributes[$match[1]] = $match[2];
                    }
                }
                if (preg_match_all(
                    "/\s([A-Za-z0-9_-]+)\s*=\s*'([^']*)'/",
                    $text,
                    $matches,
                    PREG_SET_ORDER
                )) {
                    foreach ($matches as $match) {
                        $attributes[$match[1]] = $match[2];
                    }
                }

                return $attributes;
            }
        );
        Functions\when('get_post')->alias(
            static fn (int $id): ?object => in_array($id, $invalidQuizIds, true)
                ? null
                : (object) ['ID' => $id, 'post_type' => 'sfwd-quiz']
        );
        Functions\when('esc_url_raw')->returnArg();
        Functions\when('esc_url')->returnArg();
        Functions\when('esc_html')->alias(
            static fn (mixed $value): string => htmlspecialchars(
                (string) $value,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            )
        );
        Functions\when('wp_json_encode')->alias(
            static fn (mixed $value, int $flags = 0): string|false =>
                json_encode($value, $flags)
        );
        Functions\when('wp_validate_redirect')->alias(
            static fn (string $url): bool => str_starts_with($url, 'https://example.com')
        );
        Functions\when('home_url')->justReturn('https://home.example/');
        Functions\when('get_current_user_id')->justReturn(8);
        Functions\when('get_permalink')->alias(
            static fn (int $id): string => $permalink
        );
        Functions\when('wp_get_current_user')->justReturn(
            $currentUser ?? (object) ['display_name' => 'Fixture User']
        );
        Functions\when('update_option')->alias(
            static function (string $key, mixed $value) use (&$storedOptions): bool {
                $storedOptions[$key] = $value;
                return true;
            }
        );

        return new ASTCC_Shotcodes(
            $manager ?? Mockery::mock(ASTCC_Database_Manager::class)
        );
    }

    public function test_named_url_attribute_is_stored(): void
    {
        $stored = [];
        $this->shortcodes($stored)->quiz_completed_redirect_shortcode([
            'url' => 'https://example.com/finish',
        ]);

        $this->assertSame(['quiz_completion_redirect_8' => 'https://example.com/finish'], $stored);
    }

    public function test_invalid_url_falls_back_to_home(): void
    {
        $stored = [];
        $this->shortcodes($stored)->quiz_completed_redirect_shortcode([
            'url' => 'javascript:alert(1)',
        ]);

        $this->assertSame(['quiz_completion_redirect_8' => 'https://home.example/'], $stored);
    }

    public function test_default_attribute_falls_back_to_home(): void
    {
        $stored = [];
        $this->shortcodes($stored)->quiz_completed_redirect_shortcode([]);

        $this->assertSame(['quiz_completion_redirect_8' => 'https://home.example/'], $stored);
    }

    public function test_shortcode_fallback_links_to_quiz_without_javascript_redirect(): void
    {
        $stored = [];
        $quizUrl = 'https://example.com/quiz';
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('check_quiz_completion')
            ->once()
            ->with(null, 12)
            ->andReturn(false);

        $html = $this->shortcodes($stored, $manager, $quizUrl)
            ->required_quiz_shortcode(['quiz_id' => '12']);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('window.location', $html);
        $this->assertStringContainsString(
            '<a href="' . $quizUrl . '">Click here</a>',
            $html
        );
    }

    public function test_access_decision_allows_content_without_required_quiz(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldNotReceive('check_quiz_completion');

        $decision = $this->shortcodes($stored, $manager)
            ->required_quiz_access_decision('<p>No gate here.</p>', 8);

        $this->assertSame(
            ['action' => 'allow', 'url' => null, 'quiz_id' => null],
            $decision
        );
    }

    public function test_access_decision_redirects_when_parsed_quiz_is_incomplete(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('check_quiz_completion')
            ->once()
            ->with(8, 12)
            ->andReturn(false);

        $decision = $this->shortcodes($stored, $manager)
            ->required_quiz_access_decision(
                '<p>Protected</p>[required_quiz quiz_id="12"]',
                8
            );

        $this->assertSame(
            [
                'action' => 'redirect',
                'url' => 'https://example.com/quiz',
                'quiz_id' => 12,
            ],
            $decision
        );
    }

    public function test_access_decision_allows_parsed_completed_quiz(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('check_quiz_completion')
            ->once()
            ->with(8, 12)
            ->andReturn(true);

        $decision = $this->shortcodes($stored, $manager)
            ->required_quiz_access_decision(
                '<p>Protected</p>[required_quiz quiz_id="12"]',
                8
            );

        $this->assertSame(
            ['action' => 'allow', 'url' => null, 'quiz_id' => null],
            $decision
        );
    }

    public function test_access_decision_denies_unknown_quiz(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldNotReceive('check_quiz_completion');

        $decision = $this->shortcodes($stored, $manager, 'https://example.com/quiz', null, [12])
            ->required_quiz_access_decision(
                '<p>Protected</p>[required_quiz quiz_id="12"]',
                8
            );

        $this->assertSame(
            ['action' => 'deny', 'url' => null, 'quiz_id' => 12],
            $decision
        );
    }

    public function test_access_decision_denies_missing_quiz_id(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldNotReceive('check_quiz_completion');

        $decision = $this->shortcodes($stored, $manager)
            ->required_quiz_access_decision('<p>Protected</p>[required_quiz]', 8);

        $this->assertSame(
            ['action' => 'deny', 'url' => null, 'quiz_id' => null],
            $decision
        );
    }

    public function test_access_decision_does_not_redirect_quiz_to_itself(): void
    {
        $stored = [];
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldNotReceive('check_quiz_completion');

        $decision = $this->shortcodes($stored, $manager)
            ->required_quiz_access_decision(
                '<p>Quiz</p>[required_quiz quiz_id="12"]',
                8,
                12
            );

        $this->assertSame(
            ['action' => 'allow', 'url' => null, 'quiz_id' => null],
            $decision
        );
    }

    public function test_user_display_name_shortcode_is_escaped(): void
    {
        $stored = [];
        $html = $this->shortcodes(
            $stored,
            null,
            'https://example.com/quiz',
            (object) ['display_name' => '<script>alert(1)</script>']
        )->shortcode_user_display_name();

        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $html
        );
    }
}
