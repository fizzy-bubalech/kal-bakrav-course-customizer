<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}
use DateTime;
use DateTimeZone;

class ASTCC_Utilities
{
    /**
     * Checks if a quiz is a metric assessment.
     *
     * @param int $quiz_post_id The ID of the quiz post.
     * @return bool True if the quiz is a metric assessment, false otherwise.
     */
    public function is_quiz_metric_assessment($quiz_post_id)
    {
        global $wpdb;
        $query = $wpdb->prepare(
            "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d",
            $quiz_post_id
        );
        $post_title = $wpdb->get_var($query);
        $metric_assessment_hebrew = "אומדן מדדים";
        $metric_assessment_english = "metric assessment";

        if (
            $post_title !== null &&
            (strpos($post_title, $metric_assessment_hebrew) !== false ||
                strpos($post_title, $metric_assessment_english) !== false)
        ) {
            return true;
        }
        return false;
    }

    /**
     * Validates quiz answers.
     *
     * @param string $result_data The answer data to validate.
     * @param bool $is_time Whether the answer is a time value.
     * @return bool True if the answer is valid, false otherwise.
     */
    function validate_quiz_answers($result_data, $is_time)
    {
        $validated = $this->validate_result_for_exercise($result_data, [
            'exercise_type' => $is_time ? 'TIME' : 'COUNT',
            'min' => 0,
            'max' => $is_time ? PHP_INT_MAX : 9999,
        ]);

        return $validated['success'];
    }

    /**
     * Validate and normalize one answer against its exercise definition.
     *
     * @param mixed $result_data Raw client answer.
     * @param array $exercise Exercise type and inclusive bounds.
     * @return array{success: bool, value?: string|int, message?: string}
     */
    public function validate_result_for_exercise($result_data, array $exercise): array
    {
        if (!is_string($result_data) && !is_int($result_data)) {
            return ['success' => false, 'message' => 'Answer must be a scalar value.'];
        }

        $type = strtoupper((string) ($exercise['exercise_type'] ?? ''));
        $min = $this->integer_bound($exercise['min'] ?? null);
        $max = $this->integer_bound($exercise['max'] ?? null);
        if ($min === null || $max === null || $min > $max) {
            return ['success' => false, 'message' => 'Exercise bounds are invalid.'];
        }

        $answer = trim((string) $result_data);
        if ($type === 'COUNT') {
            if ($answer === '' || !ctype_digit($answer)) {
                return ['success' => false, 'message' => 'COUNT answers must be non-negative integers.'];
            }
            $value = $this->non_negative_integer($answer);
            if ($value === null) {
                return ['success' => false, 'message' => 'COUNT answer is too large.'];
            }
        } elseif ($type === 'TIME') {
            $value = $this->time_to_seconds($answer);
            if ($value === false) {
                return ['success' => false, 'message' => 'TIME answers must use MM:SS or HH:MM:SS.'];
            }
        } elseif ($type === 'TEXT') {
            $value = sanitize_text_field($answer);
            $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
            if ($length < $min || $length > $max) {
                return ['success' => false, 'message' => 'TEXT answer length is outside the exercise bounds.'];
            }

            return ['success' => true, 'value' => $value];
        } else {
            return ['success' => false, 'message' => 'Unknown exercise type.'];
        }

        if ($value < $min || $value > $max) {
            return ['success' => false, 'message' => 'Answer is outside the exercise bounds.'];
        }

        return ['success' => true, 'value' => $value];
    }

    private function integer_bound($value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (!is_string($value)) {
            return null;
        }

        return $this->non_negative_integer(trim($value));
    }

    private function non_negative_integer(string $value): ?int
    {
        if ($value === '' || !ctype_digit($value)) {
            return null;
        }

        $normalized = ltrim($value, '0');
        if ($normalized === '') {
            return 0;
        }

        $maximum = (string) PHP_INT_MAX;
        if (strlen($normalized) > strlen($maximum) ||
            (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)) {
            return null;
        }

        return (int) $normalized;
    }

    /**
     * Checks if quiz data is invalid.
     *
     * @param array $quiz_data The quiz data to check.
     * @return bool True if the quiz data is invalid, false otherwise.
     */
    public function is_quiz_data_invalid($quiz_data)
    {
        return isset($quiz_data["questions"]) == false ||
            is_array($quiz_data["questions"]) == false;
    }

    /**
     * Converts a time string to seconds.
     *
     * @param string $time_string The time string to convert.
     * @return int|bool The time in seconds, or false if the format is invalid.
     */
    public function time_to_seconds($time_string)
    {
        if (!is_string($time_string) && !is_int($time_string)) {
            return false;
        }

        $raw = trim((string) $time_string);
        $parts = explode(':', $raw);
        if (!in_array(count($parts), [2, 3], true)) {
            return false;
        }

        $values = [];
        foreach ($parts as $part) {
            if ($part === '' || !ctype_digit($part)) {
                return false;
            }
            $value = $this->non_negative_integer($part);
            if ($value === null) {
                return false;
            }
            $values[] = $value;
        }

        if (count($values) === 3) {
            [$hours, $minutes, $seconds] = $values;
            if ($minutes > 59 || $seconds > 59 || $hours > intdiv(PHP_INT_MAX - ($minutes * 60) - $seconds, 3600)) {
                return false;
            }

            return ($hours * 3600) + ($minutes * 60) + $seconds;
        }

        [$minutes, $seconds] = $values;
        if ($seconds > 59 || $minutes > intdiv(PHP_INT_MAX - $seconds, 60)) {
            return false;
        }

        return ($minutes * 60) + $seconds;
    }

    /**
     * Gets the current date and time in Jerusalem timezone.
     *
     * @return string The current date and time in 'Y-m-d H:i:s' format.
     */
    public function current_date_time()
    {
        $timezone = new DateTimeZone("Asia/Jerusalem");
        $jerusalemTime = new DateTime("now", $timezone);
        $dateTime = $jerusalemTime->format("Y-m-d H:i:s");
        return $dateTime;
    }

    /**
     * Gets the current time in Jerusalem timezone.
     *
     * @return string The current time in 'H:i:s' format.
     */
    public function current_time()
    {
        $timezone = new DateTimeZone("Asia/Jerusalem");
        $jerusalemTime = new DateTime("now", $timezone);
        $time = $jerusalemTime->format("H:i:s");
        return $time;
    }
}
