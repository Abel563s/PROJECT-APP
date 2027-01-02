<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ExcelExport
{
    public static function tableColumns(string $table, array $exclude = [], array $labels = []): array
    {
        $numericTypes = ['integer', 'bigint', 'float', 'double', 'decimal', 'numeric', 'smallint', 'tinyint'];
        $columns = [];

        foreach (Schema::getColumnListing($table) as $field) {
            if (in_array($field, $exclude, true)) {
                continue;
            }

            $columns[$field] = [
                'label' => $labels[$field] ?? Str::headline($field),
                'numeric' => in_array(Schema::getColumnType($table, $field), $numericTypes, true),
            ];
        }

        return $columns;
    }

    public static function download(string $fileName, string $sheetTitle, array $columns, iterable $rows)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);

        $columnKeys = array_keys($columns);
        foreach (array_values($columns) as $index => $column) {
            $columnName = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($columnName.'1', $column['label']);
            $sheet->getColumnDimension($columnName)->setWidth(24);
        }

        $lastRow = 1;
        $rowNumber = 2;
        foreach ($rows as $row) {
            $lastRow = $rowNumber;
            foreach ($columnKeys as $index => $key) {
                $coordinate = Coordinate::stringFromColumnIndex($index + 1).$rowNumber;
                $value = $row[$key] ?? null;

                if ($value === null) {
                    $sheet->setCellValue($coordinate, null);
                } elseif (($columns[$key]['numeric'] ?? false) && is_numeric($value)) {
                    $sheet->setCellValue($coordinate, (float) $value);
                    $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('#,##0.##');
                } else {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                }
            }
            $rowNumber++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00515F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}{$lastRow}");

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            $fileName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
