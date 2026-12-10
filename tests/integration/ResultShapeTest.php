<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;

/**
 * ASTCC-BUG-005: result queries must expose exercise_type for COUNT, TIME, TEXT
 * so the charts and result tables can format TIME values consistently.
 */
final class ResultShapeTest extends IntegrationTestCase
{
    private ASTCC_Database_Manager $manager;
    private int $userId;
    /** @var array<int, int> */
    private array $exerciseIds = [];
    /** @var array<string, string> */
    private array $names = [];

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

        $suffix = wp_generate_password(6, false);
        $fixtures = [
            'COUNT' => 'fixture_count_' . $suffix,
            'TIME' => 'fixture_time_' . $suffix,
            'TEXT' => 'fixture_text_' . $suffix,
        ];

        foreach ($fixtures as $type => $name) {
            $this->names[$type] = $name;
            $this->exerciseIds[$type] = $this->createFixtureExercise($name, $type);
        }

        $this->insertResult($this->exerciseIds['COUNT'], '42');
        $this->insertResult($this->exerciseIds['TIME'], '3661');
        $this->insertResult($this->exerciseIds['TEXT'], 'טקסט חופשי');
    }

    protected function tearDown(): void
    {
        global $wpdb;

        foreach ($this->exerciseIds as $exerciseId) {
            $wpdb->delete($wpdb->prefix . 'results', ['exercise_id' => $exerciseId], ['%d']);
            $this->deleteFixtureExercise($exerciseId);
        }

        parent::tearDown();
    }

    private function insertResult(int $exerciseId, string $value): void
    {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'results',
            [
                'user_id' => $this->userId,
                'exercise_id' => $exerciseId,
                'result' => $value,
                'result_date' => '2026-12-10 12:00:00',
                'is_metric' => 1,
            ],
            ['%d', '%d', '%s', '%s', '%d']
        );
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexByExercise(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(string) $row['exercise_name']] = $row;
        }

        return $indexed;
    }

    private function assertShapeAndResult(array $row, string $type, string $result): void
    {
        $this->assertArrayHasKey('exercise_type', $row);
        $this->assertSame($type, $row['exercise_type']);
        $this->assertArrayNotHasKey('is_time', $row);
        $this->assertSame($result, $row['result']);
    }

    private function expectedResults(): array
    {
        return [
            'COUNT' => '42',
            'TIME' => '3661',
            'TEXT' => 'טקסט חופשי',
        ];
    }

    public function test_admin_filtered_results_expose_exercise_type(): void
    {
        $rows = $this->indexByExercise($this->manager->get_filtered_results($this->userId));

        foreach ($this->expectedResults() as $type => $result) {
            $name = $this->names[$type];
            $this->assertArrayHasKey($name, $rows);
            $this->assertShapeAndResult($rows[$name], $type, $result);
        }
    }

    public function test_chart_results_expose_exercise_type(): void
    {
        $data = $this->manager->get_exercises_results(
            array_values($this->names),
            $this->userId
        );

        foreach ($this->expectedResults() as $type => $result) {
            $name = $this->names[$type];
            $this->assertArrayHasKey($name, $data);
            $this->assertNotEmpty($data[$name]);
            $this->assertShapeAndResult($data[$name][0], $type, $result);
        }
    }

    public function test_user_filtered_results_expose_exercise_type(): void
    {
        $response = $this->manager->get_filtered_user_results($this->userId);
        $rows = $this->indexByExercise($response['results']);

        foreach ($this->expectedResults() as $type => $result) {
            $name = $this->names[$type];
            $this->assertArrayHasKey($name, $rows);
            $this->assertShapeAndResult($rows[$name], $type, $result);
        }
    }
}
