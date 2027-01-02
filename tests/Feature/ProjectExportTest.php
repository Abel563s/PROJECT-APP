<?php

use App\Models\Project;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exports every project and its details in an Excel workbook', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

    foreach (range(1, 16) as $number) {
        Project::create([
            'project_name' => $number === 1 ? '=1+1' : "Export Project {$number}",
            'project_code' => sprintf('EXP-%03d', $number),
            'scope' => "Project scope {$number}",
            'contract_budget' => $number === 1 ? 100000 : 0,
        ]);
    }

    $response = $this->actingAs($admin)
        ->get(route('admin.projects.export'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tempFile = tempnam(sys_get_temp_dir(), 'projects-export-test-');
    file_put_contents($tempFile, $response->streamedContent());

    try {
        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();

        expect($sheet->getHighestDataRow())->toBe(17);

        $headers = [];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($column = 1; $column <= $lastColumn; $column++) {
            $headers[$column] = $sheet->getCell(Coordinate::stringFromColumnIndex($column) . '1')->getValue();
        }

        $projectCodeColumn = array_search('Project Code', $headers, true);
        $projectNameColumn = array_search('Project Name', $headers, true);
        $scopeColumn = array_search('Scope', $headers, true);

        expect($projectCodeColumn)->not->toBeFalse()
            ->and($projectNameColumn)->not->toBeFalse()
            ->and($scopeColumn)->not->toBeFalse();

        expect($headers)->toContain('Project ID')
            ->and($headers)->not->toContain('Id')
            ->and($headers)->not->toContain('Business Unit Id')
            ->and($headers)->not->toContain('Sector Id');

        $contractBudgetColumn = array_search('Contract Budget', $headers, true);
        expect($contractBudgetColumn)->not->toBeFalse();

        $formulaLikeRow = null;
        for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
            if ($sheet->getCell(Coordinate::stringFromColumnIndex($projectCodeColumn) . $row)->getValue() === 'EXP-001') {
                $formulaLikeRow = $row;
                break;
            }
        }

        expect($formulaLikeRow)->not->toBeNull()
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($projectNameColumn) . $formulaLikeRow)->getValue())->toBe('=1+1')
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($projectNameColumn) . $formulaLikeRow)->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($scopeColumn) . $formulaLikeRow)->getValue())->toBe('Project scope 1')
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($contractBudgetColumn) . $formulaLikeRow)->getValue())->toBe(100000.0)
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($contractBudgetColumn) . $formulaLikeRow)->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.##');
    } finally {
        unlink($tempFile);
    }
});
