<?php

/**
 * Plugin Name: Course Customizer
 * Description: Adds custom database tables for storing additional data and custom filters to inject user result data into courses.
 * Version: 0.4.1-rc1
 * Requires at least: 7.2
 * Requires PHP: 8.3
 * License: AGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Author: AST
 */

define("COURSE_CUSTOMIZER_VERSION", "0.4.1-rc1");

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}

require_once __DIR__ . "/includes/class-astcc-database-manager.php";
require_once __DIR__ . "/includes/class-astcc-uninstaller.php";
require_once __DIR__ . "/includes/class-astcc-utilities.php";
require_once __DIR__ . "/includes/class-astcc-quiz-handler.php";
require_once __DIR__ . "/includes/class-astcc-expression-evaluator.php";
require_once __DIR__ . "/includes/class-astcc-admin.php";
require_once __DIR__ . "/includes/class-astcc-data-visualization.php";
require_once __DIR__ . "/includes/class-astcc-shortcodes.php";
require_once __DIR__ . "/includes/class-astcc-reports.php";

class Course_Customizer
{
    private const ACTIVATION_NOTICE_TRANSIENT = "astcc_activation_notice";

    private static $instance = null;
    public $database_manager;
    public $quiz_handler;
    public $report_maker;
    public $utilities;
    public $expression_evaluator;
    public $admin;
    public $data_visualization;
    public $quiz_completion_redirect_url;
    public $shortcode_manager;

    private function __construct()
    {
        $this->database_manager = new \CourseCustomizer\ASTCC_Database_Manager();
        $this->utilities = new \CourseCustomizer\ASTCC_Utilities();
        $this->expression_evaluator = new \CourseCustomizer\ASTCC_Expression_Evaluator(
            $this->database_manager
        );
        $this->quiz_handler = new \CourseCustomizer\ASTCC_Quiz_Handler(
            $this->utilities,
            $this->database_manager,
            $this->expression_evaluator
        );
        $this->admin = new \CourseCustomizer\ASTCC_Admin(
            $this->database_manager
        );
        $this->admin->init_ajax_handlers();
        $this->admin->register_ajax_handlers();
        $this->data_visualization = new \CourseCustomizer\ASTCC_Data_Visualization(
            $this->database_manager
        );
        $this->shortcode_manager = new \CourseCustomizer\ASTCC_Shotcodes(
            $this->database_manager
        );
        $this->report_maker = new \CourseCustomizer\ASTCC_Reports(
            $this->database_manager
        );

        $this->init_hooks();
    }

    /**
     * Get the singleton instance of the class.
     *
     * @return Course_Customizer The singleton instance.
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function init_hooks()
    {

        register_activation_hook(__FILE__, [
            $this->database_manager,
            "install_or_upgrade_schema",
        ]);
        register_activation_hook(__FILE__, [
            $this,
            "queue_activation_notice",
        ]);
        add_action("plugins_loaded", [
            $this->database_manager,
            "maybe_upgrade_schema",
        ]);
        $priority = PHP_INT_MAX;

        add_action("admin_notices", [$this, "activation_notice"]);

        add_filter(
            "learndash_content",
            [$this->expression_evaluator, "eval_on_page_expressions"],
            $priority,
            1
        );
        add_filter(
            "elementor/frontend/the_content",
            [$this->expression_evaluator, "eval_on_page_expressions"],
            $priority,
            1
        );
        add_action("admin_menu", [$this->admin, "add_plugin_admin_menu"]);
        add_action("wp_enqueue_scripts", [
            $this,
            "enqueue_answer_checker_script",
        ]);

        add_action("wp_enqueue_scripts", [
            $this,
            "enqueue_course_page_script",
        ]);
        add_action('wp_enqueue_scripts', [$this, 'course_page_style']);
        add_action(
            "template_redirect",
            [$this->shortcode_manager, "enforce_required_quiz_access"],
            1
        );
        add_action("wp_ajax_ajax_validate_quiz_answers", [
            $this,
            "ajax_validate_quiz_answers",
        ]);
        add_action("wp_ajax_save_quiz_results", [$this, "save_quiz_results"]);
        add_action("astcc_delete_submission_lock", [$this, "delete_submission_lock"]);

        add_action("wp_ajax_get_db_variables", [$this, "get_db_variables"]);

        add_action("wp_ajax_get_questions_is_time", [
            $this,
            "get_questions_is_time",
        ]);

        add_action("wp_ajax_get_questions_exercise_properties", [
            $this,
            "get_questions_exercise_properties",
        ]);
    }

    public function enqueue_answer_checker_script()
    {
        $script_handle = "answer-checker-and-save";
        $script_filename = "answer-checker-and-save.js";
        $post_type = get_post_type();
        // Create an array of our target post types
        $quiz_related_types = array(
            'sfwd-quiz',
            'sfwd-question',
            'sfwd-essays'
        );

        if (!in_array($post_type, $quiz_related_types)) return;
        static $script_enqueued = false;
        if ($script_enqueued) {
            return;
        }
        wp_enqueue_script(
            $script_handle,
            plugin_dir_url(__FILE__) . "js/{$script_filename}",
            ["jquery"],
            filemtime(plugin_dir_path(__FILE__) . "js/answer-checker-and-save.js"),
            true
        );

        wp_localize_script($script_handle, "myAjax", [
            "ajaxurl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("my_ajax_nonce"),
        ]);
        $script_enqueued = true;
    }
    public function enqueue_course_page_script()
    {
        $script_handle = "course-page-script";
        $script_filename = "course-page-script.js";
        $script_dir = "includes/js/";
        $post_type = get_post_type();
        // Create an array of our target post types
        $quiz_related_types = array(
            'sfwd-lessons',
            'sfwd-topic',
        );

        if (!in_array($post_type, $quiz_related_types)) return;
        static $script_enqueued = false;
        if ($script_enqueued) {
            return;
        }
        wp_enqueue_script(
            $script_handle,
            plugin_dir_url(__FILE__) . "{$script_dir}{$script_filename}",
            ["jquery"],
            filemtime(plugin_dir_path(__FILE__) . "{$script_dir}{$script_filename}"),
            true
        );

        wp_localize_script($script_handle, "myAjax", [
            "ajaxurl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("my_ajax_nonce"),
        ]);
        $script_enqueued = true;
    }
    public function course_page_style()
    {
        $post_type = get_post_type();
        if ($post_type != "sfwd-courses") {
            return;
        }
        static $style_enqueued = false;
        if ($style_enqueued) return;
        $style_handle = "course-style";
        $style_filename = "course-style.css";
        wp_enqueue_style($style_handle, plugins_url("includes/css/{$style_filename}", __FILE__), filemtime(plugin_dir_path(__FILE__) . "includes/css/{$style_filename}"));
        $style_enqueued = true;
    }

    /**
     * Store the one-time activation notice state.
     *
     * @return void
     */
    public function queue_activation_notice()
    {
        set_transient(self::ACTIVATION_NOTICE_TRANSIENT, 1, HOUR_IN_SECONDS);
    }

    public function activation_notice()
    {
        if (!get_transient(self::ACTIVATION_NOTICE_TRANSIENT)) {
            return;
        }
        // Consume the state so the notice never becomes permanent.
        delete_transient(self::ACTIVATION_NOTICE_TRANSIENT);

        // Add a unique ID to the notice div for targeting with JavaScript
        echo '<div id="course-customizer-notice" class="notice notice-success is-dismissible"><p>Course Customizer plugin activated!</p></div>';

        // Add inline JavaScript to handle the auto-dismiss
        echo '<script type="text/javascript">
        document.addEventListener("DOMContentLoaded", function() {
            setTimeout(function() {
                var notice = document.getElementById("course-customizer-notice");
                if (notice) {
                    // Add fade-out effect
                    notice.style.transition = "opacity 0.5s ease-in-out";
                    notice.style.opacity = "0";
                    
                    // Remove element after fade completes
                    setTimeout(function() {
                        notice.remove();
                    }, 500);
                }
            }, 5000); // 5000 milliseconds = 5 seconds
        });
    </script>';
    }

    /**
     * Validate quiz answers via AJAX.
     *
     * @return void
     */
    public function ajax_validate_quiz_answers()
    {
        check_ajax_referer("my_ajax_nonce", "nonce");
        if(!current_user_can('read')){
          wp_die("unautherized");
        }
        if (!isset($_POST["userAnswer"]) || !isset($_POST["question_id"])) {
            wp_send_json_error(["message" => "Missing required parameters"]);
            wp_die();
        }

        $user_answer = sanitize_text_field($_POST["userAnswer"]);
        $question_id = intval($_POST["question_id"]);

        if (!$question_id) {
            wp_send_json_error(["message" => "Invalid question ID"]);
            wp_die();
        }

        $exercise = $this->quiz_handler->exercise_from_question_id($question_id);
        if ($exercise === null) {
            wp_send_json_error(['message' => 'Invalid question ID'], 400);
        }
        $validated = $this->utilities->validate_result_for_exercise($user_answer, $exercise);
        $is_valid = $validated['success'];

        wp_send_json_success(["is_valid" => $is_valid]);
        wp_die();
    }

    /**
     * Save quiz results via AJAX.
     *
     * @return void
     */
    public function save_quiz_results()
    {
        check_ajax_referer("my_ajax_nonce", "nonce");

        $user_id = get_current_user_id();
        if (!$user_id || !current_user_can('read')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        if (headers_sent()) {
            wp_send_json_error(['message' => 'Headers already sent'], 500);
        }
        if (!isset($_POST['quizData'], $_POST['quiz_id'], $_POST['submission_id']) ||
            !is_string($_POST['quizData']) || !is_string($_POST['submission_id'])) {
            wp_send_json_error(['message' => 'Missing or invalid quiz data'], 400);
        }

        $quiz_id = intval($_POST['quiz_id']);
        $submission_id = sanitize_text_field($_POST['submission_id']);
        $quiz = get_post($quiz_id);
        if ($quiz_id < 1 || !$quiz || $quiz->post_type !== 'sfwd-quiz' ||
            !preg_match('/^[A-Za-z0-9_-]{16,100}$/', $submission_id)) {
            wp_send_json_error(['message' => 'Invalid quiz or submission ID'], 400);
        }
        if (!function_exists('sfwd_lms_has_access') ||
            !sfwd_lms_has_access($quiz_id, $user_id) ||
            !function_exists('learndash_is_quiz_accessable') ||
            !learndash_is_quiz_accessable($user_id, $quiz)) {
            wp_send_json_error(['message' => 'Quiz access denied'], 403);
        }

        try {
            $quiz_data = json_decode(
                stripslashes($_POST['quizData']),
                true,
                32,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $error) {
            wp_send_json_error(['message' => 'Invalid JSON data received'], 400);
        }
        if (!is_array($quiz_data) || $quiz_data === [] || array_is_list($quiz_data)) {
            wp_send_json_error(['message' => 'Quiz data must be a non-empty answer map'], 400);
        }

        $question_map = (array) $this->database_manager->get_questions_ids_from_quiz_id($quiz_id);
        $allowed_question_ids = array_map('intval', array_values($question_map));
        $results = [];
        $current_time = $this->utilities->current_date_time();

        foreach ($quiz_data as $question_id => $answer) {
            $question_id = intval($question_id);
            if ($question_id < 1 || !in_array($question_id, $allowed_question_ids, true)) {
                wp_send_json_error(['message' => "Invalid question ID: {$question_id}"], 400);
            }

            $exercise = $this->quiz_handler->exercise_from_question_id($question_id);
            if ($exercise === null) {
                wp_send_json_error(['message' => "Invalid question ID: {$question_id}"], 400);
            }

            $validated = $this->utilities->validate_result_for_exercise($answer, $exercise);
            if (!$validated['success']) {
                wp_send_json_error([
                    'message' => $validated['message'],
                    'question_id' => $question_id,
                ], 400);
            }

            $results[] = [
                'user_id' => $user_id,
                'exercise_id' => intval($exercise['exercise_id']),
                'result' => $validated['value'],
                'is_metric' => 1,
                'result_date' => $current_time,
            ];
        }

        $lock_name = $this->submission_lock_name($user_id, $quiz_id, $submission_id);
        $lock_value = ['status' => 'processing', 'time' => time()];
        if (!add_option($lock_name, $lock_value, '', false)) {
            $existing_lock = get_option($lock_name);
            if (is_array($existing_lock) && ($existing_lock['status'] ?? '') === 'complete') {
                wp_send_json_success([
                    'message' => 'Submission already saved',
                    'duplicate' => true,
                    'redirect_url' => null,
                ]);
            }

            wp_send_json_error(['message' => 'Submission is still in progress'], 409);
        }

        $inserted = $this->database_manager->insert_results_into_wp_results_table($results);
        if (!$inserted) {
            delete_option($lock_name);
            wp_send_json_error(['message' => 'Error saving quiz results'], 500);
        }

        update_option($lock_name, ['status' => 'complete', 'time' => time()], false);
        if (!wp_next_scheduled('astcc_delete_submission_lock', [$lock_name])) {
            wp_schedule_single_event(time() + DAY_IN_SECONDS, 'astcc_delete_submission_lock', [$lock_name]);
        }

        $redirect_url = get_option('quiz_completion_redirect_' . $user_id);
        delete_option('quiz_completion_redirect_' . $user_id);
        $safe_redirect_url = $redirect_url && wp_validate_redirect($redirect_url, false)
            ? wp_validate_redirect($redirect_url, home_url())
            : null;

        wp_send_json_success([
            'message' => 'Quiz results saved successfully',
            'duplicate' => false,
            'redirect_url' => $safe_redirect_url,
        ]);
    }

    private function submission_lock_name(int $user_id, int $quiz_id, string $submission_id): string
    {
        return 'astcc_submission_' . hash('sha256', "{$user_id}|{$quiz_id}|{$submission_id}");
    }

    public function delete_submission_lock(string $lock_name): void
    {
        if (str_starts_with($lock_name, 'astcc_submission_')) {
            delete_option($lock_name);
        }
    }

    /**
     * Get database variables via AJAX.
     *
     * @return void
     */
    public function get_db_variables(): void
    {
        check_ajax_referer("my_ajax_nonce", "nonce");

        if(!current_user_can('read')){
          wp_die("unautherized");
        }
        $exercises = $this->database_manager->get_all_exercises();
        $db_variables = [];

        foreach ($exercises as $exercise) {
            $db_variables[$exercise["exercise_name"]] = [
                "exercise_id" => $exercise["exercise_id"],
                "is_time" => $exercise["is_time"],
                "min" => $exercise["min"],
                "max" => $exercise["max"],
                "exercise_type" => $exercise["exercise_type"]
            ];
        }

        wp_send_json_success($db_variables);
    }

    /**
     * Get questions is_time property via AJAX.
     *
     * @return void
     */
    public function get_questions_is_time(): void
    {
        check_ajax_referer("my_ajax_nonce", "nonce");

        if(!current_user_can('read')){
          wp_die("unautherized");
        }
        if (!isset($_POST["quiz_id"])) {
            wp_send_json_error("The quiz ID is missing or null");
            return;
        }

        $quiz_id = intval($_POST["quiz_id"]);
        $questions_ids = $this->database_manager->get_questions_ids_from_quiz_id(
            $quiz_id
        );
        $response = [];

        foreach ((array) $questions_ids as $question_id) {
            $question_id = intval($question_id);
            if ($question_id < 1) {
                continue;
            }
            $response[$question_id] = [
                "is_time" => $this->quiz_handler->is_time_question_from_question_id(
                    $question_id
                ),
            ];
        }

        wp_send_json_success($response);
    }

    /**
     * Get questions exercise properties from the db, is_time, min, and max via AJAX.
     *
     * @return void
     */
    public function get_questions_exercise_properties(): void
    {
        check_ajax_referer("my_ajax_nonce", "nonce");

        if(!current_user_can('read')){
          wp_die("unautherized");
        }
        if (!isset($_POST["quiz_id"])) {
            wp_send_json_error("The quiz ID is missing or null");
            return;
        }

        $quiz_id = intval($_POST["quiz_id"]);

        $questions_ids = $this->database_manager->get_questions_ids_from_quiz_id(
            $quiz_id
        );
        $response = [];

        foreach ((array) $questions_ids as $question_id) {
            $question_id = intval($question_id);
            if ($question_id < 1) {
                continue;
            }
            $question_exercise = $this->quiz_handler->exercise_from_question_id(
                $question_id
            );
            $response[$question_id] = [
                "is_time" => $question_exercise["is_time"] ?? 0,
                "min" => $question_exercise["min"] ?? null,
                "max" => $question_exercise["max"] ?? null,
                "exercise_type" =>
                    $question_exercise["exercise_type"] ?? null,
            ];
        }

        wp_send_json_success($response);
    }
}

/**
 * Initialize the Course_Customizer plugin.
 *
 * @return Course_Customizer The singleton instance of the Course_Customizer class.
 */
function course_customizer(): Course_Customizer
{
    return Course_Customizer::get_instance();
}

course_customizer();
