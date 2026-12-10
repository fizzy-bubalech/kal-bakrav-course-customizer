<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}

class ASTCC_Admin
{
    private $database_manager;

    /**
     * Constructor for the ASTCC_Admin class.
     *
     * @param ASTCC_Database_Manager|null $database_manager The database manager instance.
     */
    public function __construct(?ASTCC_Database_Manager $database_manager = null)
    {
        $this->database_manager =
            $database_manager ?? new ASTCC_Database_Manager();
    }

    /**
     * Adds the plugin admin menu and submenus.
     *
     * @return void
     */
    public function add_plugin_admin_menu()
    {
        add_menu_page(
            "Course Customizer Settings",
            "Course Customizer",
            "manage_options",
            "course-customizer-settings",
            [$this, "display_plugin_admin_page"],
            "dashicons-welcome-learn-more",
            100
        );

        add_submenu_page(
            "course-customizer-settings",
            "Manage Exercises",
            "Exercises",
            "manage_options",
            "course-customizer-exercises",
            [$this, "display_exercises_page"]
        );

        add_submenu_page(
            "course-customizer-settings",
            "View Results",
            "Results",
            "manage_options",
            "course-customizer-results",
            [$this, "display_results_page"]
        );

        add_submenu_page(
            "course-customizer-settings",
            "Generate Reports",
            "Reports",
            "manage_options",
            "course-customizer-reports",
            [$this, "display_reports_page"]
        );

    }

    /**
     * Displays the main plugin admin page.
     *
     * @return void
     */
    public function display_plugin_admin_page()
    {
        if (isset($_POST["astcc_save_uninstall_settings"])) {
            $this->save_uninstall_settings();
        }

        include_once plugin_dir_path(dirname(__FILE__)) .
            "admin/partials/course-customizer-admin-display.php";
    }

    /**
     * Persist the uninstall data-removal opt-in.
     *
     * @return void
     */
    private function save_uninstall_settings()
    {
        if (!isset($_POST["astcc_uninstall_nonce"]) ||
            !wp_verify_nonce($_POST["astcc_uninstall_nonce"], "astcc_uninstall_settings")) {
            wp_die("Security check failed");
        }

        if (!current_user_can("manage_options")) {
            wp_die("Unauthorized");
            return;
        }

        $delete_data = isset($_POST["astcc_uninstall_delete_data"]) &&
            $_POST["astcc_uninstall_delete_data"] === "1";

        update_option(
            ASTCC_Uninstaller::OPT_IN_OPTION,
            $delete_data ? "1" : "0",
            false
        );
    }

    public function display_reports_page()
    {

        $library_handle = "dual-listbox";
        $library_style_handle = "dual-listbox-css";
        $library_version = "2.0.0";
        $library_dir_path = "admin/vendor/dual-listbox/";
        wp_enqueue_script(
            $library_handle,
            plugins_url($library_dir_path . "dual-listbox.js", dirname(__FILE__)),
            array(),
            $library_version,
            true
        );
        wp_enqueue_style(
            $library_style_handle,
            plugins_url($library_dir_path . "dual-listbox.css", dirname(__FILE__)),
            array(),
            $library_version
        );

        $script_handle = "reports-page";
        $script_filename = "reports-page.js";
        $script_dir_path = "admin/js/";
        $script_path = plugin_dir_path(dirname(__FILE__)) . $script_dir_path . $script_filename;
        $script_version = file_exists($script_path) ? filemtime($script_path) : '1.0';
        wp_enqueue_script(
            $script_handle,
            plugins_url($script_dir_path . $script_filename, dirname(__FILE__)),
            array($library_handle),
            $script_version,
            true
        );

        // Add inline editing nonce and AJAX URL
        wp_localize_script($script_handle, 'reportsAdminObj', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('reports_nonce'),
            'strings' => array(
            )
        ));
        $exercises = $this->database_manager->get_all_exercises();
        include_once plugin_dir_path(dirname(__FILE__)) .
            "admin/partials/course-customizer-reports-display.php";
    }
    /**
     * Displays the exercises management page.
     *
     * @return void
     */
    public function display_exercises_page()
    {
        if (isset($_POST["add_exercise"])) {
            if (!isset($_POST['astcc_exercise_nonce']) ||
                !wp_verify_nonce($_POST['astcc_exercise_nonce'], 'nonce')) {
                wp_die('Security check failed');
            }

            if (!current_user_can("manage_options")) {
                wp_die('Unauthorized');
                return;
            }
            $exercise_name = sanitize_text_field($_POST["exercise_name"]);
            $min = isset($_POST["min"]) ? intval($_POST["min"]) : 0;
            $max = isset($_POST["max"]) ? intval($_POST["max"]) : 0;
            $exercise_type = sanitize_text_field($_POST['exercise_type']);
            // is_time is the legacy flag; exercise_type is authoritative.
            $is_time = $exercise_type === ExerciseTypes::TIME->value;
            $exercise_description = sanitize_text_field($_POST['description']);
            $this->database_manager->add_exercise($exercise_name, $is_time, $min, $max, $exercise_type, $exercise_description);
        } elseif (isset($_POST["delete_exercise"])) {

            if (!isset($_POST['astcc_exercise_nonce']) ||
                !wp_verify_nonce($_POST['astcc_exercise_nonce'], 'nonce')) {
                wp_die('Security check failed');
            }

            if (!current_user_can("manage_options")) {
                wp_die('Unauthorized');
                return;
            }
            $exercise_id = intval($_POST["exercise_id"]);
            $this->database_manager->delete_exercise($exercise_id);
        }

        $style_handle = "exercise-admin-style";
        $style_filename = "exercise-admin-style.css";
        $style_dir_path = "admin/css/";

        // Get the full server path to the CSS file
        $file_path = plugin_dir_path(dirname(__FILE__)) . $style_dir_path . $style_filename;

        // Get file modification time for version
        $version = file_exists($file_path) ? filemtime($file_path) : '1.0';

        wp_enqueue_style(
            $style_handle,
            plugins_url($style_dir_path . $style_filename, dirname(__FILE__)),
            array(),
            $version
        );

        $script_handle = "course-customizer-exercises";
        $script_filename = "course-customizer-exercises.js";
        $script_dir_path = "admin/js/";
        $script_path = plugin_dir_path(dirname(__FILE__)) . $script_dir_path . $script_filename;
        $script_version = file_exists($script_path) ? filemtime($script_path) : '1.0';
        wp_enqueue_script(
            $script_handle,
            plugins_url($script_dir_path . $script_filename, dirname(__FILE__)),
            array(), // Removed jQuery dependency
            $script_version,
            true
        );

        // Add inline editing nonce and AJAX URL
        wp_localize_script($script_handle, 'exerciseAdminObj', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('exercise_inline_edit_nonce'),
            'strings' => array(
                'saveFailed' => __('Failed to save. Please try again.', 'your-text-domain'),
                'confirmDelete' => __('Are you sure you want to delete this exercise?', 'your-text-domain')
            )
        ));
        $exercises = $this->database_manager->get_all_exercises();
        include_once plugin_dir_path(dirname(__FILE__)) .
            "admin/partials/course-customizer-exercises-display.php";
    }

    /**
     * AJAX handler for updating exercise minimum value
     *
     * @return void
     */
    public function handle_inline_edit()
    {
        // Verify nonce
        check_ajax_referer('exercise_inline_edit_nonce', 'nonce');

        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        // Validate and sanitize input
        $exercise_id = isset($_POST['exercise_id']) ? intval($_POST['exercise_id']) : 0;
        $raw_min = $_POST['min_value'] ?? null;

        if (!$exercise_id) {
            wp_send_json_error(array('message' => 'Invalid exercise ID'));
        }

        // Accept only integers. Do not truncate floats or numeric prefixes.
        if (!is_int($raw_min) && !is_string($raw_min)) {
            wp_send_json_error(array('message' => 'Minimum value must be an integer'));
        }
        $min_value = filter_var($raw_min, FILTER_VALIDATE_INT);
        if ($min_value === false) {
            wp_send_json_error(array('message' => 'Minimum value must be an integer'));
        }
        if ($min_value < 0) {
            wp_send_json_error(array('message' => 'Minimum value must be a non-negative integer'));
        }

        $exercise = $this->database_manager->get_exercise_by_id($exercise_id);
        if (!is_array($exercise)) {
            wp_send_json_error(array('message' => 'Exercise not found'));
        }
        $max_value = (int) $exercise['max'];
        if ($min_value > $max_value) {
            wp_send_json_error(array(
                'message' => 'Minimum value cannot be greater than the maximum value',
                'max' => $max_value
            ));
        }

        // Update the exercise
        $result = $this->database_manager->update_exercise_min($exercise_id, $min_value);

        // WP_Error means the write failed. An integer, including 0 for an
        // unchanged value, means the update completed.
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message' => 'Successfully updated',
            'new_value' => $min_value
        ));
    }

    /**
     * Register AJAX handlers
     *
     * @return void
     */
    public function register_ajax_handlers()
    {
        add_action('wp_ajax_update_exercise_min', array($this, 'handle_inline_edit'));
    }
    /**
     * Displays the results page.
     *
     * @return void
     */
    public function display_results_page()
    {
        if (isset($_POST["add_result"])) {

            if (!isset($_POST['astcc_results_nonce']) ||
                !wp_verify_nonce($_POST['astcc_results_nonce'], 'nonce')) {
                wp_die('Security check failed');
            }

            if (!current_user_can("manage_options")) {
                wp_die('Unauthorized');
                return;
            }
            $user_id = isset($_POST["user_id"]) ? intval($_POST["user_id"]) : 0;
            $exercise_id = isset($_POST["exercise_id"])
                ? intval($_POST["exercise_id"])
                : 0;
            $raw_result = isset($_POST["result"])
                ? wp_unslash($_POST["result"])
                : null;
            $raw_date = isset($_POST["result_date"])
                ? wp_unslash($_POST["result_date"])
                : "";
            $is_metric = isset($_POST["is_metric"]) ? 1 : 0;

            $user = $user_id > 0 ? get_userdata($user_id) : false;
            $exercise = $exercise_id > 0
                ? $this->database_manager->get_exercise_by_id($exercise_id)
                : null;
            $exercise_type = is_array($exercise)
                ? strtoupper((string) ($exercise["exercise_type"] ?? ""))
                : "";
            $result_date = $this->parse_result_date($raw_date);

            if (!$user) {
                add_settings_error(
                    "astcc_results",
                    "astcc_results_user",
                    __("The selected user does not exist.", "course-customizer"),
                    "error"
                );
            } elseif (!is_array($exercise) ||
                !in_array($exercise_type, ["COUNT", "TIME", "TEXT"], true)) {
                add_settings_error(
                    "astcc_results",
                    "astcc_results_exercise",
                    __("The selected exercise does not exist or has an unsupported type.", "course-customizer"),
                    "error"
                );
            } else {
                $utilities = new ASTCC_Utilities();
                $validated = $utilities->validate_result_for_exercise(
                    $raw_result,
                    $exercise
                );

                if (empty($validated["success"])) {
                    add_settings_error(
                        "astcc_results",
                        "astcc_results_value",
                        sprintf(
                            /* translators: %s: validation error message. */
                            __("Result not added: %s", "course-customizer"),
                            (string) ($validated["message"] ?? __("Invalid result.", "course-customizer"))
                        ),
                        "error"
                    );
                } elseif ($result_date === null) {
                    add_settings_error(
                        "astcc_results",
                        "astcc_results_date",
                        __("Result not added: enter a valid date and time.", "course-customizer"),
                        "error"
                    );
                } else {
                    $added = $this->database_manager->add_result(
                        $user_id,
                        $exercise_id,
                        $validated["value"],
                        $result_date,
                        (bool) $is_metric
                    );

                    if ($added) {
                        add_settings_error(
                            "astcc_results",
                            "astcc_results_added",
                            __("Result added.", "course-customizer"),
                            "updated"
                        );
                    } else {
                        add_settings_error(
                            "astcc_results",
                            "astcc_results_failed",
                            __("Result could not be added because the database write failed.", "course-customizer"),
                            "error"
                        );
                    }
                }
            }
        } elseif (isset($_POST["delete_result"])) {

            if (!isset($_POST['astcc_results_nonce']) ||
                !wp_verify_nonce($_POST['astcc_results_nonce'], 'nonce')) {
                wp_die('Security check failed');
            }

            if (!current_user_can("manage_options")) {
                wp_die('Unauthorized');
                return;
            }
            $result_id = intval($_POST["result_id"]);
            $this->database_manager->delete_result($result_id);
        }

        $results = $this->database_manager->get_all_results();
        $users = $this->database_manager->get_all_users();
        $exercises = $this->database_manager->get_all_exercises();

        $js_file_url =
            plugin_dir_url(dirname(__FILE__)) .
            "admin/js/course-customizer-results.js";
        $version = file_exists($js_file_url)
            ? filemtime($js_file_url)
            : "1.0";

        wp_enqueue_script(
            "course-customizer-results",
            $js_file_url,
            ["jquery"],
            $version,
            true
        );
        wp_localize_script(
            "course-customizer-results",
            "course_customizer_ajax",
            [
                "ajax_url" => admin_url("admin-ajax.php"),
                "nonce" => wp_create_nonce("course_customizer_results_nonce"),
            ]
        );

        include plugin_dir_path(dirname(__FILE__)) .
            "admin/partials/course-customizer-results-display.php";
    }

    /**
     * Convert an admin datetime-local value into a MySQL DATETIME.
     *
     * The browser sends the strict Y-m-d\TH:i shape. Invalid calendar dates are
     * rejected instead of being normalized into a different day.
     *
     * @param mixed $value Raw submitted date value.
     * @return string|null MySQL DATETIME, or null when invalid.
     */
    private function parse_result_date($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $date = \DateTime::createFromFormat(
            "Y-m-d\TH:i",
            $value,
            wp_timezone()
        );
        $errors = \DateTime::getLastErrors();

        if ($date === false) {
            return null;
        }
        if (is_array($errors) &&
            ($errors["warning_count"] > 0 || $errors["error_count"] > 0)) {
            return null;
        }
        if ($date->format("Y-m-d\TH:i") !== $value) {
            return null;
        }

        return $date->format("Y-m-d H:i:s");
    }

    /**
     * Handles AJAX requests for filtered results.
     *
     * @return void
     */
    public function handle_ajax_request()
    {
        check_ajax_referer("course_customizer_results_nonce", "nonce");

        if (!current_user_can("manage_options")) {
            wp_send_json_error(["message" => "Unauthorized"], 403);
        }

        $user_id = isset($_GET["user_id"]) ? intval($_GET["user_id"]) : null;
        $exercise_id = isset($_GET["exercise_id"])
            ? intval($_GET["exercise_id"])
            : null;
        $search = isset($_GET["search"])
            ? sanitize_text_field($_GET["search"])
            : "";
        $order_by = isset($_GET["order_by"])
            ? sanitize_sql_orderby($_GET["order_by"])
            : "result_date";
        $order = isset($_GET["order"])
            ? (strtoupper($_GET["order"]) === "ASC"
                ? "ASC"
                : "DESC")
            : "DESC";

        $results = $this->database_manager->get_filtered_results(
            $user_id,
            $exercise_id,
            $search,
            $order_by,
            $order
        );

        wp_send_json($results);
    }

    /**
     * Handles AJAX requests for deleting results.
     *
     * @return void
     */
    public function handle_delete_result()
    {
        check_ajax_referer("course_customizer_results_nonce", "nonce");

        if (!current_user_can("manage_options")) {
            wp_send_json_error(["message" => "Unauthorized"], 403);
        }

        $result_id = isset($_POST["result_id"])
            ? intval($_POST["result_id"])
            : 0;

        if ($result_id === 0) {
            wp_send_json_error("Invalid result ID");
            return;
        }

        $deleted = $this->database_manager->delete_result($result_id);

        if ($deleted) {
            wp_send_json_success("Result deleted successfully");
        } else {
            wp_send_json_error("Failed to delete result");
        }
    }

    /**
     * Initializes AJAX handlers.
     *
     * @return void
     */
    public function init_ajax_handlers()
    {
        add_action("wp_ajax_get_filtered_results", [
            $this,
            "handle_ajax_request",
        ]);
        add_action("wp_ajax_delete_result", [$this, "handle_delete_result"]);
    }
}
