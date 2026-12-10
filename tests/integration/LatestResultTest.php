<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use PHPUnit\Framework\Attributes\Group;

/**
 * Contract F: current result = latest result_date, ties broken by higher result_id.
 */
final class LatestResultTest extends IntegrationTestCase
{
    private ASTCC_Database_Manager $manager;
    private int $exerciseId;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $user = get_user_by('login', 'e2e_student');
        if (!$user) {
            $this->markTestSkipped('e2e_student fixture user is missing');
        }

        $this->userId = (int) $user->ID;
        wp_set_current_user($this->userId);
        $this->manager = new ASTCC_Database_Manager();
        $this->exerciseId = $this->createFixtureExercise('fixture_latest_' . wp_generate_password(6, false));
    }

    protected function tearDown(): void
    {
        global $wpdb;

        $wpdb->delete($wpdb->prefix . 'results', ['exercise_id' => $this->exerciseId], ['%d']);
        $this->deleteFixtureExercise($this->exerciseId);

        parent::tearDown();
    }

    private function insertResult(string $value, string $date): int
    {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'results',
            [
                'user_id' => $this->userId,
                'exercise_id' => $this->exerciseId,
                'result' => $value,
                'result_date' => $date,
                'is_metric' => 1,
            ],
            ['%d', '%d', '%s', '%s', '%d']
        );

        return (int) $wpdb->insert_id;
    }

    public function test_latest_date_wins_even_when_inserted_first(): void
    {
        $newer = $this->insertResult('30', '2026-12-10 12:00:00');
        $this->insertResult('10', '2026-12-09 08:00:00');

        $this->assertSame('30', $this->manager->get_latest_result_by_exercise_id($this->exerciseId));
        $this->assertGreaterThan(0, $newer);
    }

    /**
     * Contract F says a tie on result_date resolves to the higher result_id.
     * The current query has no tiebreak and returns the older row.
     * No ticket owns this yet; fold it into ASTCC-BUG-009.
     */
    #[Group('known-bug')]
    public function test_tie_on_date_uses_higher_result_id(): void
    {
        $this->insertResult('10', '2026-12-10 12:00:00');
        $higher = $this->insertResult('40', '2026-12-10 12:00:00');

        $this->assertSame(
            '40',
            $this->manager->get_latest_result_by_exercise_id($this->exerciseId),
            'Tie must resolve to result_id ' . $higher
        );
    }

    /**
     * Repeated attempts are allowed at the data layer and never overwrite.
     */
    public function test_repeated_attempts_append_rows(): void
    {
        global $wpdb;

        $this->insertResult('5', '2026-12-10 10:00:00');
        $this->insertResult('6', '2026-12-10 10:01:00');

        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}results WHERE user_id = %d AND exercise_id = %d",
                $this->userId,
                $this->exerciseId
            )
        );

        $this->assertSame(2, $count);
    }

    /**
     * ASTCC-BUG-002: TEXT results must not be coerced when read back.
     */
    #[Group('known-bug')]
    public function test_text_result_round_trips_unchanged(): void
    {
        $this->insertResult('חבר שלי', '2026-12-10 12:00:00');

        $this->assertSame('חבר שלי', $this->manager->get_latest_result_by_exercise_id($this->exerciseId));
    }
}
