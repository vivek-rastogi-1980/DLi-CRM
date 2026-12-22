<?php

namespace App\Services;

use Carbon\CarbonInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Creates Excel files. Text is always written as a text cell, so a value that starts
 * with =, +, - or @ is shown as it is and can never run as a formula.
 */
class SheetWriter
{
    /**
     * @param  array<string, string>  $columns  Heading => text, number, date or datetime
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function download(string $filename, array $columns, iterable $rows): StreamedResponse
    {
        $workbook = $this->build($columns, $rows);

        return response()->streamDownload(function () use ($workbook) {
            $writer = new Xlsx($workbook);
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');
            $workbook->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  array<string, string>  $columns
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function build(array $columns, iterable $rows): Spreadsheet
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet();
        $types = array_values($columns);

        foreach (array_keys($columns) as $index => $heading) {
            $sheet->setCellValueExplicit([$index + 1, 1], (string) $heading, DataType::TYPE_STRING);
        }

        $rowNumber = 1;
        foreach ($rows as $row) {
            $rowNumber++;
            foreach (array_values($row) as $index => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $cell = [$index + 1, $rowNumber];
                match (true) {
                    $types[$index] === 'number' => $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC),
                    $value instanceof CarbonInterface => $sheet->setCellValueExplicit($cell, Date::PHPToExcel($value->format('Y-m-d H:i:s')), DataType::TYPE_NUMERIC),
                    default => $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING),
                };
            }
        }

        $formats = [
            'text' => '@',
            'number' => '#,##0.00',
            'date' => config('crm.excel_date_format'),
            'datetime' => config('crm.excel_date_format').' hh:mm',
        ];
        foreach ($types as $index => $type) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->getColumnDimension($letter)->setWidth($type === 'text' ? 24 : 18);
            $sheet->getStyle("{$letter}2:{$letter}".max(2, $rowNumber))->getNumberFormat()->setFormatCode($formats[$type]);
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($types));
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');

        return $workbook;
    }
}
