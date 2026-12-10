<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

/**
 * ASTCC-BUG-006: quiz property endpoints speak the ProQuiz question ID domain.
 */
final class QuizQuestionMapTest extends IntegrationTestCase
{
    private const QUIZ_ID = 14339;

    private function student(): int
    {
        $user = get_user_by('login', 'e2e_student');
        if (!$user) {
            $this->markTestSkipped('e2e_student fixture user is missing');
        }

        return (int) $user->ID;
    }

    /** @return array<string, mixed> */
    private function callEndpoint(string $method): array
    {
        $_POST = [
            'nonce' => wp_create_nonce('my_ajax_nonce'),
            'quiz_id' => self::QUIZ_ID,
        ];
        $_REQUEST = $_POST;

        $this->interceptWpDie();
        ob_start();
        try {
            course_customizer()->{$method}();
            $this->fail($method . '() returned instead of ending the request');
        } catch (\RuntimeException $error) {
            $this->assertSame('wp_die', $error->getMessage());
        } catch (\TypeError | \ArgumentCountError $error) {
            $this->fail('Endpoint caused a PHP type error: ' . $error->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $response = json_decode((string) $output, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);

        return $response;
    }

    /** @return list<int> */
    private function quizProQuestionIds(): array
    {
        $questionMap = learndash_get_quiz_questions(self::QUIZ_ID);
        $this->assertIsArray($questionMap);
        $this->assertNotSame([], $questionMap);

        return array_map('intval', array_values($questionMap));
    }

    public function test_exercise_properties_are_keyed_by_pro_quiz_id(): void
    {
        wp_set_current_user($this->student());
        $proQuestionIds = $this->quizProQuestionIds();

        $response = $this->callEndpoint('get_questions_exercise_properties');

        $this->assertTrue($response['success']);
        $this->assertIsArray($response['data']);
        $this->assertSame(
            $proQuestionIds,
            array_keys($response['data']),
            'Every quiz question must be keyed by its ProQuiz question ID.'
        );

        foreach ($response['data'] as $properties) {
            $this->assertIsArray($properties);
            foreach (['is_time', 'min', 'max', 'exercise_type'] as $key) {
                $this->assertArrayHasKey($key, $properties);
            }
        }
    }

    public function test_is_time_map_is_fresh_and_pro_quiz_keyed(): void
    {
        wp_set_current_user($this->student());
        $proQuestionIds = $this->quizProQuestionIds();

        $response = $this->callEndpoint('get_questions_is_time');

        $this->assertTrue($response['success']);
        $this->assertIsArray($response['data']);
        $this->assertSame($proQuestionIds, array_keys($response['data']));

        foreach ($response['data'] as $properties) {
            $this->assertSame(['is_time'], array_keys($properties));
            $this->assertIsBool($properties['is_time']);
        }
    }
}
