<?php

declare(strict_types=1);

/**
 * Integration bootstrap.
 *
 * Loads a real WordPress installation instead of the WP test library, so tests run
 * against the staging database, the real plugin set, and LearnDash. Intended to be
 * executed inside the ddev web container:
 *
 *   ddev exec bash -lc 'cd /var/www/html/public_html && \
 *     WP_ROOT=/var/www/html/public_html php \
 *     /home/ast/Projects/kal-bakrav-course-customizer/tests/vendor/bin/phpunit \
 *     -c /home/ast/Projects/kal-bakrav-course-customizer/phpunit.integration.xml'
 *
 * Never point WP_ROOT at production.
 */

$wpRoot = getenv('WP_ROOT') ?: '/var/www/html/public_html';

if (!is_file($wpRoot . '/wp-load.php')) {
    fwrite(STDERR, "WP_ROOT does not contain wp-load.php: {$wpRoot}\n");
    exit(1);
}

require dirname(__DIR__) . '/fixtures/require-staging.php';
try {
    astcc_test_preflight($wpRoot);
} catch (RuntimeException $error) {
    fwrite(STDERR, '[integration safety] ' . $error->getMessage() . "\n");
    exit(1);
}

if (!defined('SAVEQUERIES')) {
    define('SAVEQUERIES', true);
}

require $wpRoot . '/wp-load.php';

try {
    astcc_test_runtime();
} catch (RuntimeException $error) {
    fwrite(STDERR, '[integration safety] ' . $error->getMessage() . "\n");
    exit(1);
}

// The suite mutates fixture accounts. Missing fixtures are a setup failure, not
// a reason to skip tests and still report a green integration run.
foreach (['e2e_student', 'e2e_admin'] as $requiredFixtureUser) {
    if (!get_user_by('login', $requiredFixtureUser)) {
        fwrite(
            STDERR,
            "[integration fixture] Required fixture user is missing: {$requiredFixtureUser}\n"
        );
        exit(1);
    }
}

$pluginClasses = class_exists('CourseCustomizer\\ASTCC_Database_Manager');

if (!$pluginClasses) {
    foreach (glob(dirname(__DIR__, 2) . '/src/includes/*.php') as $file) {
        require_once $file;
    }
}

require_once __DIR__ . '/IntegrationTestCase.php';
