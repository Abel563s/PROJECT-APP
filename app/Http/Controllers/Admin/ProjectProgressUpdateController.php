<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectProgressUpdate;
use App\Support\ProjectOrganizationFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ProjectProgressUpdateController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filteredUpdatesQuery($request);

        $latestDataDate = (clone $query)->latest('data_date')->value('data_date');

        // KPI cards - weekly using latest data date only
        $kpiQuery = clone $query;
        if ($latestDataDate) {
            $kpiQuery->whereDate('data_date', $latestDataDate);
        }

        $revenueTotals = $kpiQuery->getQuery()
            ->reorder()
            ->selectRaw('
                COALESCE(SUM(revenue_planned_weekly), 0) as total_revenue_planned_weekly,
                COALESCE(SUM(revenue_actual_weekly), 0) as total_revenue_actual_weekly
            ')
            ->first();

        $totalRevenuePlannedWeekly = (float) $revenueTotals->total_revenue_planned_weekly;
        $totalRevenueActualWeekly = (float) $revenueTotals->total_revenue_actual_weekly;

        $spiQuery = clone $query;
        if ($latestDataDate) {
            $spiQuery->whereDate('data_date', $latestDataDate);
        }
        $allUpdates = $spiQuery->getQuery()->reorder()->get();
        $spiSum = 0.0;
        $spiCount = 0;
        foreach ($allUpdates as $u) {
            if ((float) $u->progress_planned > 0) {
                $spiSum += (float) $u->progress_actual / (float) $u->progress_planned;
                $spiCount++;
            }
        }
        $avgSpiWeekly = $spiCount > 0 ? ($spiSum / $spiCount) * 100 : 0;
        $updates = $query->latest()->paginate(15)->withQueryString();
        $projects = Project::orderBy('project_name')->get(['id', 'project_code', 'project_name']);

        return view('admin.progress-updates.index', array_merge(
            compact('updates', 'projects', 'totalRevenuePlannedWeekly', 'totalRevenueActualWeekly', 'avgSpiWeekly', 'latestDataDate'),
            ProjectOrganizationFilters::options($request)
        ));
    }

    public function export(Request $request)
    {
        $updates = $this->filteredUpdatesQuery($request)
            ->with('project')
            ->latest()
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Progress Updates');

        $updateFields = array_values(array_diff(
            Schema::getColumnListing((new ProjectProgressUpdate)->getTable()),
            ['id', 'project_id']
        ));
        $fields = array_merge(['project_code', 'project_custom_id', 'project_name'], $updateFields);

        foreach ($fields as $index => $field) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $header = $field === 'project_custom_id' ? 'Project ID' : Str::headline($field);
            $sheet->setCellValue($column.'1', $header);
            $sheet->getColumnDimension($column)->setWidth(24);
        }

        $table = (new ProjectProgressUpdate)->getTable();
        $numericTypes = ['integer', 'bigint', 'float', 'double', 'decimal', 'numeric'];
        $numericFields = array_values(array_filter(
            $updateFields,
            fn ($field) => in_array(Schema::getColumnType($table, $field), $numericTypes, true)
        ));

        foreach ($updates as $rowIndex => $update) {
            $row = $rowIndex + 2;
            $values = $update->getAttributes();
            $values['project_code'] = $update->project?->project_code;
            $values['project_custom_id'] = $update->project?->custom_id;
            $values['project_name'] = $update->project?->project_name;

            foreach ($fields as $index => $field) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $coordinate = $column.$row;
                $value = $values[$field] ?? null;

                if ($value === null) {
                    $sheet->setCellValue($coordinate, null);
                } elseif (in_array($field, $numericFields, true) && is_numeric($value)) {
                    $sheet->setCellValue($coordinate, (float) $value);
                    $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('#,##0.##');
                } else {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                }
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($fields));
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00515F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}".max(1, $updates->count() + 1));

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'Progress_Updates.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function filteredUpdatesQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $query = ProjectProgressUpdate::with('project.coordinators');
        ProjectOrganizationFilters::apply($query, $request);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('project', function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('project_sector') && $request->project_sector !== 'All Sectors') {
            $query->whereHas('project', function ($q) use ($request) {
                $q->where('project_type', $request->project_sector);
            });
        }

        if ($request->filled('data_date')) {
            $query->whereDate('data_date', $request->data_date);
        }

        return $query;
    }

    public function create()
    {
        $user = request()->user();
        abort_unless($user->isAdmin() || $user->isSuperadmin() || $user->isUser(), 403);
        $projects = $this->availableProjects($user);

        if (request()->has('partial')) {
            return view('admin.progress-updates.create-modal', compact('projects'));
        }

        return view('admin.progress-updates.create', compact('projects'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'project_id' => ['required', Rule::exists('projects', 'id')],
            'progress_planned' => 'required|numeric|min:0',
            'progress_actual' => 'required|numeric|min:0',
            'revenue_planned' => 'nullable|numeric|min:0',
            'revenue_actual' => 'nullable|numeric|min:0',
            'revenue_planned_weekly' => 'nullable|numeric|min:0',
            'revenue_actual_weekly' => 'nullable|numeric|min:0',
            'cost_planned' => 'nullable|numeric|min:0',
            'cost_actual' => 'nullable|numeric|min:0',
            'cost_planned_weekly' => 'nullable|numeric|min:0',
            'cost_actual_weekly' => 'nullable|numeric|min:0',
            'completion_date' => 'nullable|date',
            'data_date' => 'required|date',
            'top_constraints' => 'nullable|string',
            'client_issue' => 'nullable|string',
            'design_completion_approval' => 'nullable|string',
            'material_submittal_approval' => 'nullable|string',
            'material_delivery' => 'nullable|string',
            'labor' => 'nullable|string',
            'machinery_equipment' => 'nullable|string',
            'subcontractor' => 'nullable|string',
            'finance' => 'nullable|string',
            'operation_constraint' => 'nullable|string',
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorize('create', [ProjectProgressUpdate::class, $project]);

        ProjectProgressUpdate::create($validated);

        return redirect()->route('admin.progress-updates.index')->with('success', 'Progress update created successfully.');
    }

    public function show(ProjectProgressUpdate $progress_update)
    {
        if (request()->has('partial')) {
            return view('admin.progress-updates.show-modal', ['update' => $progress_update]);
        }

        return view('admin.progress-updates.show', ['update' => $progress_update]);
    }

    public function edit(ProjectProgressUpdate $progress_update)
    {
        $this->authorize('update', $progress_update);
        $projects = $this->availableProjects(request()->user());

        if (request()->has('partial')) {
            return view('admin.progress-updates.edit-modal', [
                'update' => $progress_update,
                'projects' => $projects,
            ]);
        }

        return view('admin.progress-updates.edit', [
            'update' => $progress_update,
            'projects' => $projects,
        ]);
    }

    public function update(Request $request, ProjectProgressUpdate $progress_update)
    {
        $this->authorize('update', $progress_update);

        $validated = $request->validate([
            'project_id' => ['required', Rule::exists('projects', 'id')],
            'progress_planned' => 'required|numeric|min:0',
            'progress_actual' => 'required|numeric|min:0',
            'revenue_planned' => 'nullable|numeric|min:0',
            'revenue_actual' => 'nullable|numeric|min:0',
            'revenue_planned_weekly' => 'nullable|numeric|min:0',
            'revenue_actual_weekly' => 'nullable|numeric|min:0',
            'cost_planned' => 'nullable|numeric|min:0',
            'cost_actual' => 'nullable|numeric|min:0',
            'cost_planned_weekly' => 'nullable|numeric|min:0',
            'cost_actual_weekly' => 'nullable|numeric|min:0',
            'completion_date' => 'nullable|date',
            'data_date' => 'nullable|date',
            'top_constraints' => 'nullable|string',
            'client_issue' => 'nullable|string',
            'design_completion_approval' => 'nullable|string',
            'material_submittal_approval' => 'nullable|string',
            'material_delivery' => 'nullable|string',
            'labor' => 'nullable|string',
            'machinery_equipment' => 'nullable|string',
            'subcontractor' => 'nullable|string',
            'finance' => 'nullable|string',
            'operation_constraint' => 'nullable|string',
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorize('update', $project);

        if (! $request->user()->isAdmin() && ! $request->user()->isSuperadmin()) {
            unset($validated['data_date']);
        }

        $progress_update->update($validated);

        return redirect()->route('admin.progress-updates.index')->with('success', 'Progress update updated successfully.');
    }

    public function destroy(ProjectProgressUpdate $progress_update)
    {
        $this->authorize('delete', $progress_update);

        $progress_update->delete();

        return redirect()->route('admin.progress-updates.index')->with('success', 'Progress update deleted successfully.');
    }

    private function availableProjects(\App\Models\User $user)
    {
        if ($user->isSuperadmin()) {
            return Project::orderBy('project_name')->get();
        }

        if ($user->isAdmin()) {
            return Project::where('business_unit_id', $user->business_unit_id)->orderBy('project_name')->get();
        }

        return $user->assignedProjects()->orderBy('project_name')->get();
    }
}
