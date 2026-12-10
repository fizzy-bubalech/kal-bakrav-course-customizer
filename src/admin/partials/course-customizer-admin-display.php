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

    <h3>Plugin Information</h3>
    <p>Version: <?php echo esc_html(COURSE_CUSTOMIZER_VERSION); ?></p>
    <p>Author: AST</p>
</div>
