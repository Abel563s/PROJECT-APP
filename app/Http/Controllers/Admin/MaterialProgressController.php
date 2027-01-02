<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ManageMaterial;
use App\Services\MaterialProgressService;
use App\Services\MaterialReportService;
use App\Support\ExcelExport;
use App\Support\ProjectOrganizationFilters;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialProgressController extends Controller
{
    protected $svc;

    protected $reportSvc;

    public function __construct(MaterialProgressService $svc, MaterialReportService $reportSvc)
    {
        $this->svc = $svc;
        $this->reportSvc = $reportSvc;
    }

    public function index(Request $request): View
    {
        $materials = $this->filteredMaterialsQuery($request)->latest()->paginate(15)->withQueryString();

        $rows = $materials->getCollection()->map(function ($m) {
            $c = $this->svc->computeForMaterial($m);

            return [
                'id' => $m->id,
                'material_name' => $m->material_name,
                'supplier_name' => $m->supplier_name,
                'discipline' => $m->discipline,
                'procurement_type' => $m->procurement_type,
                'supply_route' => $m->supply_route,
                'project_code' => $m->project?->project_code ?? '—',
                'planned_stage' => $c['current_planned_stage'] ?? 'No Planned Dates',
                'actual_stage' => $c['current_actual_stage'] ?? 'No Actual Progress',
                'balanced_delay' => $c['balanced_delay'] ?? null,
                'delivery_float' => $c['delivery_float'] ?? null,
                'percent_complete' => $c['percent_complete'] ?? 0,
                'float_days' => $c['float_days'] ?? null,
                'status' => $c['status'] ?? 'Not Started',
                'delivery_planned' => $c['delivery_planned']?->toDateString(),
                'delivery_forecast' => $c['delivery_forecast']?->toDateString(),
                'delivery_actual' => $c['delivery_actual']?->toDateString(),
            ];
        });

        $materials->setCollection($rows);

        $summaryQuery = ManageMaterial::query();
        ProjectOrganizationFilters::apply($summaryQuery, $request);
        $total = (clone $summaryQuery)->count();
        $completed = (clone $summaryQuery)->whereNotNull('delivery_to_site')->count();
        $delayed = 0;
        $avgCompletion = 0;

        $sample = (clone $summaryQuery)->latest()->limit(200)->get();
        $sum = 0; $cnt = 0;
        foreach ($sample as $m) {
            $c = $this->svc->computeForMaterial($m);
            $sum += ($c['percent_complete'] ?? 0);
            $cnt++;
            if (($c['status'] ?? '') === 'Delayed') $delayed++;
        }
        $avgCompletion = $cnt ? (int) round($sum / $cnt) : 0;

        $projects = \App\Models\Project::orderBy('project_name')->get(['id', 'project_code', 'project_name']);

        return view('admin.materials.progress', array_merge([
            'materials' => $materials,
            'total' => $total,
            'completed' => $completed,
            'delayed' => $delayed,
            'active' => max(0, $total - $completed),
            'avgCompletion' => $avgCompletion,
            'projects' => $projects,
        ], ProjectOrganizationFilters::options($request)));
    }

    public function export(Request $request)
    {
        $materials = $this->filteredMaterialsQuery($request)->latest()->get();
        $columns = [
            'project_code' => ['label' => 'Project Code'],
            'project_custom_id' => ['label' => 'Project ID'],
            'project_name' => ['label' => 'Project Name'],
        ] + ExcelExport::tableColumns('manage_materials', ['id', 'project_id', 'created_by']) + [
            'planned_stage' => ['label' => 'Planned Status'],
            'actual_stage' => ['label' => 'Actual Status'],
            'balanced_delay' => ['label' => 'Balanced Days', 'numeric' => true],
            'delivery_float' => ['label' => 'Delivery Float', 'numeric' => true],
            'percent_complete' => ['label' => 'Percent Complete', 'numeric' => true],
            'float_days' => ['label' => 'Float Days', 'numeric' => true],
            'status' => ['label' => 'Status'],
            'delivery_planned' => ['label' => 'Planned Delivery Date'],
            'delivery_forecast' => ['label' => 'Forecast Delivery Date'],
            'delivery_actual' => ['label' => 'Actual Delivery Date'],
        ];
        $rows = $materials->map(function (ManageMaterial $material) {
            $computed = $this->svc->computeForMaterial($material);

            return array_merge($material->getAttributes(), [
                'project_code' => $material->project?->project_code,
                'project_custom_id' => $material->project?->custom_id,
                'project_name' => $material->project?->project_name,
                'planned_stage' => $computed['current_planned_stage'] ?? 'No Planned Dates',
                'actual_stage' => $computed['current_actual_stage'] ?? 'No Actual Progress',
                'balanced_delay' => $computed['balanced_delay'] ?? null,
                'delivery_float' => $computed['delivery_float'] ?? null,
                'percent_complete' => $computed['percent_complete'] ?? 0,
                'float_days' => $computed['float_days'] ?? null,
                'status' => $computed['status'] ?? 'Not Started',
                'delivery_planned' => $computed['delivery_planned']?->toDateString(),
                'delivery_forecast' => $computed['delivery_forecast']?->toDateString(),
                'delivery_actual' => $computed['delivery_actual']?->toDateString(),
            ]);
        });

        return ExcelExport::download('Material_Progress.xlsx', 'Material Progress', $columns, $rows);
    }

    private function filteredMaterialsQuery(Request $request)
    {
        $query = ManageMaterial::query()->with('project');
        ProjectOrganizationFilters::apply($query, $request);

        if ($request->filled('discipline')) {
            $query->where('discipline', $request->discipline);
        }
        if ($request->filled('procurement_type')) {
            $query->where('procurement_type', $request->procurement_type);
        }
        if ($request->filled('supply_route')) {
            $query->where('supply_route', $request->supply_route);
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        return $query;
    }

    public function show(ManageMaterial $material)
    {
        $data = $this->svc->computeForMaterial($material);
        $material->load('project');

        return response()->json([
            'material' => $material,
            'computed' => $data,
            'project_code' => $material->project?->project_code ?? '—',
            'planned_stage' => $data['current_planned_stage'] ?? 'No Planned Dates',
            'actual_stage' => $data['current_actual_stage'] ?? 'No Actual Progress',
            'balanced_delay' => $data['balanced_delay'] ?? null,
            'delivery_float' => $data['delivery_float'] ?? null,
        ]);
    }

    public function report(Request $request)
    {
        $filter = $request->get('filter', 'all');
        $report = $this->reportSvc->buildReport($filter);

        $projects = ManageMaterial::select('project_id')->distinct()->count();
        $suppliers = ManageMaterial::select('supplier_name')->distinct()->count();

        return view('admin.materials.report', array_merge($report, [
            'projects_count' => $projects,
            'suppliers_count' => $suppliers,
            'current_filter' => $filter,
        ]));
    }
}
