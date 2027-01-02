<?php

use App\Models\Project;
use App\Models\ProjectProgressUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

it('exports all matching progress updates with project details', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $project = Project::create([
        'project_name' => 'Progress Export Project',
        'project_code' => 'PEP-001',
    ]);

    foreach (range(1, 17) as $number) {
        ProjectProgressUpdate::create([
            'project_id' => $project->id,
            'progress_planned' => 50,
            'progress_actual' => 45,
            'revenue_planned_weekly' => $number === 1 ? 100000 : 0,
            'data_date' => $number === 17 ? '2026-12-29' : '2026-12-30',
        ]);
    }

    $response = $this->actingAs($admin)
        ->get(route('admin.progress-updates.export', [
            'search' => 'Progress Export Project',
            'data_date' => '2026-12-30',
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tempFile = tempnam(sys_get_temp_dir(), 'progress-export-test-');
    file_put_contents($tempFile, $response->streamedContent());

    try {
        $sheet = IOFactory::load($tempFile)->getActiveSheet();
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $headers = [];

        for ($column = 1; $column <= $lastColumn; $column++) {
            $headers[$column] = $sheet->getCell(Coordinate::stringFromColumnIndex($column).'1')->getValue();
        }

        $weeklyRevenueColumn = array_search('Revenue Planned Weekly', $headers, true);
        $revenueRow = null;
        for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
            if ((float) $sheet->getCell(Coordinate::stringFromColumnIndex($weeklyRevenueColumn).$row)->getValue() === 100000.0) {
                $revenueRow = $row;
                break;
            }
        }

        expect($sheet->getHighestDataRow())->toBe(17)
            ->and($headers)->toContain('Project Code')
            ->and($headers)->toContain('Project ID')
            ->and($headers)->toContain('Project Name')
            ->and($weeklyRevenueColumn)->not->toBeFalse()
            ->and($revenueRow)->not->toBeNull()
            ->and($sheet->getCell(Coordinate::stringFromColumnIndex($weeklyRevenueColumn).$revenueRow)->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.##');
    } finally {
        unlink($tempFile);
    }
});
