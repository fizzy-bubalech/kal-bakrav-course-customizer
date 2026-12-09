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
    private function shortcodes(array &$storedOptions): ASTCC_Shotcodes
    {
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('shortcode_atts')->alias(
            static fn (array $defaults, array $atts): array => array_merge($defaults, $atts)
        );
        Functions\when('esc_url_raw')->returnArg();
        Functions\when('wp_validate_redirect')->alias(
            static fn (string $url): bool => str_starts_with($url, 'https://example.com')
        );
        Functions\when('home_url')->justReturn('https://home.example/');
        Functions\when('get_current_user_id')->justReturn(8);
        Functions\when('update_option')->alias(
            static function (string $key, mixed $value) use (&$storedOptions): bool {
                $storedOptions[$key] = $value;
                return true;
            }
        );

        return new ASTCC_Shotcodes(Mockery::mock(ASTCC_Database_Manager::class));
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
}
