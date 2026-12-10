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
    private function shortcodes(
        array &$storedOptions,
        ?ASTCC_Database_Manager $manager = null,
        string $permalink = 'https://example.com/quiz',
        ?object $currentUser = null
    ): ASTCC_Shotcodes {
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('shortcode_atts')->alias(
            static fn (array $defaults, array $atts): array => array_merge($defaults, $atts)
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

    public function test_required_quiz_redirect_uses_json_encoded_url(): void
    {
        $stored = [];
        $quizUrl = 'https://example.com/quiz?x=1&y=2</script><script>alert(1)</script>';
        $manager = Mockery::mock(ASTCC_Database_Manager::class);
        $manager->shouldReceive('check_quiz_completion')
            ->once()
            ->with(null, 12)
            ->andReturn(false);

        $html = $this->shortcodes($stored, $manager, $quizUrl)
            ->required_quiz_shortcode(['quiz_id' => '12']);

        $this->assertSame(
            1,
            preg_match(
                '/<script type="text\/javascript">(.*?)<\/script>/s',
                $html,
                $matches
            )
        );
        $script = $matches[1];
        $this->assertStringNotContainsString('</script>', $script);
        $this->assertStringContainsString(
            'window.location.href = "https:\/\/example.com\/quiz?x=1' .
            '\u0026y=2\u003C\/script\u003E\u003Cscript\u003Ealert(1)' .
            '\u003C\/script\u003E";',
            $script
        );
        $this->assertStringContainsString(
            '<a href="' . $quizUrl . '">Click here</a>',
            $html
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
