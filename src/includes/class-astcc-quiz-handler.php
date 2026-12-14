<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}

use CourseCustomizer\ASTCC_Utilities;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Expression_Evaluator;

class ASTCC_Quiz_Handler
{
    private ASTCC_Utilities $utilities;
    private ASTCC_Expression_Evaluator $expression_evaluator;
    private ASTCC_Database_Manager $database_manager;
    /** @var array<int, list<array>> Exercises cached by ProQuiz question ID. */
    private array $exercise_cache_from_question_id = [];
    /** @var array<int, array|null> Exercise cached by WordPress question post ID. */
    private array $exercise_cache_from_post_id = [];
    private array $post_cache = [];
    private array $question_cache = [];

    /**
     * Constructor for ASTCC_Quiz_Handler
     *
     * @param ASTCC_Utilities|null $utilities
     * @param ASTCC_Database_Manager|null $database_manager
     * @param ASTCC_Expression_Evaluator|null $expression_evaluator
     */
    public function __construct(
        ?ASTCC_Utilities $utilities = null,
        ?ASTCC_Database_Manager $database_manager = null,
        ?ASTCC_Expression_Evaluator $expression_evaluator = null
    ) {
        $this->utilities = $utilities ?? new ASTCC_Utilities();
        $this->database_manager =
            $database_manager ?? new ASTCC_Database_Manager();
        $this->expression_evaluator =
            $expression_evaluator ?? new ASTCC_Expression_Evaluator();
    }

    /**
     * Check if a question is a time question by WordPress question post ID.
     *
     * @param int $question_post_id
     * @return bool
     */
    public function is_time_question($question_post_id)
    {
        $exercise = $this->exercise_from_question_post($question_post_id);
        return $exercise !== null &&
            ($exercise["exercise_type"] ?? null) === "TIME";
    }

    /**
     * Check if a question is a time question by ProQuiz question ID.
     *
     * @param int $question_id
     * @return bool
     */
    public function is_time_question_from_question_id($question_id)
    {
        $exercise = $this->exercise_from_question_id($question_id);
        return $exercise !== null &&
            ($exercise["exercise_type"] ?? null) === "TIME";
    }

    /**
     * Get every exercise mapped by a ProQuiz question ID.
     *
     * All expressions in the question text are scanned, in source order, across
     * both supported forms: `[eval formula="..."]` and `%% ... %%`. Variables are
     * de-duplicated and unknown exercises are skipped, so an unmapped question
     * returns an empty array.
     *
     * @param int $question_id ProQuiz question ID (`learndash_pro_quiz_question.id`).
     * @return list<array> Exercises in expression order.
     */
    public function exercises_from_question_id($question_id): array
    {
        $question_id = (int) $question_id;
        if ($question_id < 1) {
            return [];
        }
        if (
            array_key_exists(
                $question_id,
                $this->exercise_cache_from_question_id
            )
        ) {
            return $this->exercise_cache_from_question_id[$question_id];
        }

        $question = $this->get_question($question_id);
        $question_text =
            $question !== null && isset($question["question"]) &&
            is_string($question["question"])
                ? $question["question"]
                : "";

        $exercises = $this->exercises_from_text($question_text);
        $this->exercise_cache_from_question_id[$question_id] = $exercises;

        return $exercises;
    }

    /**
     * Get the first exercise mapped by a ProQuiz question ID.
     *
     * Save validation uses one exercise per answer, so this returns the first
     * mapped exercise. Multi-variable questions are exposed through
     * exercises_from_question_id(); the rest are not used for validation.
     *
     * @param int $question_id ProQuiz question ID (`learndash_pro_quiz_question.id`).
     * @return array|null
     */
    public function exercise_from_question_id($question_id)
    {
        $exercises = $this->exercises_from_question_id($question_id);
        return $exercises[0] ?? null;
    }

    /**
     * Get the first exercise mapped by a WordPress question post ID.
     *
     * @param int $question_post_id
     * @return array|null
     */
    public function exercise_from_question_post($question_post_id)
    {
        $question_post_id = (int) $question_post_id;
        if ($question_post_id < 1) {
            return null;
        }
        if (array_key_exists($question_post_id, $this->exercise_cache_from_post_id)) {
            return $this->exercise_cache_from_post_id[$question_post_id];
        }

        $question_post = $this->get_post($question_post_id);
        $question_post_content =
            $question_post !== null && isset($question_post["post_content"]) &&
            is_string($question_post["post_content"])
                ? $question_post["post_content"]
                : "";

        $exercises = $this->exercises_from_text($question_post_content);
        $exercise = $exercises[0] ?? null;
        $this->exercise_cache_from_post_id[$question_post_id] = $exercise;

        return $exercise;
    }

    /**
     * Map all variables in a text block to exercises.
     *
     * @param string $text Question text.
     * @return list<array>
     */
    private function exercises_from_text(string $text): array
    {
        $exercises = [];
        $seen_variables = [];

        foreach ($this->extract_expressions($text) as $expression) {
            $decoded_expression = html_entity_decode(
                trim($expression),
                ENT_QUOTES,
                "UTF-8"
            );
            $variables = $this->expression_evaluator->extract_variables(
                $decoded_expression
            );

            foreach ($variables as $variable) {
                $variable = preg_replace('/_dbtype$/', "", (string) $variable);
                if ($variable === "" || isset($seen_variables[$variable])) {
                    continue;
                }
                $seen_variables[$variable] = true;

                $exercise = $this->database_manager->get_exercise_by_name(
                    $variable
                );
                if (is_array($exercise)) {
                    $exercises[] = $exercise;
                }
            }
        }

        return $exercises;
    }

    /**
     * Extract expressions from both supported shortcode and percent forms.
     *
     * Results keep source order because a question can contain more than one
     * expression of either form.
     *
     * @param string $text Question text.
     * @return list<string>
     */
    private function extract_expressions(string $text): array
    {
        if ($text === "") {
            return [];
        }

        $matches = [];
        if (
            preg_match_all(
                '/(\[eval formula=(["\'`])(.*?)\2\])/s',
                $text,
                $shortcodes,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE
            )
        ) {
            foreach ($shortcodes as $shortcode) {
                $matches[] = [
                    "offset" => $shortcode[0][1],
                    "expression" => $shortcode[3][0],
                ];
            }
        }
        if (
            preg_match_all(
                '/(%%\s*(.*?)\s*%%)/s',
                $text,
                $percent_forms,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE
            )
        ) {
            foreach ($percent_forms as $percent_form) {
                $matches[] = [
                    "offset" => $percent_form[0][1],
                    "expression" => $percent_form[2][0],
                ];
            }
        }

        usort(
            $matches,
            static fn(array $left, array $right): int =>
                $left["offset"] <=> $right["offset"]
        );

        return array_column($matches, "expression");
    }

    /**
     * Check whether a user is authorized to submit results for a quiz.
     *
     * Supports LearnDash shared course steps by authorizing when the user has
     * access through any course that owns the quiz, and mirrors LearnDash's
     * progression gate by only enforcing learndash_is_quiz_accessable() when
     * linear lesson progression is enabled for that course.
     *
     * @param int    $user_id WordPress user ID.
     * @param object $quiz    Quiz post object with an ID property.
     * @return bool
     */
    public function user_can_submit_quiz(int $user_id, object $quiz): bool
    {
        $quiz_id = isset($quiz->ID) ? (int) $quiz->ID : 0;
        if (
            $user_id < 1 ||
            $quiz_id < 1 ||
            !function_exists("sfwd_lms_has_access") ||
            !function_exists("learndash_is_quiz_accessable")
        ) {
            return false;
        }

        $course_ids = $this->quiz_course_ids($quiz_id);
        if ($course_ids === []) {
            return (bool) sfwd_lms_has_access($quiz_id, $user_id) &&
                (bool) learndash_is_quiz_accessable($user_id, $quiz, false, 0);
        }

        foreach ($course_ids as $course_id) {
            if (!sfwd_lms_has_access($course_id, $user_id)) {
                continue;
            }

            $progression_enabled = function_exists(
                "learndash_lesson_progression_enabled"
            )
                ? (bool) learndash_lesson_progression_enabled($course_id)
                : true;

            if (
                !$progression_enabled ||
                (bool) learndash_is_quiz_accessable(
                    $user_id,
                    $quiz,
                    false,
                    $course_id
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve all LearnDash course IDs associated with a quiz.
     *
     * @param int $quiz_id Quiz post ID.
     * @return list<int> Unique positive course IDs.
     */
    private function quiz_course_ids(int $quiz_id): array
    {
        $course_ids = [];

        if (function_exists("learndash_get_courses_for_step")) {
            $courses = learndash_get_courses_for_step($quiz_id, true);
            if (is_array($courses)) {
                foreach (array_keys($courses) as $course_id) {
                    $course_id = (int) $course_id;
                    if ($course_id > 0) {
                        $course_ids[$course_id] = $course_id;
                    }
                }
            }
        }

        if ($course_ids === [] && function_exists("learndash_get_course_id")) {
            $primary_course_id = (int) learndash_get_course_id($quiz_id);
            if ($primary_course_id > 0) {
                $course_ids[$primary_course_id] = $primary_course_id;
            }
        }

        return array_values($course_ids);
    }

    /**
     * Get post by ID
     *
     * @param int $post_id
     * @return array|null
     */
    private function get_post($post_id)
    {
        $post_id = (int) $post_id;
        if (!array_key_exists($post_id, $this->post_cache)) {
            $this->post_cache[$post_id] = $this->database_manager->get_post(
                $post_id
            );
        }
        return $this->post_cache[$post_id];
    }

    /**
     * Get ProQuiz question by ID.
     *
     * @param int $question_id ProQuiz question ID.
     * @return array|null
     */
    private function get_question($question_id)
    {
        $question_id = (int) $question_id;
        if (!array_key_exists($question_id, $this->question_cache)) {
            $this->question_cache[$question_id] =
                $this->database_manager->get_question_from_id($question_id);
        }
        return $this->question_cache[$question_id];
    }
}
