<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Reports;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

final class ReportsTest extends IntegrationTestCase
{
    private function rowForName(Worksheet $sheet, string $name): int
    {
        foreach ($sheet->getRowIterator(2) as $row) {
            $index = $row->getRowIndex();
            if ($sheet->getCell('A' . $index)->getValue() === $name) {
                return $index;
            }
        }

        $this->fail('Report row not found for ' . $name);
    }

    /**
     * @see ASTCC-BUG-016
     * @see ASTCC-SEC-003
     */
    public function test_report_exports_latest_attempt_and_keeps_formula_text(): void
    {
        global $wpdb;

        $student = get_user_by('login', 'e2e_student');
        $admin = get_user_by('login', 'e2e_admin');
        if (!$student || !$admin) {
            $this->markTestSkipped('e2e_student and e2e_admin fixture users are required');
        }

        $manager = new ASTCC_Database_Manager();
        $reports = new ASTCC_Reports($manager);
        $exerciseId = $this->createFixtureExercise('fixture_report_' . wp_generate_password(6, false));
        $reportPath = null;

        $insertResult = static function (int $userId, string $result, string $date) use ($wpdb, $exerciseId): int {
            $wpdb->insert(
                $wpdb->prefix . 'results',
                [
                    'user_id' => $userId,
                    'exercise_id' => $exerciseId,
                    'result' => $result,
                    'result_date' => $date,
                    'is_metric' => 1,
                ],
                ['%d', '%d', '%s', '%s', '%d']
            );

            return (int) $wpdb->insert_id;
        };

        try {
            // Student: older row, then two rows sharing a date. The higher result_id wins.
            $insertResult((int) $student->ID, '10', '2026-12-09 08:00:00');
            $insertResult((int) $student->ID, '30', '2026-12-11 09:00:00');
            $insertResult((int) $student->ID, '40', '2026-12-11 09:00:00');
            // Admin: older row plus a newer formula-looking text result.
            $insertResult((int) $admin->ID, '5', '2026-12-08 08:00:00');
            $insertResult((int) $admin->ID, '=1+1', '2026-12-11 10:00:00');

            $ordered = $manager->get_exercises_results_by_id([$exerciseId])[$exerciseId];
            $this->assertSame(
                ['=1+1', '40', '30', '10', '5'],
                array_column($ordered, 'result'),
                'Results must be ordered by result_date DESC, result_id DESC'
            );

            $spreadsheet = $reports->build_report_spreadsheet([$exerciseId]);
            $this->assertNotNull($spreadsheet);

            $reportPath = tempnam(sys_get_temp_dir(), 'astcc_report_');
            (new XlsxWriter($spreadsheet))->save($reportPath);

            $sheet = (new XlsxReader())->load($reportPath)->getActiveSheet();
            $this->assertSame('integration fixture', $sheet->getCell('B1')->getValue());

            $studentRow = $this->rowForName($sheet, $student->display_name);
            $adminRow = $this->rowForName($sheet, $admin->display_name);

            $this->assertSame('40', $sheet->getCell('B' . $studentRow)->getValue());
            $this->assertSame('=1+1', $sheet->getCell('B' . $adminRow)->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B' . $adminRow)->getDataType());
        } finally {
            if ($reportPath !== null && is_file($reportPath)) {
                unlink($reportPath);
            }
            $wpdb->delete($wpdb->prefix . 'results', ['exercise_id' => $exerciseId], ['%d']);
            $this->deleteFixtureExercise($exerciseId);
        }
    }

    /** @see ASTCC-BUG-015 */
    public function test_orphaned_result_maps_to_deleted_user_label(): void
    {
        global $wpdb;
        $missingUserId = 999999999;
        $this->assertFalse(get_user_by('id', $missingUserId));

        $manager = new ASTCC_Database_Manager();
        $exerciseId = $this->createFixtureExercise('fixture_orphan_' . wp_generate_password(6, false));
        $resultId = 0;

        try {
            $wpdb->query('SET FOREIGN_KEY_CHECKS=0');
            $wpdb->insert($wpdb->prefix . 'results', [
                'user_id' => $missingUserId,
                'exercise_id' => $exerciseId,
                'result' => '=1+1',
                'result_date' => '2026-12-10 12:00:00',
                'is_metric' => 1,
            ]);
            $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
            $resultId = (int) $wpdb->insert_id;
            $this->assertGreaterThan(0, $resultId);

            $reports = new ASTCC_Reports($manager);
            $names = $reports->get_report_user_names([$missingUserId]);
            $this->assertSame('user deleted', $names[$missingUserId]);

            $sheet = (new Spreadsheet())->getActiveSheet();
            $reports->write_text_cell($sheet, 'A2', $names[$missingUserId]);
            $reports->write_text_cell($sheet, 'B2', '=1+1');
            $this->assertSame('user deleted', $sheet->getCell('A2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        } finally {
            $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
            if ($resultId > 0) {
                $wpdb->delete($wpdb->prefix . 'results', ['result_id' => $resultId], ['%d']);
            }
            $this->deleteFixtureExercise($exerciseId);
        }
    }
}
