<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Reports;
use Mockery;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

final class ReportsTest extends TestCase
{
    private function reports(?ASTCC_Database_Manager $databaseManager = null): ASTCC_Reports
    {
        Functions\when('add_action')->justReturn(null);

        return new ASTCC_Reports($databaseManager ?? Mockery::mock(ASTCC_Database_Manager::class));
    }

    /**
     * The real report builder must write the latest attempt per learner as plain text.
     *
     * @see ASTCC-SEC-003
     * @see ASTCC-BUG-016
     */
    public function test_report_builder_writes_latest_results_as_explicit_strings(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercises_by_id')->with([5])->andReturn([
            ['exercise_id' => 5, 'exercise_name' => 'Pushups', 'exercise_description' => ''],
        ]);
        $databaseManager->shouldReceive('get_exercises_results_by_id')->with([5])->andReturn([
            5 => [
                ['user_id' => 7, 'result' => '=1+1'],
                ['user_id' => 9, 'result' => '20'],
                ['user_id' => 7, 'result' => '99'],
            ],
        ]);
        Functions\when('get_users')->alias(static fn(array $args): array => [
            (object) ['ID' => 7, 'display_name' => 'Existing learner'],
            (object) ['ID' => 9, 'display_name' => '=cmd'],
        ]);

        $sheet = $this->reports($databaseManager)->build_report_spreadsheet([5])->getActiveSheet();

        $this->assertSame('Pushups', $sheet->getCell('B1')->getValue());
        $this->assertSame('Existing learner', $sheet->getCell('A2')->getValue());
        $this->assertSame('=cmd', $sheet->getCell('A3')->getValue());
        $this->assertSame('=1+1', $sheet->getCell('B2')->getValue());
        $this->assertSame('20', $sheet->getCell('B3')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B3')->getDataType());
    }

    /** @see ASTCC-BUG-015 */
    public function test_deleted_users_receive_a_report_label(): void
    {
        Functions\when('get_users')->alias(static fn(array $args): array => [
            (object) ['ID' => 7, 'display_name' => 'Existing learner'],
        ]);

        $names = $this->reports()->get_report_user_names([7, 999, 7]);

        $this->assertSame([7 => 'Existing learner', 999 => 'user deleted'], $names);
    }

    /** @see ASTCC-BUG-016 */
    public function test_result_column_keeps_only_each_users_latest_attempt(): void
    {
        $reports = $this->reports();
        $sheet = (new Spreadsheet())->getActiveSheet();
        $results = [
            ['user_id' => 7, 'result' => '30'],
            ['user_id' => 9, 'result' => '40'],
            ['user_id' => 7, 'result' => '10'],
            ['user_id' => 9, 'result' => '20'],
        ];

        $reports->write_result_column($sheet, 'B', $results, [7 => 2, 9 => 3]);

        $this->assertSame('30', $sheet->getCell('B2')->getValue());
        $this->assertSame('40', $sheet->getCell('B3')->getValue());
    }

    /** @see ASTCC-SEC-003 */
    public function test_untrusted_cells_are_explicit_strings_not_formulas(): void
    {
        $reports = $this->reports();
        $sheet = (new Spreadsheet())->getActiveSheet();
        $payloads = [
            '=1+1',
            '+cmd',
            '-cmd',
            '@cmd',
            "\t=1+1",
            "\r=1+1",
            'ordinary text',
            '20',
        ];

        foreach ($payloads as $index => $payload) {
            $coordinate = 'A' . ($index + 1);
            $reports->write_text_cell($sheet, $coordinate, $payload);

            $expectedValue = preg_replace('/\r\n?/', "\n", $payload);
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($coordinate)->getDataType());
            $this->assertSame($expectedValue, $sheet->getCell($coordinate)->getValue());
        }
    }
}
