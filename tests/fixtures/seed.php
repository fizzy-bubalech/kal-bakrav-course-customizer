<?php

/**
 * Creates the dedicated E2E accounts and enrolls the student in the test course.
 *
 * Run from the staging project:
 *   ddev wp eval-file tests/fixtures/seed.php
 *
 * Environment (export before running, or set in wp-config for local only):
 *   E2E_STUDENT_PASS, E2E_ADMIN_PASS, E2E_COURSE_ID
 *
 * Never point this at production: it resets passwords for its own test accounts.
 */

require __DIR__ . '/require-staging.php';
try {
    astcc_test_runtime();
} catch (RuntimeException $error) {
    fwrite(STDERR, '[seed safety] ' . $error->getMessage() . "\n");
    exit(1);
}

$studentLogin = getenv('E2E_STUDENT_USER') ?: 'e2e_student';
$adminLogin = getenv('E2E_ADMIN_USER') ?: 'e2e_admin';
try {
    astcc_test_assert_fixture_user($studentLogin);
    astcc_test_assert_fixture_user($adminLogin);
} catch (RuntimeException $error) {
    fwrite(STDERR, '[seed safety] ' . $error->getMessage() . "\n");
    exit(1);
}
$studentPass = getenv('E2E_STUDENT_PASS');
$adminPass = getenv('E2E_ADMIN_PASS');
$courseId = (int) (getenv('E2E_COURSE_ID') ?: 0);

if (!$studentPass || !$adminPass) {
    fwrite(STDERR, "E2E_STUDENT_PASS and E2E_ADMIN_PASS are required\n");
    exit(1);
}

$accounts = [
    [$studentLogin, 'subscriber', $studentPass],
    [$adminLogin, 'administrator', $adminPass],
];

foreach ($accounts as [$login, $role, $password]) {
    $user = get_user_by('login', $login);
    if ($user) {
        wp_set_password($password, $user->ID);
        $id = $user->ID;
    } else {
        $id = wp_create_user($login, $password, $login . '@example.invalid');
        if (is_wp_error($id)) {
            fwrite(STDERR, "Failed to create {$login}: " . $id->get_error_message() . "\n");
            exit(1);
        }
        $created = new WP_User($id);
        $created->set_role($role);
    }
    echo "account {$login} id={$id} role={$role}\n";
}

if ($courseId > 0) {
    $student = get_user_by('login', $studentLogin);
    ld_update_course_access($student->ID, $courseId, false);
    echo 'enrolled ' . $student->ID . " in course {$courseId}\n";
}

echo "done\n";
