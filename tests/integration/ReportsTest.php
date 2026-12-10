<?php

declare(strict_types=1);

namespace ASTCC\Tests\Integration;

use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Reports;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

final class ReportsTest extends IntegrationTestCase
{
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
