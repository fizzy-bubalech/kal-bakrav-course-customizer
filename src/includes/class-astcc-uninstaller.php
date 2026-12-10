<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}

/**
 * Uninstall policy for Course Customizer.
 *
 * Student results and exercises are kept unless an administrator explicitly opted
 * in to removing them. Plugin-owned option state is always cleaned up.
 */
final class ASTCC_Uninstaller
{
    public const OPT_IN_OPTION = 'astcc_uninstall_delete_data';
    public const DB_VERSION_OPTION = 'astcc_db_version';
    public const ACTIVATION_NOTICE_TRANSIENT = 'astcc_activation_notice';
    public const REDIRECT_OPTION_PREFIX = 'quiz_completion_redirect_';
    public const SUBMISSION_LOCK_PREFIX = 'astcc_submission_';

    /**
     * Run the uninstall policy.
     *
     * @return void
     */
    public static function uninstall()
    {
        global $wpdb;

        // Read the choice before deleting the option that stores it.
        $delete_data = self::is_data_deletion_opted_in();

        self::delete_plugin_state($wpdb);

        if ($delete_data) {
            self::drop_custom_tables($wpdb);
        }
    }

    /**
     * Only an explicit stored administrator choice enables data removal.
     *
     * @return bool
     */
    public static function is_data_deletion_opted_in()
    {
        $value = get_option(self::OPT_IN_OPTION, false);

        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * Delete plugin option state without touching unrelated options or users.
     *
     * @param object $wpdb WordPress database object.
     * @return void
     */
    private static function delete_plugin_state($wpdb)
    {
        delete_transient(self::ACTIVATION_NOTICE_TRANSIENT);
        delete_option(self::DB_VERSION_OPTION);
        delete_option(self::OPT_IN_OPTION);

        $option_patterns = [
            $wpdb->esc_like(self::REDIRECT_OPTION_PREFIX) . '%',
            $wpdb->esc_like(self::SUBMISSION_LOCK_PREFIX) . '%',
        ];

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $option_patterns[0],
                $option_patterns[1]
            )
        );
    }

    /**
     * Remove only the plugin's custom student tables.
     *
     * @param object $wpdb WordPress database object.
     * @return void
     */
    private static function drop_custom_tables($wpdb)
    {
        $wpdb->query(
            "DROP TABLE IF EXISTS {$wpdb->prefix}results, {$wpdb->prefix}exercises"
        );
    }
}
