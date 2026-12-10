<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;

final class TestSafetyTest extends TestCase
{
    private const ENVIRONMENT_KEYS = [
        'ASTCC_ALLOW_DESTRUCTIVE_TESTS',
        'WP_ENVIRONMENT_TYPE',
        'ASTCC_EXPECTED_WP_ROOT',
        'E2E_FIXTURE_USERS',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/fixtures/require-staging.php';
        foreach (self::ENVIRONMENT_KEYS as $key) {
            putenv($key);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::ENVIRONMENT_KEYS as $key) {
            putenv($key);
        }
        parent::tearDown();
    }

    /** @see ASTCC-TOOL-007 */
    public function test_missing_opt_in_stops_before_wordpress_load(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ASTCC_ALLOW_DESTRUCTIVE_TESTS=1');

        \astcc_test_preflight(dirname(__DIR__, 2));
    }

    /** @see ASTCC-TOOL-007 */
    public function test_production_environment_is_rejected_before_wordpress_load(): void
    {
        putenv('ASTCC_ALLOW_DESTRUCTIVE_TESTS=1');
        putenv('WP_ENVIRONMENT_TYPE=production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('WP_ENVIRONMENT_TYPE');

        \astcc_test_preflight(dirname(__DIR__, 2));
    }

    /** @see ASTCC-TOOL-007 */
    public function test_unexpected_wordpress_root_is_rejected_before_wordpress_load(): void
    {
        putenv('ASTCC_ALLOW_DESTRUCTIVE_TESTS=1');
        putenv('WP_ENVIRONMENT_TYPE=staging');
        putenv('ASTCC_EXPECTED_WP_ROOT=/');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('WP_ROOT');

        \astcc_test_preflight(dirname(__DIR__, 2));
    }

    /** @see ASTCC-TOOL-007 */
    public function test_non_fixture_user_is_rejected(): void
    {
        putenv('E2E_FIXTURE_USERS=e2e_student,e2e_admin');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('non-fixture user');

        \astcc_test_assert_fixture_user('real_learner');
    }
}
