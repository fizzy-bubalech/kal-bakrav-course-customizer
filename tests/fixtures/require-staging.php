<?php

declare(strict_types=1);

/**
 * Hard guards for test code that mutates a real WordPress installation.
 * Call preflight before wp-load.php and runtime afterward.
 */
function astcc_test_preflight(string $wpRoot): void
{
    if (getenv('ASTCC_ALLOW_DESTRUCTIVE_TESTS') !== '1') {
        throw new RuntimeException('Set ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 for isolated staging tests.');
    }

    $environment = getenv('WP_ENVIRONMENT_TYPE');
    if (!in_array($environment, ['local', 'staging'], true)) {
        throw new RuntimeException('WP_ENVIRONMENT_TYPE must be local or staging.');
    }

    $expectedRoot = getenv('ASTCC_EXPECTED_WP_ROOT') ?: '/var/www/html/public_html';
    $actualRoot = realpath($wpRoot);
    $expectedRoot = realpath($expectedRoot);
    if ($actualRoot === false || $expectedRoot === false || $actualRoot !== $expectedRoot) {
        throw new RuntimeException('WP_ROOT does not match ASTCC_EXPECTED_WP_ROOT.');
    }
}

function astcc_test_runtime(string $expectedHost = ''): void
{
    if (getenv('ASTCC_ALLOW_DESTRUCTIVE_TESTS') !== '1') {
        throw new RuntimeException('Destructive tests require ASTCC_ALLOW_DESTRUCTIVE_TESTS=1.');
    }

    if (!function_exists('wp_get_environment_type') || !function_exists('home_url')) {
        throw new RuntimeException('WordPress staging functions are unavailable.');
    }

    if (!in_array(wp_get_environment_type(), ['local', 'staging'], true)) {
        throw new RuntimeException('WordPress must report a local or staging environment.');
    }

    $allowedHosts = array_filter(array_map(
        'trim',
        explode(',', getenv('ASTCC_TEST_ALLOWED_HOSTS') ?: 'kalbakrav-co-il.ddev.site')
    ));
    $actualHost = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if (($expectedHost !== '' && $actualHost !== $expectedHost) || !in_array($actualHost, $allowedHosts, true)) {
        throw new RuntimeException("Refusing destructive tests on host: {$actualHost}");
    }
}

function astcc_test_fixture_users(): array
{
    return array_filter(array_map(
        'trim',
        explode(',', getenv('E2E_FIXTURE_USERS') ?: 'e2e_student,e2e_admin')
    ));
}

function astcc_test_assert_fixture_user(string $login): void
{
    if (!in_array($login, astcc_test_fixture_users(), true)) {
        throw new RuntimeException("Refusing to mutate non-fixture user: {$login}");
    }
}
