<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnit;
use App\Models\ContractClause;
use App\Models\EotCategory;
use App\Models\EotEntry;
use App\Models\Issue;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\ProjectRiskPool;
use App\Models\ProjectImportBatch;
use App\Models\RiskCategory;
use App\Models\Sector;
use App\Support\ProjectOrganizationFilters;
use App\Support\ExcelExport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $businessUnitFilterId = ProjectOrganizationFilters::effectiveBusinessUnitId($request);
        $projects = $this->filteredProjectsQuery($request)->orderByDesc('baseline_start_date')->paginate(15)->withQueryString();

        $consultantTypes = Project::whereNotNull('consultant')
            ->where('consultant', '!=', '')
            ->distinct()
            ->orderBy('consultant')
            ->pluck('consultant');

        $businessUnits = BusinessUnit::active()->orderBy('name')->get(['id', 'name']);
        $sectors = Sector::active()
            ->when($businessUnitFilterId, fn ($sectors) => $sectors->where('business_unit_id', $businessUnitFilterId))
            ->orderBy('name')
            ->get(['id', 'business_unit_id', 'name']);

        return view('admin.projects.index', compact('projects', 'consultantTypes', 'businessUnits', 'sectors'));
    }

    public function export(Request $request)
    {
        $projects = $this->filteredProjectsQuery($request)
            ->orderByDesc('baseline_start_date')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Projects');

        $fields = array_values(array_diff(
            Schema::getColumnListing((new Project)->getTable()),
            ['id', 'business_unit_id', 'sector_id']
        ));
        $fields = array_merge($fields, ['business_unit_name', 'sector_name', 'coordinator_names']);

        foreach ($fields as $index => $field) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $header = $field === 'custom_id' ? 'Project ID' : Str::headline($field);
            $sheet->setCellValue($column.'1', $header);
            $sheet->getColumnDimension($column)->setWidth(24);
        }

        $numericFields = array_merge(['id'], array_keys(array_filter(
            (new Project)->getCasts(),
            fn ($cast) => in_array($cast, ['integer', 'int', 'real', 'float', 'double'], true)
                || str_starts_with($cast, 'decimal:')
        )));

        foreach ($projects as $rowIndex => $project) {
            $row = $rowIndex + 2;
            $values = $project->getAttributes();
            $values['business_unit_name'] = $project->businessUnit?->name;
            $values['sector_name'] = $project->sector?->name;
            $values['coordinator_names'] = $project->coordinators->pluck('name')->implode('; ');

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
        $sheet->setAutoFilter("A1:{$lastColumn}".max(1, $projects->count() + 1));

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            'Projects.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function filteredProjectsQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $request->validate([
            'business_unit_id' => ['nullable', 'integer', Rule::exists('business_units', 'id')],
            'sector_id' => ['nullable', 'integer', Rule::exists('sectors', 'id')],
        ]);

        $query = Project::with(['coordinators', 'businessUnit', 'sector']);
        $businessUnitFilterId = ProjectOrganizationFilters::effectiveBusinessUnitId($request);

        if ($businessUnitFilterId) {
            $query->where('business_unit_id', $businessUnitFilterId);
        }

        if ($request->filled('sector_id')) {
            $query->where('sector_id', $request->input('sector_id'));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('project_client', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_sector') && $request->project_sector !== 'All Sectors') {
            $query->where('project_type', $request->project_sector);
        }

        if ($request->filled('delivery_method') && $request->delivery_method !== 'All Methods') {
            $query->where('delivery_method', $request->delivery_method);
        }

        if ($request->filled('consultant_type') && $request->consultant_type !== 'All Types') {
            $query->where('consultancy_sector', $request->consultant_type);
        }

        if ($request->filled('budget_performance') && $request->budget_performance !== 'All') {
            if ($request->budget_performance === 'Above Budget') {
                $query->whereRaw('IFNULL(revised_budget_amount, 0) > IFNULL(contract_budget, 0)');
            } elseif ($request->budget_performance === 'Under Budget') {
                $query->whereRaw('IFNULL(revised_budget_amount, 0) < IFNULL(contract_budget, 0)');
            } elseif ($request->budget_performance === 'On Budget') {
                $query->whereRaw('IFNULL(revised_budget_amount, 0) = IFNULL(contract_budget, 0)');
            }
        }

        if ($request->filled('cost_performance') && $request->cost_performance !== 'All') {
            if ($request->cost_performance === 'Above Allowable Cost') {
                $query->whereRaw('IFNULL(cost_at_completion, 0) > IFNULL(total_allowable_cost, 0)');
            } elseif ($request->cost_performance === 'Below Allowable Cost') {
                $query->whereRaw('IFNULL(cost_at_completion, 0) < IFNULL(total_allowable_cost, 0)');
            } elseif ($request->cost_performance === 'Within Allowable Cost') {
                $query->whereRaw('IFNULL(cost_at_completion, 0) = IFNULL(total_allowable_cost, 0)');
            }
        }

        if ($request->filled('schedule_performance') && $request->schedule_performance !== 'All') {
            if ($request->schedule_performance === 'Not Started') {
                $query->whereNull('actual_start_date');
            } elseif ($request->schedule_performance === 'Behind Schedule') {
                $query->whereNotNull('actual_start_date')->whereNotNull('baseline_finish_date')->whereNotNull('baseline_start_date')->whereRaw('ABS(DATEDIFF(IFNULL(actual_finish_date, NOW()), actual_start_date)) - ABS(DATEDIFF(baseline_finish_date, baseline_start_date)) > 0');
            } elseif ($request->schedule_performance === 'Ahead of Schedule') {
                $query->whereNotNull('actual_start_date')->whereNotNull('baseline_finish_date')->whereNotNull('baseline_start_date')->whereRaw('ABS(DATEDIFF(IFNULL(actual_finish_date, NOW()), actual_start_date)) - ABS(DATEDIFF(baseline_finish_date, baseline_start_date)) < 0');
            } elseif ($request->schedule_performance === 'On Schedule') {
                $query->where(function ($q) {
                    $q->whereNotNull('actual_start_date')->whereNull('baseline_finish_date')
                        ->orWhereNotNull('actual_start_date')->whereNotNull('baseline_finish_date')->whereNotNull('baseline_start_date')->whereRaw('ABS(DATEDIFF(IFNULL(actual_finish_date, NOW()), actual_start_date)) - ABS(DATEDIFF(baseline_finish_date, baseline_start_date)) = 0');
                });
            }
        }

        if ($request->filled('project_status') && $request->project_status !== 'All') {
            $query->where('status', $request->project_status);
        }

        return $query;
    }

    public function create()
    {
        $this->authorize('create', Project::class);
        $coordinators = \App\Models\User::where('role', 'user')->orderBy('name')->get(['id', 'name', 'email']);
        $user = request()->user();
        $businessUnits = $user->isAdmin()
            ? BusinessUnit::whereKey($user->business_unit_id)->with('activeSectors')->get()
            : BusinessUnit::active()->with('activeSectors')->get();
        $selectedBusinessUnitId = $user->isAdmin() ? $user->business_unit_id : $businessUnits->first()?->id;
        $sectors = Sector::active()->where('business_unit_id', $selectedBusinessUnitId)->get();

        if (request()->has('partial')) {
            return view('admin.projects.create-modal', compact('coordinators', 'businessUnits', 'sectors', 'selectedBusinessUnitId'));
        }

        return view('admin.projects.create', compact('coordinators', 'businessUnits', 'sectors', 'selectedBusinessUnitId'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Project::class);
        $businessUnitId = $request->user()->isAdmin()
            ? $request->user()->business_unit_id
            : $request->input('business_unit_id');

        $validated = $request->validate([
            'business_unit_id' => $request->user()->isAdmin()
                ? 'prohibited'
                : ['nullable', 'exists:business_units,id'],
            'sector_id' => ['nullable', Rule::exists('sectors', 'id')->where(fn ($query) => $query->where('business_unit_id', $businessUnitId))],
            'project_code' => 'nullable|string',
            'project_name' => 'required|string',
            'status' => 'nullable|in:in progress,suspended,completed',
            'project_type' => 'nullable|in:Building,Fit-Out,Infrastructure,Water & Energy,Mixed (Bui/Road),Mixed (Bui/Fit-Out)',
            'delivery_method' => ['nullable', Rule::in([
                'DB', 'DBB', 'DB-LS', 'DB-ADM', 'DBB-ADM', 'DB-CP',
                'EPC Turnkey', 'PPP', 'BOT',
            ])],
            'contract_document_type' => 'nullable|in:PPA,FIDIC 1999,FIDIC 2017',
            'payment_modality' => 'nullable|in:Lump Sum,Unit Rate,Remeasurement,Cost Plus,Target Cost,Milestone',
            'project_client' => 'nullable|string',
            'consultant' => 'nullable|string',
            'consultancy_sector' => 'nullable|in:Government,Private,Client / Engineering Team',
            'scope' => 'nullable|string',
            'contract_budget' => 'nullable|numeric',
            'variation' => 'nullable|numeric',
            'supplementary' => 'nullable|numeric',
            'budget_at_completion' => 'nullable|numeric',
            'total_allowable_cost' => 'nullable|numeric',
            'cost_at_completion' => 'nullable|numeric',
            'revised_budget_amount' => 'nullable|numeric',
            'baseline_start_date' => 'nullable|date',
            'baseline_finish_date' => 'nullable|date',
            'actual_start_date' => 'nullable|date',
            'actual_finish_date' => 'nullable|date',
            'approved_eot' => 'nullable|date',
            'revision_number' => 'nullable|string',
            'closing_status' => 'nullable|in:FA Received,PA Received,PPA Received,Snag / Di-Snag,Waiting for PA,Not Completed',
            'ppa_received_at' => 'nullable|date',
            'pa_received_at' => 'nullable|date',
            'fa_received_at' => 'nullable|date',
            'coordinator_ids' => ['sometimes', 'array'],
            'coordinator_ids.*' => ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'user'))],
        ]);

        $validated['status'] = $validated['status'] ?? 'in progress';
        $validated['business_unit_id'] = $request->user()->isAdmin()
            ? $request->user()->business_unit_id
            : ($validated['business_unit_id'] ?? null);

        if (($validated['status'] ?? null) === 'in progress') {
            // An explicit In Progress selection clears completion data, even when
            // the edit modal submits an existing Actual Finish value.
            $validated['actual_finish_date'] = null;
        } elseif (! empty($validated['actual_finish_date'])) {
            $validated['status'] = 'completed';
        }

        DB::transaction(function () use ($validated) {
            $coordinatorIds = $validated['coordinator_ids'] ?? [];
            unset($validated['coordinator_ids']);

            $project = Project::create($validated);
            $project->coordinators()->sync($coordinatorIds);
        });

        return redirect()->route('admin.projects.index')->with('success', 'Project created successfully.');
    }

    public function analytics(Request $request)
    {
        $dataDate = $request->filled('data_date') ? $request->data_date : null;
        $selectedProjectId = $request->filled('project_id') ? $request->project_id : null;
        $selectedSector = $request->filled('sector') ? $request->sector : null;

        $availableUpdates = \App\Models\ProjectProgressUpdate::query();
        ProjectOrganizationFilters::apply($availableUpdates, $request);
        if ($selectedProjectId) {
            $availableUpdates->where('project_id', $selectedProjectId);
        }

        $effectiveDataDate = $dataDate;
        if (! $effectiveDataDate || ! (clone $availableUpdates)->whereDate('data_date', $effectiveDataDate)->exists()) {
            $effectiveDataDate = (clone $availableUpdates)->whereNotNull('data_date')->max('data_date');
        }

        $latestDataDate = (clone $availableUpdates)->whereNotNull('data_date')->latest('data_date')->value('data_date');

        $progressQueryDataDate = \App\Models\ProjectProgressUpdate::query()
            ->whereDate('project_progress_updates.data_date', $effectiveDataDate);
        ProjectOrganizationFilters::apply($progressQueryDataDate, $request);

        if ($selectedProjectId) {
            $progressQueryDataDate->where('project_progress_updates.project_id', $selectedProjectId);
        }

        $projectIdsWithUpdates = $progressQueryDataDate->distinct('project_id')->pluck('project_id');

        $allProjectUpdatesQuery = \App\Models\ProjectProgressUpdate::query();
        ProjectOrganizationFilters::apply($allProjectUpdatesQuery, $request);
        $allProjectIdsWithUpdates = $allProjectUpdatesQuery->distinct('project_id')->pluck('project_id');

        $projectsQuery = Project::query();
        ProjectOrganizationFilters::apply($projectsQuery, $request, true);
        if ($selectedProjectId) {
            $projectsQuery->where('id', $selectedProjectId);
        } elseif ($selectedSector) {
            $projectsQuery->where('project_type', $selectedSector);
        }
        if ($allProjectIdsWithUpdates->isNotEmpty()) {
            $projectsQuery->whereIn('id', $allProjectIdsWithUpdates);
        }
        $projects = $projectsQuery->get();

        $totalPortfolioValue = $projects->sum(fn ($p) => (float) $p->total_project_value);
        $totalAllowableCost = $projects->sum(fn ($p) => (float) $p->total_allowable_cost);
        $totalCostAtCompletion = $projects->sum(fn ($p) => (float) $p->cost_at_completion);
        $totalVariations = $projects->sum(fn ($p) => (float) $p->variation);

        $costVariance = $totalPortfolioValue - $totalCostAtCompletion;
        $avgScheduleVariance = $projects->count() > 0 ? $projects->avg(fn ($p) => $p->schedule_variance) : 0;

        $projectTypes = Project::whereIn('id', $allProjectIdsWithUpdates)
            ->when($selectedSector, fn ($q) => $q->where('project_type', $selectedSector))
            ->when($selectedProjectId, fn ($q) => $q->where('id', $selectedProjectId))
            ->groupBy('project_type')
            ->selectRaw('project_type, count(*) as count')
            ->pluck('count', 'project_type');

        $clientValues = Project::whereIn('id', $allProjectIdsWithUpdates)
            ->when($selectedSector, fn ($q) => $q->where('project_type', $selectedSector))
            ->when($selectedProjectId, fn ($q) => $q->where('id', $selectedProjectId))
            ->whereNotNull('project_client')
            ->selectRaw('project_client, sum(contract_budget + variation + supplementary) as total_value')
            ->groupBy('project_client')
            ->pluck('total_value', 'project_client');

        $sectorValues = Project::whereIn('id', $allProjectIdsWithUpdates)
            ->when($selectedSector, fn ($q) => $q->where('project_type', $selectedSector))
            ->when($selectedProjectId, fn ($q) => $q->where('id', $selectedProjectId))
            ->whereNotNull('project_type')
            ->groupBy('project_type')
            ->selectRaw('project_type, count(*) as project_count')
            ->pluck('project_count', 'project_type');

        $puBaseScurve = function () use ($allProjectIdsWithUpdates) {
            return \App\Models\ProjectProgressUpdate::query()->whereIn('project_id', $allProjectIdsWithUpdates);
        };

        $puBase = function () use ($effectiveDataDate, $selectedProjectId, $selectedSector, $allProjectIdsWithUpdates) {
            $q = \App\Models\ProjectProgressUpdate::query()
                ->whereDate('project_progress_updates.data_date', $effectiveDataDate)
                ->whereIn('project_progress_updates.project_id', $allProjectIdsWithUpdates);
            if ($selectedProjectId) {
                $q->where('project_progress_updates.project_id', $selectedProjectId);
            } elseif ($selectedSector) {
                $q->whereHas('project', fn ($pq) => $pq->where('project_type', $selectedSector));
            }

            return $q;
        };

        $totalProjectsFromUpdates = $puBase()->select('project_id')->distinct()->count('project_id');

        $allProjectsWithUpdates = \App\Models\ProjectProgressUpdate::query()
            ->join('projects', 'project_progress_updates.project_id', '=', 'projects.id')
            ->whereIn('project_progress_updates.project_id', $allProjectIdsWithUpdates)
            ->select('projects.id', 'projects.project_code', 'projects.project_name')
            ->distinct()
            ->orderBy('projects.project_code');

        if ($selectedProjectId) {
            $allProjectsWithUpdates = $allProjectsWithUpdates->where('project_progress_updates.project_id', $selectedProjectId);
        } elseif ($selectedSector) {
            $allProjectsWithUpdates = $allProjectsWithUpdates->where('projects.project_type', $selectedSector);
        }

        $allProjectsWithUpdates = $allProjectsWithUpdates->get();
        $totalRevenuePlanned = $puBase()->sum('revenue_planned');
        $totalRevenueActual = $puBase()->sum('revenue_actual');
        $totalCostActual = $puBase()->sum('cost_actual');
        $totalCostPlanned = $puBase()->sum('cost_planned');

        $sectorBreakdown = $puBase()->select('projects.project_type')
            ->join('projects', 'project_progress_updates.project_id', '=', 'projects.id')
            ->groupBy('projects.project_type')
            ->selectRaw('projects.project_type, count(distinct project_progress_updates.project_id) as count')
            ->pluck('count', 'projects.project_type');

        $evmData = $puBase()->selectRaw('
                projects.project_code,
                projects.project_name,
                SUM(project_progress_updates.revenue_planned) as total_pv,
                SUM(project_progress_updates.revenue_actual) as total_ev,
                SUM(project_progress_updates.cost_actual) as total_ac,
                SUM(project_progress_updates.cost_planned) as total_cost_planned
            ')
            ->join('projects', 'project_progress_updates.project_id', '=', 'projects.id')
            ->groupBy('project_progress_updates.project_id', 'projects.project_code', 'projects.project_name')
            ->orderBy('total_pv', 'desc')
            ->get();

        $sCurveData = $puBaseScurve()->whereNotNull('data_date')->with('project')
            ->orderBy('data_date', 'asc')
            ->get()
            ->groupBy('data_date')
            ->map(function ($updates) {
                $spiValues = $updates->filter(fn ($u) => $u->progress_planned > 0)->map(fn ($u) => ($u->progress_actual / $u->progress_planned) * 100);
                $cpiValues = $updates->filter(fn ($u) => $u->cost_actual > 0)->map(fn ($u) => $u->cost_planned / $u->cost_actual);
                $dateSource = $updates->first()->data_date ?: $updates->first()->created_at;

                return [
                    'date' => $dateSource ? \Carbon\Carbon::parse($dateSource)->format('M d, Y') : null,
                    'spi' => $spiValues->isNotEmpty() ? round($spiValues->avg(), 2) : 0,
                    'cpi' => $cpiValues->isNotEmpty() ? round($cpiValues->avg(), 2) : 0,
                    'count' => $updates->count(),
                ];
            })
            ->values();

        $latestSpi = null;
        $latestCpi = null;
        $spiTrend = 'stable';
        $cpiTrend = 'stable';
        if ($sCurveData->count() > 0) {
            $allUpdates = $sCurveData->sortBy('date');
            $latest = $allUpdates->last();
            $previous = $allUpdates->count() > 1 ? $allUpdates->slice(-2, 1)->first() : null;
            if ($latest) {
                $latestSpi = $latest['spi'];
                $latestCpi = $latest['cpi'];

                if ($previous) {
                    if ($latestSpi > $previous['spi']) {
                        $spiTrend = 'improving';
                    } elseif ($latestSpi < $previous['spi']) {
                        $spiTrend = 'declining';
                    }

                    if ($latestCpi > $previous['cpi']) {
                        $cpiTrend = 'improving';
                    } elseif ($latestCpi < $previous['cpi']) {
                        $cpiTrend = 'declining';
                    }
                }
            }
        }

        $latestProgressUpdates = $puBase()->select(
            'project_progress_updates.project_id',
            'projects.project_type',
            'projects.revised_budget_amount',
            'projects.contract_budget',
            'projects.variation',
            'projects.supplementary',
            'projects.consultancy_sector',
            'project_progress_updates.progress_planned',
            'project_progress_updates.progress_actual',
            'project_progress_updates.cost_planned',
            'project_progress_updates.cost_actual'
        )
            ->join('projects', 'project_progress_updates.project_id', '=', 'projects.id')
            ->orderByDesc('project_progress_updates.created_at')
            ->get()
            ->unique('project_id')
            ->values()
            ->map(function ($item) {
                $revised = (float) ($item->revised_budget_amount ?? 0);
                $budget = $revised > 0
                    ? $revised
                    : (float) ($item->contract_budget ?? 0)
                        + (float) ($item->variation ?? 0)
                        + (float) ($item->supplementary ?? 0);
                $item->budget_amount = $budget;

                return $item;
            });

        $avgWeightedSpi = 0;
        $avgWeightedCpi = 0;
        $sectorWeightedSpi = collect();
        $sectorWeightedCpi = collect();

        if ($latestProgressUpdates->isNotEmpty()) {
            $totalBudget = $latestProgressUpdates->sum(fn ($u) => $u->budget_amount);

            if ($totalBudget > 0) {
                $weightedSpiSum = 0;
                $weightedCpiSum = 0;
                $sectorSpi = [];
                $sectorCpi = [];

                foreach ($latestProgressUpdates as $update) {
                    $weight = $update->budget_amount / $totalBudget;

                    $spi = $update->progress_planned > 0
                        ? ($update->progress_actual / $update->progress_planned) * 100
                        : 0;
                    $cpi = $update->cost_actual > 0
                        ? $update->cost_planned / $update->cost_actual
                        : 0;

                    $weightedSpiSum += $spi * $weight;
                    $weightedCpiSum += $cpi * $weight;

                    $sector = $update->project_type ?: 'Unspecified';
                    $sectorSpi[$sector] = ($sectorSpi[$sector] ?? 0) + ($spi * $weight);
                    $sectorCpi[$sector] = ($sectorCpi[$sector] ?? 0) + ($cpi * $weight);
                }

                $avgWeightedSpi = $weightedSpiSum;
                $avgWeightedCpi = $weightedCpiSum;
                $sectorWeightedSpi = collect($sectorSpi)->sortDesc();
                $sectorWeightedCpi = collect($sectorCpi)->sortDesc();
            }
        }

        $schedulePerformanceData = $puBase()->select(
            'project_progress_updates.project_id',
            'projects.project_code',
            'projects.project_name',
            'project_progress_updates.progress_planned',
            'project_progress_updates.progress_actual',
            'project_progress_updates.created_at as latest_update'
        )
            ->join('projects', 'project_progress_updates.project_id', '=', 'projects.id')
            ->whereIn('projects.status', ['in progress', 'in_progress'])
            ->orderByDesc('project_progress_updates.created_at')
            ->get()
            ->unique('project_id')
            ->values()
            ->map(function ($item) {
                $planned = round($item->progress_planned, 1);
                $actual = round($item->progress_actual, 1);
                $variance = $actual - $planned;

                return [
                    'project_code' => $item->project_code,
                    'project_name' => $item->project_name,
                    'planned' => $planned,
                    'actual' => $actual,
                    'variance' => $variance,
                    'latest_update' => $item->latest_update,
                ];
            })
            ->values()
            ->sortByDesc('planned')
            ->values();

        return view('admin.projects.analytics', compact(
            'totalPortfolioValue',
            'totalAllowableCost',
            'totalCostAtCompletion',
            'totalVariations',
            'costVariance',
            'avgScheduleVariance',
            'projectTypes',
            'clientValues',
            'sectorValues',
            'projects',
            'totalProjectsFromUpdates',
            'totalRevenuePlanned',
            'totalRevenueActual',
            'totalCostActual',
            'totalCostPlanned',
            'sectorBreakdown',
            'evmData',
            'sCurveData',
            'schedulePerformanceData',
            'avgWeightedSpi',
            'avgWeightedCpi',
            'sectorWeightedSpi',
            'sectorWeightedCpi',
            'dataDate',
            'effectiveDataDate',
            'latestDataDate',
            'allProjectsWithUpdates',
            'selectedProjectId',
            'selectedSector'
        ) + ProjectOrganizationFilters::options($request));
    }

    public function show(Project $project)
    {
        if (request()->has('partial')) {
            return view('admin.projects.show-modal', compact('project'));
        }

        return view('admin.projects.show', compact('project'));
    }

    public function edit(Project $project)
    {
        $this->authorize('update', $project);
        $coordinators = \App\Models\User::where('role', 'user')->orderBy('name')->get(['id', 'name', 'email']);
        $user = request()->user();
        $businessUnits = $user->isAdmin()
            ? BusinessUnit::whereKey($project->business_unit_id ?? $user->business_unit_id)->with('activeSectors')->get()
            : BusinessUnit::active()->with('activeSectors')->get();
        $selectedBusinessUnitId = $project->business_unit_id
            ?? ($user->isAdmin() ? $user->business_unit_id : $businessUnits->first()?->id);
        $sectors = Sector::active()->where('business_unit_id', $selectedBusinessUnitId)->get();

        if (request()->has('partial')) {
            return view('admin.projects.edit-modal', compact('project', 'coordinators', 'businessUnits', 'sectors', 'selectedBusinessUnitId'));
        }

        return view('admin.projects.edit', compact('project', 'coordinators', 'businessUnits', 'sectors', 'selectedBusinessUnitId'));
    }

    public function update(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        if ($request->exists('coordinator_ids') && ! $request->user()->isAdmin()) {
            abort(403, 'Only Admin can change project assignments.');
        }

        $user = $request->user();
        $businessUnitId = $user->isAdmin()
            ? ($project->business_unit_id ?? $user->business_unit_id)
            : ($user->isSuperadmin() ? $request->input('business_unit_id', $project->business_unit_id) : $project->business_unit_id);

        $validated = $request->validate([
            'business_unit_id' => $user->isAdmin() || $user->isSuperadmin()
                ? ($user->isAdmin() ? 'prohibited' : ['nullable', 'exists:business_units,id'])
                : 'prohibited',
            'sector_id' => [
                $user->isAdmin() || $user->isSuperadmin() ? 'nullable' : 'prohibited',
                Rule::exists('sectors', 'id')->where(fn ($query) => $query->where('business_unit_id', $businessUnitId)),
            ],
            'project_code' => 'nullable|string',
            'project_name' => 'required|string',
            'status' => 'nullable|in:in progress,suspended,completed',
            'project_type' => 'nullable|in:Building,Fit-Out,Infrastructure,Water & Energy,Mixed (Bui/Road),Mixed (Bui/Fit-Out)',
            'delivery_method' => ['nullable', Rule::in([
                'DB', 'DBB', 'DB-LS', 'DB-ADM', 'DBB-ADM', 'DB-CP',
                'EPC Turnkey', 'PPP', 'BOT',
            ])],
            'contract_document_type' => 'nullable|in:PPA,FIDIC 1999,FIDIC 2017',
            'payment_modality' => 'nullable|in:Lump Sum,Unit Rate,Remeasurement,Cost Plus,Target Cost,Milestone',
            'project_client' => 'nullable|string',
            'consultant' => 'nullable|string',
            'consultancy_sector' => 'nullable|in:Government,Private,Client / Engineering Team',
            'scope' => 'nullable|string',
            'contract_budget' => 'nullable|numeric',
            'variation' => 'nullable|numeric',
            'supplementary' => 'nullable|numeric',
            'budget_at_completion' => 'nullable|numeric',
            'total_allowable_cost' => 'nullable|numeric',
            'cost_at_completion' => 'nullable|numeric',
            'revised_budget_amount' => 'nullable|numeric',
            'baseline_start_date' => 'nullable|date',
            'baseline_finish_date' => 'nullable|date',
            'actual_start_date' => 'nullable|date',
            'actual_finish_date' => 'nullable|date',
            'approved_eot' => 'nullable|date',
            'revision_number' => 'nullable|string',
            'closing_status' => 'nullable|in:FA Received,PA Received,PPA Received,Snag / Di-Snag,Waiting for PA,Not Completed',
            'ppa_received_at' => 'nullable|date',
            'pa_received_at' => 'nullable|date',
            'fa_received_at' => 'nullable|date',
            'coordinator_ids' => ['sometimes', 'array'],
            'coordinator_ids.*' => ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'user'))],
        ]);

        if (($validated['status'] ?? null) === 'in progress') {
            $validated['actual_finish_date'] = null;
        } elseif (! empty($validated['actual_finish_date'])) {
            $validated['status'] = 'completed';
        }

        if ($user->isAdmin()) {
            $validated['business_unit_id'] = $project->business_unit_id ?? $user->business_unit_id;
        } elseif ($user->isSuperadmin()) {
            $validated['business_unit_id'] = $validated['business_unit_id'] ?? $project->business_unit_id;
        } else {
            unset($validated['business_unit_id'], $validated['sector_id']);
        }

        $coordinatorIds = $validated['coordinator_ids'] ?? null;
        unset($validated['coordinator_ids']);

        DB::transaction(function () use ($project, $validated, $coordinatorIds, $request) {
            $project->update($validated);
            if ($request->user()->isAdmin() && $request->exists('coordinator_ids')) {
                $project->coordinators()->sync($coordinatorIds ?? []);
            }
        });

        return redirect()->route('admin.projects.index')->with('success', 'Project updated successfully.');
    }

    public function closeoutIndex(Request $request)
    {
        $query = Project::query();
        ProjectOrganizationFilters::apply($query, $request, true);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%");
            });
        }

        $projects = $query->latest()->paginate(15)->withQueryString();

        return view('admin.projects.closeout_index', compact('projects') + ProjectOrganizationFilters::options($request));
    }

    public function closeoutShow(Project $project)
    {
        return view('admin.projects.closeout', compact('project'));
    }

    public function rorIndex()
    {
        return view('admin.projects.ror');
    }

    public function sepIndex()
    {
        return view('admin.projects.sep');
    }

    public function riskIndex(Request $request)
    {
        $risks = $this->riskProjectsQuery($request)->orderBy('project_code')->get()->toArray();
        $projectOptionsQuery = Project::query()->where('status', 'in progress')->orderBy('project_code');
        ProjectOrganizationFilters::apply($projectOptionsQuery, $request, true);
        $projects = $projectOptionsQuery->get()->toArray();
        $riskTypes = ['Contractual', 'Design', 'Environmental', 'Financial', 'Legal', 'Occupational Health & Safety (OHS)', 'Operational', 'Procurement', 'Quality'];

        return view('admin.projects.risk', compact('risks', 'projects', 'riskTypes') + ProjectOrganizationFilters::options($request));
    }

    public function exportRiskIndex(Request $request)
    {
        $projects = $this->riskProjectsQuery($request)->orderBy('project_code')->get();
        $columns = [
            'custom_id' => ['label' => 'Project ID'],
            'project_code' => ['label' => 'Project Code'],
            'project_name' => ['label' => 'Project Name'],
            'project_client' => ['label' => 'Client'],
            'total_risk' => ['label' => 'Total Risks', 'numeric' => true],
            'threat_risk' => ['label' => 'Threats', 'numeric' => true],
            'opportunity_risk' => ['label' => 'Opportunities', 'numeric' => true],
            'open_risk' => ['label' => 'Open Risks', 'numeric' => true],
            'in_progress_risk' => ['label' => 'Issues In Progress', 'numeric' => true],
            'closed_risk' => ['label' => 'Resolved', 'numeric' => true],
        ];
        $rows = $projects->map(fn (Project $project) => $project->toArray());

        return ExcelExport::download('Project_Risk_Registry.xlsx', 'Project Risks', $columns, $rows);
    }

    private function riskProjectsQuery(Request $request)
    {
        $query = Project::query()->where('status', 'in progress')
            ->withCount('risks as total_risk')
            ->withCount(['risks as threat_risk' => fn ($q) => $q->where('risk_type', 'Threat')])
            ->withCount(['risks as opportunity_risk' => fn ($q) => $q->where('risk_type', 'Opportunity')])
            ->withCount(['risks as open_risk' => fn ($q) => $q->where('action_status', 'Risk')])
            ->withCount(['risks as in_progress_risk' => fn ($q) => $q->where('action_status', 'Issue')])
            ->withCount(['risks as closed_risk' => fn ($q) => $q->where('action_status', 'Issue resolved')]);
        ProjectOrganizationFilters::apply($query, $request, true);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('project_client', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_id') && $request->project_id !== 'all') {
            $query->where('id', $request->project_id);
        }

        if ($request->filled('impact') && $request->impact !== 'all') {
            $scoreRanges = [
                'Low' => [1, 4],
                'Medium' => [5, 9],
                'High' => [10, 16],
                'Extreme' => [17, 25],
            ];
            if (isset($scoreRanges[$request->impact])) {
                [$minimum, $maximum] = $scoreRanges[$request->impact];
                $query->whereHas('risks', fn ($q) => $q->whereRaw('likelihood * severity between ? and ?', [$minimum, $maximum]));
            }
        }

        if ($request->filled('risk_type') && $request->risk_type !== 'all') {
            $query->whereHas('risks', fn ($q) => $q->where('risk_category', $request->risk_type));
        }

        if ($request->filled('risk_status') && $request->risk_status !== 'all') {
            $query->whereHas('risks', fn ($q) => $q->where('action_status', $request->risk_status));
        }

        return $query;
    }

    public function riskManage(Project $project)
    {
        abort_unless(request()->user()->isAdmin() || request()->user()->isSuperadmin() || request()->user()->canManageProject($project), 403);

        if ($project->status !== 'in progress') {
            return redirect()->route('admin.projects.risk.index')->with('error', 'Risk management is only available for projects with "In Progress" status.');
        }

        $canManageProject = request()->user()->canManageProject($project);
        $project->load('coordinators');
        $risks = ProjectRisk::where('project_id', $project->id);

        if (request()->filled('search')) {
            $search = request('search');
            $risks->where(function ($q) use ($search) {
                $q->where('risk_name', 'like', "%{$search}%")
                    ->orWhere('risk_description', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%")
                    ->orWhere('risk_owner', 'like', "%{$search}%");
            });
        }

        if (request()->filled('risk_category') && request('risk_category') !== '') {
            $risks->where('risk_category', request('risk_category'));
        }

        if (request()->filled('risk_type') && request('risk_type') !== '') {
            $risks->where('risk_type', request('risk_type'));
        }

        if (request()->filled('risk_level') && request('risk_level') !== '') {
            $level = request('risk_level');
            match ($level) {
                'Extreme' => $risks->whereRaw('likelihood * severity >= 17'),
                'High' => $risks->whereRaw('likelihood * severity >= 10 AND likelihood * severity < 17'),
                'Medium' => $risks->whereRaw('likelihood * severity >= 5 AND likelihood * severity < 10'),
                'Low' => $risks->whereRaw('likelihood * severity < 5'),
                default => null,
            };
        }

        if (request()->filled('risk_urgency') && request('risk_urgency') !== '') {
            $risks->where('risk_urgency', request('risk_urgency'));
        }

        if (request()->filled('action_status') && request('action_status') !== '') {
            $risks->where('action_status', request('action_status'));
        }

        if (request()->filled('materialized_date') && request('materialized_date') !== '') {
            $risks->whereDate('materialized_date', request('materialized_date'));
        }

        $risks = $risks->latest()->paginate(15)->withQueryString();
        $stats = [
            'total' => ProjectRisk::where('project_id', $project->id)->count(),
            'risk' => ProjectRisk::where('project_id', $project->id)->where('action_status', 'Risk')->count(),
            'issue' => ProjectRisk::where('project_id', $project->id)->where('action_status', 'Issue')->count(),
            'resolved' => ProjectRisk::where('project_id', $project->id)->where('action_status', 'Issue resolved')->count(),
            'extreme' => ProjectRisk::where('project_id', $project->id)->whereRaw('likelihood * severity >= 17')->count(),
            'high' => ProjectRisk::where('project_id', $project->id)->whereRaw('likelihood * severity >= 10 AND likelihood * severity < 17')->count(),
            'medium' => ProjectRisk::where('project_id', $project->id)->whereRaw('likelihood * severity >= 5 AND likelihood * severity < 10')->count(),
            'low' => ProjectRisk::where('project_id', $project->id)->whereRaw('likelihood * severity < 5')->count(),
        ];

        $riskCategories = array_merge(
            ['Contractual', 'Design', 'Environmental', 'Financial', 'Legal', 'Occupational Health & Safety (OHS)', 'Operational', 'Procurement', 'Quality'],
            ProjectRiskPool::availableCategories()
        );

        return view('admin.projects.risk.manage', compact('project', 'risks', 'stats', 'canManageProject', 'riskCategories'));
    }

    public function riskCreateModal(Project $project)
    {
        abort_unless(auth()->user()->canManageProject($project), 403);

        $poolTypes = ProjectRiskPool::RISK_TYPES;
        $eotOptions = $this->riskEotOptions();
        $contractClauses = ContractClause::orderBy('row_number')->get(['id', 'item', 'planner_explanation', 'row_number']);

        return view('admin.projects.risk.create-modal', compact('project', 'poolTypes', 'eotOptions', 'contractClauses'))->render();
    }

    /**
     * Return type-specific categories or the risks for a selected type/category.
     */
    public function poolRisksByCategory(Request $request, Project $project)
    {
        abort_unless(auth()->user()->canManageProject($project), 403);

        $validated = $request->validate([
            'risk_type' => ['required', Rule::in(ProjectRiskPool::RISK_TYPES)],
            'category' => ['nullable', 'string', 'max:255'],
        ]);
        $query = ProjectRiskPool::query()->where('risk_type', $validated['risk_type']);
        if (empty($validated['category'])) {
            $eligibleCategoryNames = RiskCategory::query()
                ->active()
                ->where(function ($categoryQuery) use ($validated) {
                    $categoryQuery->whereNull('risk_type')
                        ->orWhere('risk_type', $validated['risk_type']);
                })
                ->pluck('name');
            $assignedCategories = RiskCategory::query()
                ->active()
                ->where('risk_type', $validated['risk_type'])
                ->ordered()
                ->pluck('name')
                ->all();
            $poolCategories = ProjectRiskPool::query()
                ->where('risk_type', $validated['risk_type'])
                ->whereIn('risk_category', $eligibleCategoryNames)
                ->distinct()
                ->pluck('risk_category')
                ->all();

            $categoryNames = collect($assignedCategories)
                ->merge($poolCategories)
                ->unique()
                ->values();

            return response()->json(RiskCategory::query()
                ->active()
                ->whereIn('name', $categoryNames)
                ->ordered()
                ->pluck('name')
                ->values());
        }

        $category = RiskCategory::query()
            ->active()
            ->where('name', $validated['category'])
            ->first();
        abort_if(
            ! $category
                || ($category->risk_type !== null && $category->risk_type !== $validated['risk_type']),
            422,
            'The selected category is not available for this risk type.'
        );

        $risks = $query->where('risk_category', $validated['category'])->ordered()->get();

        return response()->json($risks->map(fn ($r) => [
            'risk_id' => $r->risk_id,
            'specific_risk' => $r->specific_risk,
            'detailed_risk_explanation' => $r->detailed_risk_explanation,
            'impact_on_timeline' => $r->impact_on_timeline,
            'impact_on_timeline_description' => $r->impact_on_timeline_description,
            'impact_on_cost' => $r->impact_on_cost,
            'impact_on_cost_description' => $r->impact_on_cost_description,
            'overall_impact_level' => $r->overall_impact_level,
            'impact_on_quality_description' => $r->impact_on_quality_description,
            'other_potential_impact' => $r->other_potential_impact,
            'risk_category' => $r->risk_category,
            'risk_type' => $r->risk_type,
        ])->values());
    }

    public function riskStore(Request $request, Project $project)
    {
        abort_unless($request->user()->canManageProject($project), 403);
        abort_unless($project->status === 'in progress', 403);

        $validated = $request->validate([
            'risk_category' => ['nullable', 'string', 'max:255'],
            'pool_risk_category' => ['nullable', 'string', 'max:255', 'required_with:pool_risk_id'],
            'pool_risk_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::exists('project_risk_pools', 'risk_id')
                    ->where('risk_type', $request->input('risk_type'))
                    ->where('risk_category', $request->input('pool_risk_category')),
            ],
            'eot_category_id' => ['nullable', 'integer', Rule::exists('eot_categories', 'id')],
            'eot_entry_id' => [
                'nullable',
                'integer',
                Rule::exists('eot_entries', 'id')->where('eot_category_id', $request->input('eot_category_id')),
            ],
            'detail_reason_for_eot' => 'nullable|string',
            'project_case_event_description' => 'nullable|string',
            'reference_contract_clause_no' => 'nullable|string|max:255',
            'contract_document_type' => ['nullable', Rule::in(['PPA', 'FIDIC Yellow', 'FIDIC Red', 'FIDIC Silver'])],
            'project_contract_clause' => 'nullable|string|max:255',
            'affected_activities' => 'nullable|string',
            'itc_notification_status' => ['nullable', Rule::in(['Submitted', 'Not Submitted'])],
            'itc_notification_date' => ['nullable', 'date'],
            'eot_status' => ['nullable', Rule::in(['Submitted', 'Not Submitted', 'Agreed', 'Rejected', 'Approved'])],
            'eot_submitted_date' => ['nullable', 'date'],
            'eot_response_date' => 'nullable|date',
            'eot_requested_days' => 'nullable|integer|min:0',
            'eot_approved_days' => 'nullable|integer|min:0',
            'activity' => 'nullable|string',
            'risk_type' => ['nullable', 'string', 'max:255', Rule::in(ProjectRiskPool::RISK_TYPES)],
            'risk_name' => 'nullable|string|max:255',
            'risk_description' => 'nullable|string',
            'likelihood' => 'nullable|integer|between:1,5',
            'severity' => 'nullable|integer|between:1,5',
            'intent_to_claim' => 'nullable|boolean',
            'most_likely_cost_impact' => 'nullable|numeric|min:0',
            'most_likely_time_impact' => 'nullable|integer|min:0',
            'most_likely_quality_impact_description' => 'nullable|string',
            'time_impact_unit' => ['nullable', Rule::in(['Day', 'Week', 'Month'])],
            'resolution_by' => 'nullable|string|max:255',
            'risk_frequency' => ['nullable', Rule::in(['One Time', 'Fixed Duration', 'Recurring'])],
            'impact_date' => 'nullable|date',
            'risk_urgency' => ['nullable', Rule::in(['Very Urgent', 'Urgent', 'Moderate', 'Low'])],
            'existing_control' => 'nullable|string',
            'residual_risk' => 'nullable|string',
            'response_strategy' => ['nullable', Rule::in(ProjectRisk::RESPONSE_STRATEGIES[$request->input('risk_type')] ?? [])],
            'mitigation_plan' => 'nullable|string',
            'contingency_plan' => 'nullable|string',
            'owner_name' => 'nullable|string|max:255',
            'action_owner' => 'nullable|string|max:255',
            'planned_action_date' => 'nullable|date',
            'last_review_date' => 'nullable|date',
            'tracking_comments' => 'nullable|string',
            'action_status' => ['nullable', Rule::in(ProjectRisk::ACTION_STATUSES)],
            'actual_action_date' => 'nullable|date',
            'materialized_date' => 'nullable|date',
            'exposure_unit' => ['nullable', Rule::in(['Day', 'Week', 'Month'])],
            'recommendation' => 'nullable|string',
        ]);

        $validated['project_id'] = $project->id;
        $validated['created_by'] = $request->user()->id;
        $validated['date_last_updated'] = now()->toDateString();
        $validated['intent_to_claim'] = $validated['intent_to_claim'] ?? false;
        $validated['risk_name'] = ! empty($validated['pool_risk_id'])
            ? ProjectRiskPool::query()
                ->where('risk_id', $validated['pool_risk_id'])
                ->where('risk_type', $validated['risk_type'])
                ->where('risk_category', $validated['pool_risk_category'])
                ->value('specific_risk')
            : ($validated['risk_name'] ?: \Illuminate\Support\Str::limit($validated['activity'], 255));
        $validated['exposure'] = ProjectRisk::calculateExposureDays(
            $validated['materialized_date'] ?? null,
            $validated['actual_action_date'] ?? null
        );
        if (! $validated['intent_to_claim']) {
            $validated['eot_entry_id'] = null;
            $validated = $this->clearEotClaimTracking($validated);
        } else {
            $validated = $this->clearUnavailableEotDates($validated);
        }
        unset($validated['eot_category_id']);
        ProjectRisk::create($validated);

        return redirect()->route('admin.projects.risk.manage', $project)->with('success', 'Risk created successfully.');
    }

    public function riskViewModal(ProjectRisk $risk)
    {
        $risk->load('eotEntry.baseOfRisk');
        $poolRisk = $risk->pool_risk_id
            ? ProjectRiskPool::where('risk_id', $risk->pool_risk_id)->first()
            : null;

        return view('admin.projects.risk.view-modal', compact('risk', 'poolRisk'))->render();
    }

    public function riskEditModal(ProjectRisk $risk)
    {
        $this->authorizeRiskMutation($risk);
        $poolTypes = ProjectRiskPool::RISK_TYPES;
        $eotOptions = $this->riskEotOptions($risk);
        $contractClauses = ContractClause::orderBy('row_number')->get(['id', 'item', 'planner_explanation', 'row_number']);
        $risk->load('eotEntry');
        $poolRisk = $risk->pool_risk_id
            ? ProjectRiskPool::where('risk_id', $risk->pool_risk_id)->first()
            : null;

        return view('admin.projects.risk.edit-modal', compact('risk', 'poolTypes', 'eotOptions', 'contractClauses', 'poolRisk'))->render();
    }

    public function riskUpdate(Request $request, ProjectRisk $risk)
    {
        $this->authorizeRiskMutation($risk);

        $validated = $request->validate([
            'risk_category' => ['nullable', 'string', 'max:255'],
            'pool_risk_category' => ['nullable', 'string', 'max:255'],
            'pool_risk_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::exists('project_risk_pools', 'risk_id')
                    ->where('risk_type', $request->input('risk_type'))
                    ->where('risk_category', $request->input('pool_risk_category')),
            ],
            'eot_category_id' => ['nullable', 'integer', Rule::exists('eot_categories', 'id')],
            'eot_entry_id' => [
                'nullable',
                'integer',
                Rule::exists('eot_entries', 'id')->where('eot_category_id', $request->input('eot_category_id')),
            ],
            'detail_reason_for_eot' => 'nullable|string',
            'project_case_event_description' => 'nullable|string',
            'reference_contract_clause_no' => 'nullable|string|max:255',
            'contract_document_type' => ['nullable', Rule::in(['PPA', 'FIDIC Yellow', 'FIDIC Red', 'FIDIC Silver'])],
            'project_contract_clause' => 'nullable|string|max:255',
            'affected_activities' => 'nullable|string',
            'itc_notification_status' => ['nullable', Rule::in(['Submitted', 'Not Submitted'])],
            'itc_notification_date' => ['nullable', 'date'],
            'eot_status' => ['nullable', Rule::in(['Submitted', 'Not Submitted', 'Agreed', 'Rejected', 'Approved'])],
            'eot_submitted_date' => ['nullable', 'date'],
            'eot_response_date' => 'nullable|date',
            'eot_requested_days' => 'nullable|integer|min:0',
            'eot_approved_days' => 'nullable|integer|min:0',
            'activity' => 'nullable|string',
            'risk_type' => ['nullable', 'string', 'max:255', Rule::in(ProjectRiskPool::RISK_TYPES)],
            'risk_name' => 'nullable|string|max:255',
            'risk_description' => 'nullable|string',
            'likelihood' => 'nullable|integer|between:1,5',
            'severity' => 'nullable|integer|between:1,5',
            'intent_to_claim' => 'nullable|boolean',
            'most_likely_cost_impact' => 'nullable|numeric|min:0',
            'most_likely_time_impact' => 'nullable|integer|min:0',
            'most_likely_quality_impact_description' => 'nullable|string',
            'time_impact_unit' => ['nullable', Rule::in(['Day', 'Week', 'Month'])],
            'resolution_by' => 'nullable|string|max:255',
            'risk_frequency' => ['nullable', Rule::in(['One Time', 'Fixed Duration', 'Recurring'])],
            'impact_date' => 'nullable|date',
            'risk_urgency' => ['nullable', Rule::in(['Very Urgent', 'Urgent', 'Moderate', 'Low'])],
            'existing_control' => 'nullable|string',
            'residual_risk' => 'nullable|string',
            'response_strategy' => ['nullable', Rule::in(ProjectRisk::RESPONSE_STRATEGIES[$request->input('risk_type')] ?? [])],
            'mitigation_plan' => 'nullable|string',
            'contingency_plan' => 'nullable|string',
            'owner_name' => 'nullable|string|max:255',
            'action_owner' => 'nullable|string|max:255',
            'planned_action_date' => 'nullable|date',
            'last_review_date' => 'nullable|date',
            'tracking_comments' => 'nullable|string',
            'action_status' => ['nullable', Rule::in(ProjectRisk::ACTION_STATUSES)],
            'actual_action_date' => 'nullable|date',
            'materialized_date' => 'nullable|date',
            'exposure_unit' => ['nullable', Rule::in(['Day', 'Week', 'Month'])],
            'recommendation' => 'nullable|string',
        ]);

        $validated['date_last_updated'] = now()->toDateString();
        $validated['intent_to_claim'] = $validated['intent_to_claim'] ?? false;
        $validated['risk_name'] = ! empty($validated['pool_risk_id'])
            ? ProjectRiskPool::query()
                ->where('risk_id', $validated['pool_risk_id'])
                ->where('risk_type', $validated['risk_type'])
                ->where('risk_category', $validated['pool_risk_category'])
                ->value('specific_risk')
            : ($validated['risk_name'] ?: $risk->risk_name);
        $validated['exposure'] = ProjectRisk::calculateExposureDays(
            $validated['materialized_date'] ?? null,
            $validated['actual_action_date'] ?? null
        );
        if (! $validated['intent_to_claim']) {
            $validated['eot_entry_id'] = null;
            $validated = $this->clearEotClaimTracking($validated);
        } else {
            $validated = $this->clearUnavailableEotDates($validated);
        }
        unset($validated['eot_category_id']);
        $risk->update($validated);

        return redirect()->route('admin.projects.risk.manage', $risk->project)->with('success', 'Risk updated successfully.');
    }

    private function clearEotClaimTracking(array $validated): array
    {
        foreach ([
            'detail_reason_for_eot',
            'project_case_event_description',
            'reference_contract_clause_no',
            'contract_document_type',
            'project_contract_clause',
            'affected_activities',
            'itc_notification_status',
            'itc_notification_date',
            'eot_status',
            'eot_submitted_date',
            'eot_response_date',
            'eot_requested_days',
            'eot_approved_days',
        ] as $field) {
            $validated[$field] = null;
        }

        return $validated;
    }

    private function clearUnavailableEotDates(array $validated): array
    {
        if (($validated['itc_notification_status'] ?? null) !== 'Submitted') {
            $validated['itc_notification_date'] = null;
        }
        if (($validated['eot_status'] ?? null) !== 'Submitted') {
            $validated['eot_submitted_date'] = null;
        }

        return $validated;
    }

    private function riskEotOptions(?ProjectRisk $risk = null): array
    {
        $categories = EotCategory::active()->ordered()->get(['id', 'name']);
        $categoryIds = $categories->pluck('id');
        $entries = EotEntry::query()
            ->whereIn('eot_category_id', $categoryIds)
            ->orderBy('eot_category_id')
            ->orderBy('eot_id')
            ->get(['id', 'eot_category_id', 'eot_id', 'detail_reason']);

        if ($risk?->eot_entry_id && ! $entries->contains('id', $risk->eot_entry_id)) {
            $selectedEntry = EotEntry::with('baseOfRisk')->find($risk->eot_entry_id);
            if ($selectedEntry) {
                if (! $categories->contains('id', $selectedEntry->eot_category_id)) {
                    $categories->push($selectedEntry->baseOfRisk);
                }
                $entries->push($selectedEntry->only(['id', 'eot_category_id', 'eot_id', 'detail_reason']));
            }
        }

        return [
            'categories' => $categories->values(),
            'entries' => $entries->values(),
        ];
    }

    public function riskDestroy(ProjectRisk $risk)
    {
        abort_unless((auth()->user()->isAdmin() || auth()->user()->isSuperadmin()) && auth()->user()->canManageProject($risk->project), 403);
        $project = $risk->project;
        $risk->delete();

        return redirect()->route('admin.projects.risk.manage', $project)->with('success', 'Risk deleted successfully.');
    }

    private function authorizeRiskMutation(ProjectRisk $risk): void
    {
        $user = auth()->user();

        abort_unless(
            ($user->isAdmin() || $user->isSuperadmin()) && $risk->project && $user->canManageProject($risk->project)
            || ($user->isUser()
                && $risk->project
                && $user->canManageProject($risk->project)),
            403
        );
    }

    public function search(Request $request)
    {
        $search = $request->get('q', '');
        $query = Project::query()
            ->where('status', 'active')
            ->where(function ($query) use ($search) {
                $query->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%");
            });

        if ($request->user()->isUser()) {
            $query->whereHas('coordinators', fn ($coordinators) => $coordinators->whereKey($request->user()->id));
        }

        $projects = $query->orderBy('project_name')
            ->limit(20)
            ->get(['id', 'project_code', 'project_name']);

        return response()->json($projects->map(function ($project) {
            return [
                'id' => $project->id,
                'text' => $project->project_code.' - '.$project->project_name,
                'project_code' => $project->project_code,
                'project_name' => $project->project_name,
            ];
        }));
    }

    public function toggleStatus(Project $project)
    {
        $this->authorize('update', $project);

        $statuses = ['in progress', 'completed', 'suspended'];
        $currentIndex = array_search($project->status, $statuses);
        $nextIndex = ($currentIndex + 1) % count($statuses);
        $newStatus = $statuses[$nextIndex];
        $project->update(['status' => $newStatus]);

        return response()->json(['success' => true, 'status' => $newStatus]);
    }

    public function destroy(Project $project)
    {
        $this->authorize('delete', $project);
        $project->delete();

        return redirect()->route('admin.projects.index')->with('success', 'Project deleted successfully.');
    }

    public function importTemplate(Request $request)
    {
        $this->authorize('create', Project::class);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Project Import');

        $headers = [
            'Project Code', 'Project Name', 'Business Unit', 'Sector', 'Project Sector',
            'Delivery Method', 'Client', 'Consultant', 'Consultant Type', 'Scope',
            'Contract Budget', 'Variation', 'Supplementary', 'Actual Amount at Completion',
            'Planned Cost', 'Cost at Completion', 'Baseline Start Date', 'Baseline Finish Date',
            'Revised Finish Date', 'Actual Start Date', 'Actual Finish Date', 'Revision Number',
            'Closing Status', 'PPA Received Date', 'PA Received Date', 'FA Received Date',
            'Project Status', 'Coordinator Names',
        ];

        foreach ($headers as $index => $header) {
            $sheet->setCellValueByColumnAndRow($index + 1, 1, $header);
        }

        $mandatory = [1, 2, 5, 6, 27];
        foreach ($headers as $index => $header) {
            $column = $sheet->getColumnDimensionByColumn($index + 1);
            $column->setWidth(max(18, min(36, strlen($header) + 4)));
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:AB1');
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00515F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ];
        $sheet->getStyle('A1:AB1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(36);
        foreach ($mandatory as $column) {
            $sheet->getStyleByColumnAndRow($column, 1)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00ADC5']],
            ]);
        }

        $sheet->fromArray([
            '[EXAMPLE - REMOVE]', 'Example Project', 'Example Business Unit', 'Example Sector',
            'Building', 'DBB', 'Example Client', '', 'Government', 'Example scope',
            1000000, 0, 0, 1000000, 900000, 950000,
            '2026-01-01', '2026-12-31', '', '2026-01-15', '', 'R1',
            'Not Completed', '', '', '', 'in progress', '',
        ], null, 'A2');

        $sheet->getStyle('A2:AB2')->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
        ]);

        $projectTypes = ['Building', 'Fit-Out', 'Infrastructure', 'Water & Energy', 'Mixed (Bui/Road)', 'Mixed (Bui/Fit-Out)'];
        $deliveryMethods = ['DB', 'DBB', 'DB-LS', 'DB-ADM', 'DBB-ADM', 'DB-CP'];
        $statuses = ['in progress', 'suspended', 'completed'];
        $closingStatuses = ['FA Received', 'PA Received', 'PPA Received', 'Snag / Di-Snag', 'Waiting for PA', 'Not Completed'];
        $consultantTypes = ['Government', 'Private', 'Client / Engineering Team'];

        $this->addTemplateListValidation($sheet, 'E2:E5000', $projectTypes);
        $this->addTemplateListValidation($sheet, 'F2:F5000', $deliveryMethods);
        $this->addTemplateListValidation($sheet, 'I2:I5000', $consultantTypes);
        $this->addTemplateListValidation($sheet, 'W2:W5000', $closingStatuses);
        $this->addTemplateListValidation($sheet, 'AA2:AA5000', $statuses);

        $instructions = $spreadsheet->createSheet();
        $instructions->setTitle('Instructions');
        $instructions->setCellValue('A1', 'Project Import Instructions');
        $instructions->mergeCells('A1:B1');
        $instructions->getStyle('A1:B1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00515F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $instructionRows = [
            ['Mandatory fields', 'Project Code, Project Name, Project Sector, Delivery Method and Project Status.'],
            ['Dates', 'Use YYYY-MM-DD, for example 2026-12-31.'],
            ['Numbers', 'Use plain numbers without currency symbols or thousands separators.'],
            ['Business Unit', 'Enter the exact active Business Unit name shown in Reference Data.'],
            ['Sector', 'Enter the exact active Sector name shown in Reference Data and ensure it belongs to the selected Business Unit.'],
            ['Duplicate prevention', 'Project Code and repeated codes/names in this file are checked before import. Existing codes are never overwritten.'],
            ['Sample row', 'Remove or replace row 2. Rows beginning with [EXAMPLE - REMOVE] are never imported.'],
            ['Coordinators', 'Enter one or more existing user names separated by semicolons. Unknown names will be reported.'],
            ['Upload', 'Save the completed workbook as .xlsx or .xls, then upload it from the Import Projects modal.'],
        ];
        $instructions->fromArray($instructionRows, null, 'A3');
        $instructions->getStyle('A3:A11')->getFont()->setBold(true);
        $instructions->getColumnDimension('A')->setWidth(24);
        $instructions->getColumnDimension('B')->setWidth(100);
        $instructions->getStyle('A3:B11')->getAlignment()->setWrapText(true);
        $instructions->freezePane('A3');

        $reference = $spreadsheet->createSheet();
        $reference->setTitle('Reference Data');
        $reference->setCellValue('A1', 'Business Units');
        $reference->setCellValue('B1', 'Sectors');
        $reference->setCellValue('C1', 'Project Sectors');
        $reference->setCellValue('D1', 'Delivery Methods');
        $reference->setCellValue('E1', 'Project Statuses');
        $reference->setCellValue('F1', 'Closing Statuses');
        $reference->setCellValue('G1', 'Consultant Types');

        $businessUnits = BusinessUnit::active()->orderBy('name')->get();
        $sectors = Sector::active()->orderBy('name')->get();
        $referenceRows = max(
            $businessUnits->count(),
            $sectors->count(),
            count($projectTypes),
            count($deliveryMethods),
            count($statuses),
            count($closingStatuses),
            count($consultantTypes)
        );
        for ($i = 0; $i < $referenceRows; $i++) {
            $row = $i + 2;
            $reference->setCellValue("A{$row}", $businessUnits[$i]->name ?? '');
            $sector = $sectors[$i] ?? null;
            $reference->setCellValue("B{$row}", $sector ? $sector->name : '');
            $reference->setCellValue("C{$row}", $projectTypes[$i] ?? '');
            $reference->setCellValue("D{$row}", $deliveryMethods[$i] ?? '');
            $reference->setCellValue("E{$row}", $statuses[$i] ?? '');
            $reference->setCellValue("F{$row}", $closingStatuses[$i] ?? '');
            $reference->setCellValue("G{$row}", $consultantTypes[$i] ?? '');
        }
        $reference->getStyle('A1:G1')->applyFromArray($headerStyle);
        foreach (range('A', 'G') as $column) {
            $reference->getColumnDimension($column)->setWidth(28);
        }
        $reference->freezePane('A2');

        $this->setSpreadsheetMetadata($spreadsheet);
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $tempFile = tempnam(sys_get_temp_dir(), 'project-template-');
        $writer->save($tempFile);

        return response()->download($tempFile, 'Project_Import_Template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPreview(Request $request)
    {
        $this->authorize('create', Project::class);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls'],
        ]);

        $batchId = (string) Str::uuid();
        $filename = $validated['file']->getClientOriginalName();
        $storedPath = 'project-imports/' . $batchId . '.' . strtolower($validated['file']->getClientOriginalExtension());
        Storage::disk('local')->putFileAs('project-imports', $validated['file'], $batchId . '.' . strtolower($validated['file']->getClientOriginalExtension()));

        try {
            $spreadsheet = IOFactory::load($validated['file']->getRealPath());
            $sheet = $spreadsheet->getSheetByName('Project Import') ?? $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPath);
            return response()->json([
                'message' => 'The Excel file could not be read. Please use a valid .xlsx or .xls file.',
            ], 422);
        }

        $headerRow = $rows[1] ?? [];
        $headers = [];
        foreach ($headerRow as $column => $value) {
            $headers[$this->normalizeHeader((string) $value)] = $column;
        }

        $requiredHeaders = [
            'project code', 'project name', 'project sector', 'delivery method', 'project status',
        ];
        $missingHeaders = array_values(array_filter($requiredHeaders, fn ($header) => ! isset($headers[$header])));
        if ($missingHeaders) {
            Storage::disk('local')->delete($storedPath);
            return response()->json([
                'message' => 'The uploaded workbook has missing required columns: ' . implode(', ', array_map('ucfirst', $missingHeaders)),
            ], 422);
        }

        $records = [];
        $seenCodes = [];
        $seenNames = [];
        $existingCodes = Project::whereNotNull('project_code')->pluck('project_code')->map(fn ($code) => strtoupper(trim((string) $code)))->flip();
        $existingNames = Project::pluck('project_name')->map(fn ($name) => strtolower(trim((string) $name)))->flip();

        for ($rowNumber = 2; $rowNumber <= max(array_keys($rows)); $rowNumber++) {
            $row = $rows[$rowNumber] ?? [];
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $projectCode = trim((string) ($row[$headers['project code']] ?? ''));
            $projectName = trim((string) ($row[$headers['project name']] ?? ''));
            $errors = [];
            $warnings = [];

            if (Str::startsWith(strtoupper($projectCode), '[EXAMPLE') || Str::startsWith(strtoupper($projectName), 'EXAMPLE')) {
                continue;
            }

            $businessUnitName = trim((string) ($row[$headers['business unit'] ?? 'ZZ'] ?? ''));
            $sectorName = trim((string) ($row[$headers['sector'] ?? 'ZZ'] ?? ''));
            $projectType = trim((string) ($row[$headers['project sector']] ?? ''));
            $deliveryMethod = trim((string) ($row[$headers['delivery method']] ?? ''));
            $status = strtolower(trim((string) ($row[$headers['project status']] ?? '')));
            $actualFinish = $this->parseExcelDate($row[$headers['actual finish date'] ?? 'ZZ'] ?? null);

            if ($projectCode === '') {
                $errors[] = 'Project Code is required.';
            }
            if ($projectName === '') {
                $errors[] = 'Project Name is required.';
            }
            if (! in_array($projectType, ['Building', 'Fit-Out', 'Infrastructure', 'Water & Energy', 'Mixed (Bui/Road)', 'Mixed (Bui/Fit-Out)'], true)) {
                $errors[] = 'Project Sector is invalid.';
            }
            if (! in_array($deliveryMethod, ['DB', 'DBB', 'DB-LS', 'DB-ADM', 'DBB-ADM', 'DB-CP'], true)) {
                $errors[] = 'Delivery Method is invalid.';
            }
            if (! in_array($status, ['in progress', 'suspended', 'completed'], true)) {
                $errors[] = 'Project Status must be In Progress, Suspended or Completed.';
            }
            $consultancySector = trim((string) ($row[$headers['consultant type'] ?? 'ZZ'] ?? ''));
            if ($consultancySector !== '' && ! in_array($consultancySector, ['Government', 'Private', 'Client / Engineering Team'], true)) {
                $errors[] = 'Consultant Type is invalid.';
            }
            $closingStatus = trim((string) ($row[$headers['closing status'] ?? 'ZZ'] ?? ''));
            if ($closingStatus !== '' && ! in_array($closingStatus, ['FA Received', 'PA Received', 'PPA Received', 'Snag / Di-Snag', 'Waiting for PA', 'Not Completed'], true)) {
                $errors[] = 'Closing Status is invalid.';
            }

            $businessUnitId = null;
            $sectorId = null;
            $user = $request->user();
            if ($user->isAdmin()) {
                $businessUnitId = $user->business_unit_id;
                if (! $businessUnitId) {
                    $errors[] = 'Your account is not assigned to a Business Unit.';
                } elseif ($businessUnitName !== '' && strcasecmp($businessUnitName, (string) $user->businessUnit?->name) !== 0) {
                    $errors[] = 'Business Unit must match your assigned Business Unit.';
                }
            } elseif ($user->isSuperadmin()) {
                $businessUnit = BusinessUnit::active()->whereRaw('LOWER(name) = ?', [strtolower($businessUnitName)])->first();
                if (! $businessUnit) {
                    $errors[] = 'Business Unit is invalid or inactive.';
                } else {
                    $businessUnitId = $businessUnit->id;
                }
            }

            if ($sectorName !== '') {
                $sectorQuery = Sector::active()->whereRaw('LOWER(name) = ?', [strtolower($sectorName)]);
                if ($businessUnitId) {
                    $sectorQuery->where('business_unit_id', $businessUnitId);
                }
                $sector = $sectorQuery->first();
                if (! $sector) {
                    $errors[] = 'Sector is invalid or does not belong to the Business Unit.';
                } else {
                    $sectorId = $sector->id;
                }
            } elseif ($businessUnitId) {
                $warnings[] = 'Sector was not provided.';
            }

            foreach ([
                'baseline start date',
                'baseline finish date',
                'revised finish date',
                'actual start date',
                'actual finish date',
                'ppa received date',
                'pa received date',
                'fa received date',
            ] as $dateHeader) {
                $rawDate = $row[$headers[$dateHeader] ?? 'ZZ'] ?? null;
                if ($rawDate !== null && trim((string) $rawDate) !== '') {
                    $parsed = $this->parseExcelDate($rawDate);
                    if (! $parsed) {
                        $errors[] = 'Invalid date in ' . ucwords($dateHeader) . '. Use YYYY-MM-DD.';
                    }
                }
            }

            foreach ([
                'contract budget', 'variation', 'supplementary', 'actual amount at completion',
                'planned cost', 'cost at completion',
            ] as $numberHeader) {
                $rawNumber = $row[$headers[$numberHeader] ?? 'ZZ'] ?? null;
                if ($rawNumber !== null && trim((string) $rawNumber) !== '' && ! is_numeric(str_replace(',', '', (string) $rawNumber))) {
                    $errors[] = 'Invalid number in ' . ucwords($numberHeader) . '.';
                }
            }

            $baselineStart = $this->parseExcelDate($row[$headers['baseline start date'] ?? 'ZZ'] ?? null);
            $baselineFinish = $this->parseExcelDate($row[$headers['baseline finish date'] ?? 'ZZ'] ?? null);
            if ($baselineStart && $baselineFinish && $baselineFinish < $baselineStart) {
                $warnings[] = 'Baseline Finish Date is earlier than Baseline Start Date.';
            }

            $codeKey = strtoupper($projectCode);
            $nameKey = strtolower($projectName);
            $duplicate = false;
            if ($projectCode !== '' && (isset($existingCodes[$codeKey]) || isset($seenCodes[$codeKey]))) {
                $duplicate = true;
                $errors[] = 'Duplicate Project Code. This code already exists or appears earlier in the file.';
            }
            if ($projectName !== '' && isset($seenNames[$nameKey])) {
                $duplicate = true;
                $errors[] = 'Duplicate Project Name appears earlier in this file.';
            } elseif ($projectName !== '' && isset($existingNames[$nameKey])) {
                $warnings[] = 'A project with this name already exists.';
            }
            if ($projectCode !== '') {
                $seenCodes[$codeKey] = true;
            }
            if ($projectName !== '') {
                $seenNames[$nameKey] = true;
            }

            $coordinatorNames = trim((string) ($row[$headers['coordinator names'] ?? 'ZZ'] ?? ''));
            $coordinatorIds = [];
            if ($coordinatorNames !== '') {
                foreach (preg_split('/[;,]/', $coordinatorNames) as $coordinatorName) {
                    $coordinatorName = trim($coordinatorName);
                    if ($coordinatorName === '') continue;
                    $coordinator = \App\Models\User::where('role', 'user')->whereRaw('LOWER(name) = ?', [strtolower($coordinatorName)])->first();
                    if (! $coordinator) {
                        $errors[] = 'Coordinator not found: ' . $coordinatorName . '.';
                    } else {
                        $coordinatorIds[] = $coordinator->id;
                    }
                }
            }

            $statusLabel = $errors ? 'Invalid' : ($duplicate ? 'Duplicate' : ($warnings ? 'Warning' : 'Valid'));
            $records[] = [
                'excel_row' => $rowNumber,
                'project_code' => $projectCode,
                'project_name' => $projectName,
                'business_unit' => $businessUnitName,
                'sector' => $sectorName,
                'project_type' => $projectType,
                'project_manager' => trim((string) ($row[$headers['project manager'] ?? 'ZZ'] ?? '')),
                'baseline_start_date' => $this->parseExcelDate($row[$headers['baseline start date'] ?? 'ZZ'] ?? null),
                'baseline_finish_date' => $this->parseExcelDate($row[$headers['baseline finish date'] ?? 'ZZ'] ?? null),
                'contract_budget' => $this->excelNumber($row[$headers['contract budget'] ?? 'ZZ'] ?? null),
                'status' => $statusLabel,
                'errors' => array_values(array_unique($errors)),
                'warnings' => array_values(array_unique($warnings)),
                'import_data' => $this->buildImportData($row, $headers, $businessUnitId, $sectorId, $coordinatorIds, $status),
            ];
        }

        $batch = ProjectImportBatch::create([
            'batch_id' => $batchId,
            'uploaded_by' => $request->user()->id,
            'filename' => $filename,
            'total_records' => count($records),
            'successful_records' => 0,
            'failed_records' => 0,
            'skipped_records' => 0,
            'status' => 'previewed',
        ]);

        Cache::put('project-import-preview:' . $batchId, [
            'user_id' => $request->user()->id,
            'stored_path' => $storedPath,
            'records' => $records,
        ], now()->addHour());

        $counts = [
            'total' => count($records),
            'valid' => count(array_filter($records, fn ($record) => $record['status'] === 'Valid')),
            'invalid' => count(array_filter($records, fn ($record) => $record['status'] === 'Invalid')),
            'duplicate' => count(array_filter($records, fn ($record) => $record['status'] === 'Duplicate')),
            'warning' => count(array_filter($records, fn ($record) => $record['status'] === 'Warning')),
        ];

        return response()->json([
            'batch_id' => $batchId,
            'filename' => $filename,
            'size' => $validated['file']->getSize(),
            'counts' => $counts,
            'records' => $records,
        ]);
    }

    public function importStore(Request $request)
    {
        $this->authorize('create', Project::class);
        $request->validate(['batch_id' => ['required', 'uuid']]);

        $batchId = $request->input('batch_id');
        $batch = ProjectImportBatch::where('batch_id', $batchId)
            ->where('uploaded_by', $request->user()->id)
            ->firstOrFail();

        $preview = Cache::get('project-import-preview:' . $batchId);
        if (! $preview || ($preview['user_id'] ?? null) !== $request->user()->id) {
            return response()->json(['message' => 'This import preview has expired. Upload the file again.'], 422);
        }
        if ($batch->status === 'completed') {
            return response()->json(['message' => 'This batch has already been imported.'], 409);
        }

        $records = $preview['records'] ?? [];
        $invalidCount = count(array_filter($records, fn ($record) => $record['status'] === 'Invalid'));
        $validRecords = array_values(array_filter($records, fn ($record) => in_array($record['status'], ['Valid', 'Warning'], true)));
        $skippedRecords = array_values(array_filter($records, fn ($record) => in_array($record['status'], ['Duplicate', 'Invalid'], true)));

        if ($invalidCount > 0) {
            return response()->json([
                'message' => 'The file contains invalid records. Correct the file and upload it again.',
                'invalid_count' => $invalidCount,
            ], 422);
        }
        if (! count($validRecords)) {
            return response()->json(['message' => 'There are no valid records to import.'], 422);
        }

        $claimed = ProjectImportBatch::whereKey($batch->id)
            ->where('status', 'previewed')
            ->update(['status' => 'importing']);
        if (! $claimed) {
            return response()->json(['message' => 'This batch is already being processed.'], 409);
        }
        $batch->refresh();

        $errorReport = [];
        $successCount = 0;
        try {
            DB::transaction(function () use ($validRecords, &$successCount, &$errorReport) {
                foreach ($validRecords as $record) {
                    try {
                        $project = Project::create($record['import_data']);
                        $project->coordinators()->sync($record['import_data']['coordinator_ids'] ?? []);
                        $successCount++;
                    } catch (\Throwable $exception) {
                        $errorReport[] = [
                            'excel_row' => $record['excel_row'],
                            'project_code' => $record['project_code'],
                            'project_name' => $record['project_name'],
                            'status' => 'Failed',
                            'reason' => 'The database rejected this project during the transaction.',
                        ];
                        throw $exception;
                    }
                }
            });
        } catch (\Throwable $exception) {
            $batch->update([
                'status' => 'failed',
                'successful_records' => 0,
                'failed_records' => count($validRecords),
                'skipped_records' => count($skippedRecords),
                'error_report' => $errorReport ?: [[
                    'excel_row' => null,
                    'project_code' => '',
                    'project_name' => '',
                    'status' => 'Failed',
                    'reason' => 'The import transaction failed and no projects were created.',
                ]],
            ]);
            return response()->json([
                'message' => 'The import could not be completed. No projects were created.',
                'batch_id' => $batchId,
            ], 422);
        }

        foreach ($skippedRecords as $record) {
            $errorReport[] = [
                'excel_row' => $record['excel_row'],
                'project_code' => $record['project_code'],
                'project_name' => $record['project_name'],
                'status' => $record['status'],
                'reason' => implode(' ', array_merge($record['errors'], $record['warnings'])),
            ];
        }

        $batch->update([
            'status' => 'completed',
            'total_records' => count($records),
            'successful_records' => $successCount,
            'failed_records' => 0,
            'skipped_records' => count($skippedRecords),
            'error_report' => $errorReport,
        ]);

        Cache::forget('project-import-preview:' . $batchId);
        Storage::disk('local')->delete($preview['stored_path'] ?? '');

        return response()->json([
            'batch_id' => $batchId,
            'total' => count($records),
            'successful' => $successCount,
            'failed' => 0,
            'skipped' => count($skippedRecords),
            'status' => 'completed',
        ]);
    }

    public function importErrors(Request $request, string $batchId)
    {
        $this->authorize('create', Project::class);
        $batch = ProjectImportBatch::where('batch_id', $batchId)
            ->where('uploaded_by', $request->user()->id)
            ->firstOrFail();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import Error Report');
        $sheet->fromArray(['Excel Row Number', 'Project Code', 'Project Name', 'Status', 'Reason'], null, 'A1');
        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00515F']],
        ]);

        $row = 2;
        foreach (($batch->error_report ?? []) as $error) {
            $sheet->fromArray([
                $error['excel_row'] ?? '',
                $error['project_code'] ?? '',
                $error['project_name'] ?? '',
                $error['status'] ?? '',
                $error['reason'] ?? '',
            ], null, 'A' . $row);
            $row++;
        }
        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $tempFile = tempnam(sys_get_temp_dir(), 'project-import-errors-');
        $writer->save($tempFile);

        return response()->download($tempFile, 'Project_Import_Error_Report.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', ' ', $header)));
    }

    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }
        return true;
    }

    private function excelNumber($value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        return is_numeric(str_replace(',', '', (string) $value)) ? (float) str_replace(',', '', (string) $value) : null;
    }

    private function parseExcelDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable $exception) {
                return null;
            }
        }
        try {
            return Carbon::parse(trim((string) $value))->format('Y-m-d');
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private function buildImportData(array $row, array $headers, ?int $businessUnitId, ?int $sectorId, array $coordinatorIds, string $status): array
    {
        $value = function (string $header) use ($row, $headers) {
            return $row[$headers[$header] ?? 'ZZ'] ?? null;
        };

        $actualFinish = $this->parseExcelDate($value('actual finish date'));
        if ($actualFinish) {
            $status = 'completed';
        } elseif (! in_array($status, ['in progress', 'suspended', 'completed'], true)) {
            $status = 'in progress';
        }

        $data = [
            'project_code' => trim((string) $value('project code')),
            'project_name' => trim((string) $value('project name')),
            'business_unit_id' => $businessUnitId,
            'sector_id' => $sectorId,
            'project_type' => trim((string) $value('project sector')),
            'delivery_method' => trim((string) $value('delivery method')),
            'project_client' => trim((string) ($value('client') ?? '')) ?: null,
            'consultant' => trim((string) ($value('consultant') ?? '')) ?: null,
            'consultancy_sector' => trim((string) ($value('consultant type') ?? '')) ?: null,
            'scope' => trim((string) ($value('scope') ?? '')) ?: null,
            'contract_budget' => $this->excelNumber($value('contract budget')),
            'variation' => $this->excelNumber($value('variation')),
            'supplementary' => $this->excelNumber($value('supplementary')),
            'budget_at_completion' => $this->excelNumber($value('actual amount at completion')),
            'total_allowable_cost' => $this->excelNumber($value('planned cost')),
            'cost_at_completion' => $this->excelNumber($value('cost at completion')),
            'baseline_start_date' => $this->parseExcelDate($value('baseline start date')),
            'baseline_finish_date' => $this->parseExcelDate($value('baseline finish date')),
            'approved_eot' => $this->parseExcelDate($value('revised finish date')),
            'actual_start_date' => $this->parseExcelDate($value('actual start date')),
            'actual_finish_date' => $actualFinish,
            'revision_number' => trim((string) ($value('revision number') ?? '')) ?: null,
            'closing_status' => trim((string) ($value('closing status') ?? '')) ?: null,
            'ppa_received_at' => $this->parseExcelDate($value('ppa received date')),
            'pa_received_at' => $this->parseExcelDate($value('pa received date')),
            'fa_received_at' => $this->parseExcelDate($value('fa received date')),
            'status' => $status,
            'coordinator_ids' => array_values(array_unique($coordinatorIds)),
        ];

        return $data;
    }

    private function addTemplateListValidation($sheet, string $range, array $items): void
    {
        $validation = new DataValidation();
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Invalid value');
        $validation->setError('Select a value from the drop-down list.');
        $validation->setFormula1('"' . implode(',', $items) . '"');
        $sheet->setDataValidation($range, $validation);
    }

    private function setSpreadsheetMetadata(Spreadsheet $spreadsheet): void
    {
        $properties = $spreadsheet->getProperties();
        $properties->setCreator('EEC Project Portfolio');
        $properties->setTitle('Project Import Template');
        $properties->setSubject('Official Excel template for project imports');
    }

    public function nextCode(Request $request)
    {
        $prefix = strtoupper($request->query('prefix', 'PRJ'));

        $lastCode = Project::where('project_code', 'like', "{$prefix}-%")
            ->orderByRaw('CAST(SUBSTRING_INDEX(project_code, "-", -1) AS UNSIGNED) DESC')
            ->value('project_code');

        $nextSequence = 1;
        if ($lastCode) {
            $parts = explode('-', $lastCode);
            $lastSequence = (int) end($parts);
            $nextSequence = $lastSequence + 1;
        }

        return response()->json([
            'code' => sprintf('%s-%03d', $prefix, $nextSequence),
        ]);
    }

    public function issuesIndex(Request $request)
    {
        $query = Issue::query()->with('project');
        ProjectOrganizationFilters::apply($query, $request);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('issue', 'like', "%{$search}%")
                    ->orWhere('issue_type', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('raised_by', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->status($request->status);
        }

        if ($request->filled('impact') && $request->impact !== 'all') {
            $query->where('impact', $request->impact);
        }

        if ($request->filled('issue_type') && $request->issue_type !== 'all') {
            $query->where('issue_type', $request->issue_type);
        }

        if ($request->has('partial') && $request->get('action') === 'create') {
            $projects = Project::orderBy('project_name')->get(['id', 'project_code', 'project_name', 'project_type', 'consultancy_sector']);

            return view('admin.projects.issues.create-modal', compact('projects'))->render();
        }

        $issues = $query->orderByDesc('raised_date')->paginate(15)->withQueryString();
        $projectOptionsQuery = Project::orderBy('project_name');
        ProjectOrganizationFilters::apply($projectOptionsQuery, $request, true);
        $projects = $projectOptionsQuery->get(['id', 'project_code', 'project_name', 'project_type', 'consultancy_sector']);
        $issueTypes = Issue::query()->select('issue_type')->distinct()->orderBy('issue_type')->pluck('issue_type');

        return view('admin.projects.issues', compact('issues', 'projects', 'issueTypes') + ProjectOrganizationFilters::options($request));
    }

    public function issuesEdit(Request $request, Issue $issue)
    {
        if ($request->has('partial')) {
            $projects = Project::orderBy('project_name')->get(['id', 'project_code', 'project_name', 'project_type', 'consultancy_sector']);

            return view('admin.projects.issues.edit-modal', compact('issue', 'projects'))->render();
        }

        return redirect()->route('admin.projects.issues.index');
    }

    public function issuesShow(Request $request, Issue $issue)
    {
        if ($request->has('partial')) {
            return view('admin.projects.issues.view-modal', compact('issue'))->render();
        }

        return redirect()->route('admin.projects.issues.index');
    }

    public function issuesStore(Request $request)
    {
        $validated = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'sector' => 'nullable|string|max:255',
            'project_code' => 'nullable|string|max:255',
            'issue_type' => 'nullable|string|max:255',
            'issue' => 'required|string|max:255',
            'description' => 'nullable|string',
            'area_affected' => 'nullable|string',
            'impact' => 'nullable|in:Low,Medium,High',
            'date' => 'required|date',
            'raised_date' => 'nullable|date',
            'raised_by' => 'nullable|string|max:255',
            'action_plan' => 'nullable|string',
            'planned_resolution_date' => 'nullable|date',
            'action_by' => 'nullable|string|max:255',
            'issue_closed_date' => 'nullable|date',
            'remark' => 'nullable|string',
        ]);

        $validated['last_updated_date'] = now();

        $issue = Issue::create($validated);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'issue' => $issue]);
        }

        return redirect()->back()->with('success', 'Issue created successfully.');
    }

    public function issuesUpdate(Request $request, Issue $issue)
    {
        $validated = $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'sector' => 'nullable|string|max:255',
            'project_code' => 'nullable|string|max:255',
            'issue_type' => 'nullable|string|max:255',
            'issue' => 'required|string|max:255',
            'description' => 'nullable|string',
            'area_affected' => 'nullable|string',
            'impact' => 'nullable|in:Low,Medium,High',
            'raised_date' => 'nullable|date',
            'raised_by' => 'nullable|string|max:255',
            'action_plan' => 'nullable|string',
            'planned_resolution_date' => 'nullable|date',
            'action_by' => 'nullable|string|max:255',
            'issue_closed_date' => 'nullable|date',
            'remark' => 'nullable|string',
        ]);

        $validated['last_updated_date'] = now();

        $issue->update($validated);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'issue' => $issue]);
        }

        return redirect()->back()->with('success', 'Issue updated successfully.');
    }

    public function issuesDestroy(Issue $issue)
    {
        $issue->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'Issue deleted successfully.');
    }

    public function issuesReport(Request $request)
    {
        $query = Issue::query()->with('project');
        ProjectOrganizationFilters::apply($query, $request);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('issue', 'like', "%{$search}%")
                    ->orWhere('issue_type', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('raised_by', 'like', "%{$search}%");
            });
        }

        if ($request->filled('project_id') && $request->project_id !== 'all') {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->status($request->status);
        }

        if ($request->filled('impact') && $request->impact !== 'all') {
            $query->where('impact', $request->impact);
        }

        if ($request->filled('issue_type') && $request->issue_type !== 'all') {
            $query->where('issue_type', $request->issue_type);
        }

        if ($request->filled('from_date')) {
            $query->whereDate('raised_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('raised_date', '<=', $request->to_date);
        }

        $allIssues = $query->get();

        $total = $allIssues->count();
        $raised = $allIssues->where('status', 'Raised')->count();
        $open = $allIssues->where('status', 'Open')->count();
        $closed = $allIssues->where('status', 'Closed')->count();

        $today = Carbon::today();
        $overdue = $allIssues->filter(function ($issue) use ($today) {
            return $issue->planned_resolution_date
                && $issue->planned_resolution_date->lt($today)
                && $issue->status !== 'Closed';
        })->count();

        $notClosedIssues = $allIssues->filter(fn ($issue) => $issue->status !== 'Closed');
        $highPriority = $notClosedIssues->filter(fn ($issue) => $issue->days_left !== null && $issue->days_left >= 0 && $issue->days_left < 7)->count();
        $mediumPriority = $notClosedIssues->filter(fn ($issue) => $issue->days_left !== null && $issue->days_left >= 7 && $issue->days_left < 14)->count();
        $lowPriority = $notClosedIssues->filter(fn ($issue) => $issue->days_left !== null && $issue->days_left >= 14)->count();

        $highImpact = $allIssues->where('impact', 'High')->count();
        $mediumImpact = $allIssues->where('impact', 'Medium')->count();
        $lowImpact = $allIssues->where('impact', 'Low')->count();

        $statusCounts = [
            'Raised' => $raised,
            'Open' => $open,
            'Closed' => $closed,
        ];

        $impactCounts = [
            'High' => $highImpact,
            'Medium' => $mediumImpact,
            'Low' => $lowImpact,
        ];

        $issueTypeCounts = $allIssues->groupBy('issue_type')->map->count()->sortDesc()->take(10);
        $sectorCounts = $allIssues->groupBy(function ($issue) {
            return $issue->project?->project_type ?? 'Unknown';
        })->map->count()->sortDesc()->take(8);

        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = Carbon::now()->subMonths($i)->startOfMonth();
            $monthEnd = Carbon::now()->subMonths($i)->endOfMonth();
            $label = $monthStart->format('M Y');
            $count = $allIssues->filter(function ($issue) use ($monthStart, $monthEnd) {
                return $issue->raised_date && $issue->raised_date->between($monthStart, $monthEnd);
            })->count();
            $monthlyTrend[$label] = $count;
        }

        $topProjects = $allIssues->groupBy('project_id')
            ->map(function ($group) {
                $project = $group->first()->project;

                return [
                    'project_name' => $project?->project_name ?? 'Unknown',
                    'project_code' => $project?->project_code ?? 'N/A',
                    'count' => $group->count(),
                    'open' => $group->where('status', 'Open')->count(),
                    'closed' => $group->where('status', 'Closed')->count(),
                ];
            })
            ->sortByDesc('count')
            ->take(10)
            ->values();

        $avgResolutionDays = $allIssues->filter(function ($issue) {
            return $issue->raised_date && $issue->issue_closed_date;
        })->map(function ($issue) {
            return $issue->raised_date->diffInDays($issue->issue_closed_date);
        })->avg();

        $resolutionTimesArray = $allIssues->filter(function ($issue) {
            return $issue->raised_date && $issue->issue_closed_date;
        })->map(function ($issue) {
            return $issue->raised_date->diffInDays($issue->issue_closed_date);
        })->sort()->values()->all();

        $p50 = ! empty($resolutionTimesArray) ? $resolutionTimesArray[max(0, floor((count($resolutionTimesArray) - 1) * 0.5))] : 0;
        $p90 = ! empty($resolutionTimesArray) ? $resolutionTimesArray[max(0, floor((count($resolutionTimesArray) - 1) * 0.9))] : 0;

        $projectOptionsQuery = Project::orderBy('project_name');
        ProjectOrganizationFilters::apply($projectOptionsQuery, $request, true);
        $projects = $projectOptionsQuery->get(['id', 'project_code', 'project_name']);

        $exportIssues = $allIssues->map(function ($issue) {
            return [
                'project' => $issue->project?->project_code ?? $issue->project_code ?? '',
                'issue' => $issue->issue ?? '',
                'type' => $issue->issue_type ?? '',
                'impact' => $issue->impact ?? '',
                'status' => $issue->status ?? '',
                'raised_by' => $issue->raised_by ?? '',
                'raised_date' => $issue->raised_date?->format('Y-m-d') ?? '',
                'planned_resolution_date' => $issue->planned_resolution_date?->format('Y-m-d') ?? '',
                'action_by' => $issue->action_by ?? '',
            ];
        })->values();

        $issues = $query->orderByDesc('raised_date')->paginate(15)->withQueryString();

        return view('admin.projects.issues-report', compact(
            'issues',
            'projects',
            'total',
            'open',
            'closed',
            'overdue',
            'highPriority',
            'mediumPriority',
            'lowPriority',
            'highImpact',
            'mediumImpact',
            'lowImpact',
            'statusCounts',
            'impactCounts',
            'issueTypeCounts',
            'sectorCounts',
            'monthlyTrend',
            'topProjects',
            'avgResolutionDays',
            'p50',
            'p90',
            'exportIssues',
        ) + ProjectOrganizationFilters::options($request));
    }
}
