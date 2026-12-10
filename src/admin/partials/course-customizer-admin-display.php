<div class="wrap">
    <h1>Course Customizer Admin</h1>

    <h2>Welcome to Course Customizer</h2>
    <p>This plugin allows you to customize courses by managing exercises and results.</p>
    
    <p> This is something stupid <p>

    <h3>Admin Pages</h3>
    <ul>
        <li><a href="<?php echo esc_url(
                            admin_url(
                                "admin.php?page=course-customizer-exercises"
                            )
                        ); ?>">Manage Exercises</a> - Add, view, or delete exercises</li>
        <li><a href="<?php echo esc_url(
                            admin_url(
                                "admin.php?page=course-customizer-results"
                            )
                        ); ?>">Manage Results</a> - Add, view, or delete results</li>
    </ul>

    <h3>Uninstall Data</h3>
    <form method="post" action="">
        <?php wp_nonce_field("astcc_uninstall_settings", "astcc_uninstall_nonce"); ?>
        <input type="hidden" name="astcc_save_uninstall_settings" value="1" />
        <p>
            <strong>Student data is kept by default.</strong>
            Deleting the plugin does not remove exercises or results unless you
            explicitly enable data deletion here.
        </p>
        <p>
            <label for="astcc_uninstall_delete_data">
                <input type="checkbox"
                    name="astcc_uninstall_delete_data"
                    id="astcc_uninstall_delete_data"
                    value="1"
                    <?php checked(
                        \CourseCustomizer\ASTCC_Uninstaller::is_data_deletion_opted_in()
                    ); ?> />
                Delete all exercises and student results when the plugin is uninstalled.
            </label>
        </p>
        <p>
            This is destructive and cannot be undone. Leave the box unchecked to
            preserve every exercise and result.
        </p>
        <?php submit_button("Save uninstall setting"); ?>
    </form>

    <h3>Plugin Information</h3>
    <p>Version: <?php echo esc_html(COURSE_CUSTOMIZER_VERSION); ?></p>
    <p>Author: AST</p>
</div>
