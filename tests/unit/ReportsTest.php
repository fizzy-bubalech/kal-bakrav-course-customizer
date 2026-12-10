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
    /** @see ASTCC-SEC-003 */
    public function test_untrusted_cells_are_explicit_strings_not_formulas(): void
    {
        Functions\when('add_action')->justReturn(null);
        $reports = new ASTCC_Reports(Mockery::mock(ASTCC_Database_Manager::class));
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
