<?php

// if uninstall.php is not called by WordPress, die
if (! defined('WP_UNINSTALL_PLUGIN') ) {
    die;
}

require_once __DIR__ . '/includes/class-astcc-uninstaller.php';

\CourseCustomizer\ASTCC_Uninstaller::uninstall();
