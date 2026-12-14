<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Expression_Evaluator;
use CourseCustomizer\ASTCC_Quiz_Handler;
use CourseCustomizer\ASTCC_Utilities;
use Mockery;

/**
 * ASTCC-BUG-006: question-to-exercise mapping, cache domains, and null safety.
 */
final class QuizHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('add_shortcode')->justReturn(null);
    }

    private function handler(ASTCC_Database_Manager $databaseManager): ASTCC_Quiz_Handler
    {
        return new ASTCC_Quiz_Handler(
            new ASTCC_Utilities(),
            $databaseManager,
            new ASTCC_Expression_Evaluator($databaseManager)
        );
    }

    /** @return array<string, mixed> */
    private function exercise(string $name, string $type = 'COUNT'): array
    {
        return [
            'exercise_id' => abs(crc32($name)),
            'exercise_name' => $name,
            'is_time' => $type === 'TIME' ? '1' : '0',
            'min' => '1',
            'max' => '100',
            'exercise_type' => $type,
            'exercise_description' => '',
        ];
    }

    public function test_question_without_variables_has_no_mapped_exercise(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->with(101)
            ->andReturn(['id' => 101, 'question' => 'Plain question without metrics']);

        $handler = $this->handler($databaseManager);

        $this->assertSame([], $handler->exercises_from_question_id(101));
        $this->assertNull($handler->exercise_from_question_id(101));
        $this->assertFalse($handler->is_time_question_from_question_id(101));
    }

    public function test_unknown_variable_is_skipped(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->with(102)
            ->andReturn(['id' => 102, 'question' => '[eval formula="$missing + 1"]']);
        $databaseManager->shouldReceive('get_exercise_by_name')
            ->once()
            ->with('missing')
            ->andReturnNull();

        $handler = $this->handler($databaseManager);

        $this->assertSame([], $handler->exercises_from_question_id(102));
        $this->assertNull($handler->exercise_from_question_id(102));
    }

    public function test_single_variable_shortcode_maps_its_exercise(): void
    {
        $pushups = $this->exercise('pushups');
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->andReturn([
                'id' => 103,
                'question' => 'How many? [eval formula="$pushups * 2"]',
            ]);
        $databaseManager->shouldReceive('get_exercise_by_name')
            ->once()
            ->with('pushups')
            ->andReturn($pushups);

        $handler = $this->handler($databaseManager);

        $this->assertSame([$pushups], $handler->exercises_from_question_id(103));
        $this->assertSame($pushups, $handler->exercise_from_question_id(103));
    }

    public function test_all_variables_across_both_expression_forms_are_kept_in_order(): void
    {
        $pullups = $this->exercise('pullups');
        $pushups = $this->exercise('pushups');
        $situps = $this->exercise('situps', 'TIME');
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->andReturn([
                'id' => 104,
                'question' => '%% $pullups %% then [eval formula="$pushups + $pullups"] then %% $situps %%',
            ]);
        $exercises = [
            'pullups' => $pullups,
            'pushups' => $pushups,
            'situps' => $situps,
        ];
        $databaseManager->shouldReceive('get_exercise_by_name')
            ->times(3)
            ->andReturnUsing(static fn(string $name): ?array => $exercises[$name] ?? null);

        $handler = $this->handler($databaseManager);

        $this->assertSame(
            [$pullups, $pushups, $situps],
            $handler->exercises_from_question_id(104)
        );
        // Save validation still gets the first mapped exercise only.
        $this->assertSame($pullups, $handler->exercise_from_question_id(104));
        $this->assertFalse($handler->is_time_question_from_question_id(104));
    }

    public function test_pro_id_and_post_id_caches_do_not_collide(): void
    {
        $proExercise = $this->exercise('pro_metric');
        $postExercise = $this->exercise('post_metric', 'TIME');
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->with(42)
            ->andReturn(['id' => 42, 'question' => '[eval formula="$pro_metric"]']);
        $databaseManager->shouldReceive('get_post')
            ->once()
            ->with(42)
            ->andReturn(['ID' => 42, 'post_content' => '%% $post_metric %%']);
        $databaseManager->shouldReceive('get_exercise_by_name')
            ->once()
            ->with('pro_metric')
            ->andReturn($proExercise);
        $databaseManager->shouldReceive('get_exercise_by_name')
            ->once()
            ->with('post_metric')
            ->andReturn($postExercise);

        $handler = $this->handler($databaseManager);

        $this->assertSame($postExercise, $handler->exercise_from_question_post(42));
        $this->assertSame($proExercise, $handler->exercise_from_question_id(42));
        // Repeated reads come from their own cache domain.
        $this->assertSame($postExercise, $handler->exercise_from_question_post(42));
        $this->assertSame($proExercise, $handler->exercise_from_question_id(42));
        $this->assertTrue($handler->is_time_question(42));
        $this->assertFalse($handler->is_time_question_from_question_id(42));
    }

    public function test_missing_question_and_post_are_null_safe(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_question_from_id')
            ->once()
            ->with(55)
            ->andReturnNull();
        $databaseManager->shouldReceive('get_post')
            ->once()
            ->with(56)
            ->andReturnNull();

        $handler = $this->handler($databaseManager);

        $this->assertSame([], $handler->exercises_from_question_id(55));
        $this->assertNull($handler->exercise_from_question_id(55));
        $this->assertFalse($handler->is_time_question_from_question_id(55));
        $this->assertSame([], $handler->exercises_from_question_id(55));

        $this->assertNull($handler->exercise_from_question_post(56));
        $this->assertFalse($handler->is_time_question(56));
        $this->assertNull($handler->exercise_from_question_post(56));
    }

    public function test_null_ids_are_null_safe(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $handler = $this->handler($databaseManager);

        $this->assertFalse($handler->is_time_question(null));
        $this->assertFalse($handler->is_time_question_from_question_id(null));
        $this->assertNull($handler->exercise_from_question_id(null));
        $this->assertNull($handler->exercise_from_question_post(null));
        $this->assertSame([], $handler->exercises_from_question_id(null));
    }

    public function test_user_can_submit_quiz_allows_secondary_shared_step_course(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $handler = $this->handler($databaseManager);
        $quiz = (object) ['ID' => 1366, 'post_type' => 'sfwd-quiz'];

        \Brain\Monkey\Functions\when('learndash_get_courses_for_step')->alias(
            static fn (int $stepId, bool $flat = false): array =>
                $stepId === 1366 && $flat ? [2988 => 'Primary', 1504 => 'Secondary'] : []
        );
        \Brain\Monkey\Functions\when('sfwd_lms_has_access')->alias(
            static fn (int $postId, int $userId): bool => $postId === 1504 && $userId === 42
        );
        \Brain\Monkey\Functions\when('learndash_lesson_progression_enabled')->justReturn(true);
        \Brain\Monkey\Functions\when('learndash_is_quiz_accessable')->alias(
            static fn (int $userId, object $post, bool $returnIncomplete, int $courseId): int =>
                ($userId === 42 && $post->ID === 1366 && $courseId === 1504) ? 1 : 0
        );

        $this->assertTrue($handler->user_can_submit_quiz(42, $quiz));
        $this->assertFalse($handler->user_can_submit_quiz(99, $quiz));
    }

    public function test_user_can_submit_quiz_honors_free_form_vs_linear_progression(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $handler = $this->handler($databaseManager);
        $quiz = (object) ['ID' => 3044, 'post_type' => 'sfwd-quiz'];

        \Brain\Monkey\Functions\when('learndash_get_courses_for_step')->justReturn([
            2979 => 'Free Course',
            5000 => 'Linear Course',
        ]);
        \Brain\Monkey\Functions\when('sfwd_lms_has_access')->alias(
            static fn (int $courseId, int $userId): bool =>
                ($userId === 10 && $courseId === 2979) || ($userId === 20 && $courseId === 5000)
        );
        \Brain\Monkey\Functions\when('learndash_lesson_progression_enabled')->alias(
            static fn (int $courseId): bool => $courseId === 5000
        );
        \Brain\Monkey\Functions\when('learndash_is_quiz_accessable')->justReturn(0);

        // Free-form course allows submission even when learndash_is_quiz_accessable returns 0.
        $this->assertTrue($handler->user_can_submit_quiz(10, $quiz));
        // Linear course denies submission when learndash_is_quiz_accessable returns 0.
        $this->assertFalse($handler->user_can_submit_quiz(20, $quiz));
    }

    public function test_user_can_submit_quiz_supports_standalone_quiz(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $handler = $this->handler($databaseManager);
        $quiz = (object) ['ID' => 777, 'post_type' => 'sfwd-quiz'];

        \Brain\Monkey\Functions\when('learndash_get_courses_for_step')->justReturn([]);
        \Brain\Monkey\Functions\when('learndash_get_course_id')->justReturn(0);
        \Brain\Monkey\Functions\when('sfwd_lms_has_access')->alias(
            static fn (int $postId, int $userId): bool => $postId === 777 && $userId === 5
        );
        \Brain\Monkey\Functions\when('learndash_is_quiz_accessable')->alias(
            static fn (int $userId, object $post, bool $returnIncomplete, int $courseId): int =>
                ($userId === 5 && $post->ID === 777 && $courseId === 0) ? 1 : 0
        );

        $this->assertTrue($handler->user_can_submit_quiz(5, $quiz));
        $this->assertFalse($handler->user_can_submit_quiz(6, $quiz));
    }
}
