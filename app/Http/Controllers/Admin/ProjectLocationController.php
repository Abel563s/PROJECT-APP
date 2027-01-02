<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\Project;
use App\Models\ProjectLocation;
use App\Models\Sector;
use App\Models\User;
use App\Support\ExcelExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectLocationController extends Controller
{
    public function index(Request $request): View
    {
        $visibleProjects = $this->visibleProjectsQuery($request);
        $businessUnitIds = (clone $visibleProjects)->whereNotNull('business_unit_id')->distinct()->pluck('business_unit_id');
        $sectorIds = (clone $visibleProjects)->whereNotNull('sector_id')->distinct()->pluck('sector_id');

        return view('admin.locations.index', [
            'businessUnits' => BusinessUnit::whereIn('id', $businessUnitIds)->orderBy('name')->get(['id', 'name']),
            'sectors' => Sector::whereIn('id', $sectorIds)->orderBy('name')->get(['id', 'business_unit_id', 'name']),
            'statuses' => (clone $visibleProjects)->whereNotNull('status')->distinct()->orderBy('status')->pluck('status'),
            'projectTypes' => (clone $visibleProjects)->whereNotNull('project_type')->distinct()->orderBy('project_type')->pluck('project_type'),
            'canManageLocations' => $request->user()->isAdmin() || $request->user()->isSuperadmin(),
            'isSuperadmin' => $request->user()->isSuperadmin(),
            'canViewBudget' => $request->user()->isAdmin() || $request->user()->isSuperadmin(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $projects = $this->filteredProjectsQuery($request)->get();
        $canViewBudget = $request->user()->isAdmin() || $request->user()->isSuperadmin();
        $user = $request->user();
        $records = $projects->map(fn (Project $project) => $this->projectPayload(
            $project,
            $canViewBudget,
            $this->canManageProjectLocation($user, $project)
        ));
        $mapped = $records->filter(fn (array $project) => $project['location'] !== null);

        return response()->json([
            'projects' => $records->values(),
            'statistics' => [
                'total' => $records->count(),
                'mapped' => $mapped->count(),
                'unassigned' => $records->count() - $mapped->count(),
                'coverage' => $mapped->map(fn (array $project) => $project['location']['region'] ?: $project['location']['country'])
                    ->filter()
                    ->unique()
                    ->count(),
            ],
            'regions' => $mapped->groupBy(fn (array $project) => $project['location']['region'] ?: $project['location']['country'])
                ->map(fn ($items, $name) => ['name' => $name, 'count' => $items->count()])
                ->sortByDesc('count')
                ->take(6)
                ->values(),
            'cities' => $mapped->groupBy(fn (array $project) => $project['location']['city'] ?: 'City not specified')
                ->map(fn ($items, $name) => ['name' => $name, 'count' => $items->count()])
                ->sortByDesc('count')
                ->take(6)
                ->values(),
            'businessUnits' => $records->groupBy(fn (array $project) => $project['business_unit'] ?: 'Unassigned')
                ->map(fn ($items, $name) => ['name' => $name, 'count' => $items->count()])
                ->sortByDesc('count')
                ->take(6)
                ->values(),
        ]);
    }

    public function export(Request $request)
    {
        $projects = $this->filteredProjectsQuery($request)->get();
        $canViewBudget = $request->user()->isAdmin() || $request->user()->isSuperadmin();
        $columns = [
            'project_code' => ['label' => 'Project Code'],
            'custom_id' => ['label' => 'Project ID'],
            'project_name' => ['label' => 'Project Name'],
            'business_unit' => ['label' => 'Business Unit'],
            'sector' => ['label' => 'Sector'],
            'status' => ['label' => 'Project Status'],
            'project_type' => ['label' => 'Project Category'],
            'legacy_location' => ['label' => 'Existing Project Location'],
            'country' => ['label' => 'Country'],
            'region' => ['label' => 'Region / State'],
            'city' => ['label' => 'City / Zone'],
            'specific_location' => ['label' => 'Specific Location'],
            'full_address' => ['label' => 'Full Address'],
            'latitude' => ['label' => 'Latitude', 'numeric' => true],
            'longitude' => ['label' => 'Longitude', 'numeric' => true],
            'assigned_by' => ['label' => 'Assigned By'],
            'assigned_at' => ['label' => 'Assigned At'],
            'updated_by' => ['label' => 'Last Updated By'],
            'updated_at' => ['label' => 'Last Updated At'],
        ];

        if ($canViewBudget) {
            $columns['budget'] = ['label' => 'Project Budget', 'numeric' => true];
        }

        $rows = $projects->map(function (Project $project) use ($canViewBudget) {
            $row = $this->projectPayload($project, $canViewBudget);
            $location = $row['location'] ?? [];

            return [
                'project_code' => $row['project_code'],
                'custom_id' => $row['custom_id'],
                'project_name' => $row['project_name'],
                'business_unit' => $row['business_unit'],
                'sector' => $row['sector'],
                'status' => $row['status'],
                'project_type' => $row['project_type'],
                'legacy_location' => $row['legacy_location'],
                'country' => $location['country'] ?? null,
                'region' => $location['region'] ?? null,
                'city' => $location['city'] ?? null,
                'specific_location' => $location['specific_location'] ?? null,
                'full_address' => $location['full_address'] ?? null,
                'latitude' => $location['latitude'] ?? null,
                'longitude' => $location['longitude'] ?? null,
                'assigned_by' => $location['created_by'] ?? null,
                'assigned_at' => $location['created_at'] ?? null,
                'updated_by' => $location['updated_by'] ?? null,
                'updated_at' => $location['updated_at'] ?? null,
                'budget' => $row['budget'] ?? null,
            ];
        });

        return ExcelExport::download('Project_Locations.xlsx', 'Project Locations', $columns, $rows);
    }

    public function save(Request $request, Project $project): JsonResponse
    {
        abort_unless($this->canManageProjectLocation($request->user(), $project), 403, 'You can manage locations only for projects in your assigned sector.');

        $validated = $request->validate([
            'country' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:150'],
            'specific_location' => ['required', 'string', 'max:255'],
            'full_address' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $location = DB::transaction(function () use ($project, $request, $validated) {
            $location = ProjectLocation::withTrashed()->firstOrNew(['project_id' => $project->id]);
            if (! $location->exists) {
                $location->created_by = $request->user()->id;
            }

            $location->fill($validated);
            $location->updated_by = $request->user()->id;
            $location->deleted_by = null;

            if ($location->trashed()) {
                $location->restore();
            } else {
                $location->save();
            }

            return $location->load(['createdBy:id,name', 'updatedBy:id,name']);
        });

        return response()->json([
            'message' => 'Project location saved successfully.',
            'location' => [
                'country' => $location->country,
                'region' => $location->region,
                'city' => $location->city,
                'specific_location' => $location->specific_location,
                'full_address' => $location->full_address,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'created_by' => $location->createdBy?->name,
                'created_at' => $location->created_at?->toIso8601String(),
                'updated_by' => $location->updatedBy?->name,
                'updated_at' => $location->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function geocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:255'],
        ]);
        if (! RateLimiter::attempt('project-locations:nominatim', 1, fn () => true, 1)) {
            return response()->json(['message' => 'Please wait a moment before searching again.'], 429)
                ->header('Retry-After', '1');
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'EECProjectPortfolio/1.0 ('.config('app.url').')',
            ])->timeout(8)->get('https://nominatim.openstreetmap.org/search', [
                'format' => 'jsonv2',
                'addressdetails' => 1,
                'limit' => 5,
                'q' => $validated['q'],
            ]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'The place search service is unavailable. You can still select a point directly on the map.'], 502);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return response()->json(['message' => 'The place search service returned an invalid response.'], 502);
        }

        return response()->json(collect($response->json())->map(fn (array $place) => [
            'name' => $place['name'] ?? '',
            'display_name' => $place['display_name'] ?? '',
            'lat' => $place['lat'] ?? null,
            'lon' => $place['lon'] ?? null,
            'address' => $place['address'] ?? [],
        ])->values());
    }

    public function remove(Request $request, Project $project): JsonResponse
    {
        abort_unless($this->canManageProjectLocation($request->user(), $project), 403, 'You can manage locations only for projects in your assigned sector.');

        DB::transaction(function () use ($project, $request) {
            $location = $project->geographicLocation()->firstOrFail();
            $location->deleted_by = $request->user()->id;
            $location->updated_by = $request->user()->id;
            $location->save();
            $location->delete();
        });

        return response()->json(['message' => 'Project location removed successfully.']);
    }

    private function projectPayload(Project $project, bool $includeBudget, bool $canManageLocation = false): array
    {
        $location = $project->geographicLocation;
        $payload = [
            'id' => $project->id,
            'project_code' => $project->project_code,
            'custom_id' => $project->custom_id,
            'project_name' => $project->project_name,
            'project_type' => $project->project_type,
            'status' => $project->status,
            'business_unit' => $project->businessUnit?->name,
            'sector' => $project->sector?->name,
            'manager' => $project->project_manager,
            'legacy_location' => $project->location,
            'can_manage_location' => $canManageLocation,
            'coordinators' => $project->coordinators->pluck('name')->values(),
            'location' => $location ? [
                'country' => $location->country,
                'region' => $location->region,
                'city' => $location->city,
                'specific_location' => $location->specific_location,
                'full_address' => $location->full_address,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'created_by' => $location->createdBy?->name,
                'created_at' => $location->created_at?->toIso8601String(),
                'updated_by' => $location->updatedBy?->name,
                'updated_at' => $location->updated_at?->toIso8601String(),
            ] : null,
        ];

        if ($includeBudget) {
            $payload['budget'] = $project->total_project_value;
        }

        return $payload;
    }

    private function canManageProjectLocation(User $user, Project $project): bool
    {
        if ($user->isSuperadmin()) {
            return true;
        }

        return $user->isAdmin()
            && $user->business_unit_id !== null
            && $user->sector_id !== null
            && (int) $project->business_unit_id === (int) $user->business_unit_id
            && (int) $project->sector_id === (int) $user->sector_id;
    }

    private function filteredProjectsQuery(Request $request): Builder
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'business_unit_id' => ['nullable', 'integer', 'exists:business_units,id'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'status' => ['nullable', 'string', 'max:100'],
            'project_type' => ['nullable', 'string', 'max:100'],
            'location_status' => ['nullable', Rule::in(['assigned', 'unassigned'])],
        ]);

        $query = $this->visibleProjectsQuery($request)
            ->with([
                'businessUnit:id,name',
                'sector:id,name',
                'coordinators:id,name',
                'geographicLocation.createdBy:id,name',
                'geographicLocation.updatedBy:id,name',
            ]);

        if (! empty($filters['business_unit_id'])) {
            $query->where('business_unit_id', $filters['business_unit_id']);
        }
        if (! empty($filters['sector_id'])) {
            $query->where('sector_id', $filters['sector_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['project_type'])) {
            $query->where('project_type', $filters['project_type']);
        }
        if (($filters['location_status'] ?? null) === 'assigned') {
            $query->whereHas('geographicLocation');
        } elseif (($filters['location_status'] ?? null) === 'unassigned') {
            $query->whereDoesntHave('geographicLocation');
        }
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $projects) use ($search) {
                $projects->where('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('custom_id', 'like', "%{$search}%")
                    ->orWhereHas('geographicLocation', function (Builder $location) use ($search) {
                        $location->where('country', 'like', "%{$search}%")
                            ->orWhere('region', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('specific_location', 'like', "%{$search}%")
                            ->orWhere('full_address', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderBy('project_name');
    }

    private function visibleProjectsQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = Project::query();

        if ($user->isUser()) {
            $query->whereHas('coordinators', fn (Builder $coordinators) => $coordinators->whereKey($user->id));
        } elseif ($user->isAdmin() && ! $user->isSuperadmin()) {
            if ($user->business_unit_id) {
                $query->where('business_unit_id', $user->business_unit_id);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($user->isManager()) {
            if ($user->business_unit_id) {
                $query->where('business_unit_id', $user->business_unit_id);
            }
            if ($user->sector_id) {
                $query->where('sector_id', $user->sector_id);
            }
        }

        return $query;
    }
}
