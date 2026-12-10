<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Shotcodes;

/**
 * ASTCC-SEC-010: required_quiz is enforced before the template renders.
 *
 * These tests exercise the redirect-target decision against the real staging
 * quiz and a fixture student. The decision runs before any header or output,
 * so a direct no-JavaScript request receives a redirect instead of protected
 * HTML. The template_redirect hook itself exits, so it is verified by the
 * direct-browser check rather than inside PHPUnit.
 */
final class RequiredQuizAccessTest extends IntegrationTestCase
{
    private const QUIZ_ID = 14339;

    private ASTCC_Shotcodes $shortcodes;
    private int $studentId = 0;
    private mixed $originalQuizProgress = null;

    protected function setUp(): void
    {
        parent::setUp();
        $user = get_user_by('login', 'e2e_student');
        if (!$user) {
            $this->markTestSkipped('e2e_student fixture user is required');
        }
        $this->studentId = (int) $user->ID;
        $this->originalQuizProgress = get_user_meta(
            $this->studentId,
            '_sfwd-quizzes',
            true
        );
        $this->shortcodes = new ASTCC_Shotcodes(new ASTCC_Database_Manager());
    }

    protected function tearDown(): void
    {
        if ($this->studentId > 0) {
            if ($this->originalQuizProgress === '' || $this->originalQuizProgress === null) {
                delete_user_meta($this->studentId, '_sfwd-quizzes');
            } else {
                update_user_meta(
                    $this->studentId,
                    '_sfwd-quizzes',
                    $this->originalQuizProgress
                );
            }
        }
        wp_set_current_user(0);
        parent::tearDown();
    }

    private function setQuizPassed(bool $passed): void
    {
        update_user_meta(
            $this->studentId,
            '_sfwd-quizzes',
            [
                [
                    'quiz' => self::QUIZ_ID,
                    'pass' => $passed ? 1 : 0,
                ],
            ]
        );
    }

    public function test_fixture_quiz_exists(): void
    {
        $quiz = get_post(self::QUIZ_ID);

        $this->assertInstanceOf(\WP_Post::class, $quiz);
        $this->assertSame('sfwd-quiz', $quiz->post_type);
    }

    public function test_incomplete_quiz_redirects_to_quiz_before_render(): void
    {
        wp_set_current_user($this->studentId);
        $this->setQuizPassed(false);

        $decision = $this->shortcodes->required_quiz_access_decision(
            '<p>Protected lesson content</p>[required_quiz quiz_id="' . self::QUIZ_ID . '"]',
            $this->studentId
        );

        $this->assertSame('redirect', $decision['action']);
        $this->assertSame(self::QUIZ_ID, $decision['quiz_id']);
        $this->assertSame(get_permalink(self::QUIZ_ID), $decision['url']);
    }

    public function test_completed_quiz_allows_content(): void
    {
        wp_set_current_user($this->studentId);
        $this->setQuizPassed(true);

        $decision = $this->shortcodes->required_quiz_access_decision(
            '<p>Protected lesson content</p>[required_quiz quiz_id="' . self::QUIZ_ID . '"]',
            $this->studentId
        );

        $this->assertSame(
            ['action' => 'allow', 'url' => null, 'quiz_id' => null],
            $decision
        );
    }

    public function test_invalid_quiz_id_is_denied(): void
    {
        wp_set_current_user($this->studentId);

        $decision = $this->shortcodes->required_quiz_access_decision(
            '<p>Protected lesson content</p>[required_quiz quiz_id="999999999"]',
            $this->studentId
        );

        $this->assertSame('deny', $decision['action']);
        $this->assertNull($decision['url']);
    }

    public function test_reached_shortcode_returns_link_without_script_redirect(): void
    {
        wp_set_current_user($this->studentId);
        $this->setQuizPassed(false);

        $html = $this->shortcodes->required_quiz_shortcode([
            'quiz_id' => (string) self::QUIZ_ID,
        ]);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('window.location', $html);
        $this->assertStringContainsString(
            '<a href="' . get_permalink(self::QUIZ_ID) . '">Click here</a>',
            $html
        );
    }
}
