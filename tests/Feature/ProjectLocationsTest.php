<?php

use App\Models\BusinessUnit;
use App\Models\Project;
use App\Models\ProjectLocation;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

function locationTestProject(string $name, array $attributes = []): Project
{
    return Project::create(array_merge([
        'project_name' => $name,
        'project_code' => strtoupper(substr(str_replace(' ', '-', $name), 0, 20)),
        'status' => 'active',
    ], $attributes));
}

function locationTestData(array $attributes = []): array
{
    return array_merge([
        'country' => 'Ethiopia',
        'region' => 'Addis Ababa',
        'city' => 'Addis Ababa',
        'specific_location' => 'Project site',
        'full_address' => 'Addis Ababa, Ethiopia',
        'latitude' => 9.03,
        'longitude' => 38.74,
    ], $attributes);
}

it('shows the locations workspace and exposes only projects in the signed-in user scope', function () {
    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
    $coordinator = User::factory()->create(['role' => 'user', 'is_active' => true]);
    $assignedProject = locationTestProject('Assigned Project');
    $otherProject = locationTestProject('Other Project');
    $assignedProject->coordinators()->attach($coordinator->id);
    ProjectLocation::create(array_merge(locationTestData(), [
        'project_id' => $assignedProject->id,
        'created_by' => $superadmin->id,
        'updated_by' => $superadmin->id,
    ]));

    $this->actingAs($coordinator)
        ->get(route('admin.locations.index'))
        ->assertOk()
        ->assertSee('Locations')
        ->assertSee('Geographical Project Directory')
        ->assertDontSee('Project Portfolio')
        ->assertDontSee('Manage Project Location');

    $this->actingAs($superadmin)
        ->get(route('admin.locations.index'))
        ->assertOk()
        ->assertSee('Manage Project Location')
        ->assertDontSee('Update project details')
        ->assertSee('registerProjectSelect');

    $this->actingAs($coordinator)
        ->getJson(route('admin.locations.data'))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $assignedProject->id)
        ->assertJsonPath('statistics.mapped', 1)
        ->assertJsonPath('statistics.unassigned', 0);

    $this->actingAs($superadmin)
        ->getJson(route('admin.locations.data'))
        ->assertOk()
        ->assertJsonCount(2, 'projects')
        ->assertJsonPath('statistics.total', 2)
        ->assertJsonPath('statistics.mapped', 1)
        ->assertJsonPath('statistics.unassigned', 1);

    $this->actingAs($superadmin)
        ->getJson(route('admin.locations.data', ['location_status' => 'unassigned']))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $otherProject->id);

    $this->actingAs($superadmin)
        ->getJson(route('admin.locations.data', ['search' => 'Assigned Project']))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $assignedProject->id);
});

it('allows superadmins to assign, update, remove and reassign a project location', function () {
    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
    $project = locationTestProject('Location Lifecycle');

    $this->actingAs($superadmin)
        ->putJson(route('admin.locations.save', $project), locationTestData())
        ->assertOk()
        ->assertJsonPath('location.country', 'Ethiopia');

    $location = ProjectLocation::withTrashed()->where('project_id', $project->id)->firstOrFail();
    expect($location->created_by)->toBe($superadmin->id)
        ->and($location->updated_by)->toBe($superadmin->id)
        ->and($location->latitude)->toBe(9.03);

    $this->actingAs($superadmin)
        ->putJson(route('admin.locations.save', $project), locationTestData([
            'specific_location' => 'Updated project site',
            'latitude' => -90,
            'longitude' => 180,
        ]))
        ->assertOk();

    expect(ProjectLocation::where('project_id', $project->id)->count())->toBe(1)
        ->and($location->fresh()->specific_location)->toBe('Updated project site');

    $this->actingAs($superadmin)
        ->deleteJson(route('admin.locations.remove', $project))
        ->assertOk();

    expect($location->fresh()->trashed())->toBeTrue()
        ->and($location->fresh()->deleted_by)->toBe($superadmin->id);

    $this->actingAs($superadmin)
        ->putJson(route('admin.locations.save', $project), locationTestData(['specific_location' => 'Restored site']))
        ->assertOk();

    expect(ProjectLocation::where('project_id', $project->id)->count())->toBe(1)
        ->and($location->fresh()->trashed())->toBeFalse()
        ->and($location->fresh()->specific_location)->toBe('Restored site');
});

it('validates geographic coordinates and blocks location writes for other roles', function () {
    $project = locationTestProject('Protected Project');
    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);

    $this->actingAs($superadmin)
        ->putJson(route('admin.locations.save', $project), locationTestData(['latitude' => 91]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude']);

    foreach (['admin', 'manager', 'user'] as $role) {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)
            ->putJson(route('admin.locations.save', $project), locationTestData())
            ->assertForbidden();

        $this->actingAs($user)
            ->deleteJson(route('admin.locations.remove', $project))
            ->assertForbidden();
    }
});

it('keeps admin and manager project results inside their organizational scope', function () {
    $unitA = BusinessUnit::create(['name' => 'Location Unit A', 'code' => 'LOC-A']);
    $unitB = BusinessUnit::create(['name' => 'Location Unit B', 'code' => 'LOC-B']);
    $sectorA = Sector::create(['business_unit_id' => $unitA->id, 'name' => 'Sector A']);
    $sectorB = Sector::create(['business_unit_id' => $unitA->id, 'name' => 'Sector B']);
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'business_unit_id' => $unitA->id,
        'sector_id' => $sectorA->id,
    ]);
    $manager = User::factory()->create([
        'role' => 'manager',
        'is_active' => true,
        'business_unit_id' => $unitA->id,
        'sector_id' => $sectorA->id,
    ]);
    $inScope = locationTestProject('In Scope Project', ['business_unit_id' => $unitA->id, 'sector_id' => $sectorA->id]);
    $otherSector = locationTestProject('Other Sector Project', ['business_unit_id' => $unitA->id, 'sector_id' => $sectorB->id]);
    $noSector = locationTestProject('No Sector Project', ['business_unit_id' => $unitA->id]);
    locationTestProject('Other Unit Project', ['business_unit_id' => $unitB->id]);
    ProjectLocation::create(array_merge(locationTestData(['specific_location' => 'Existing site']), [
        'project_id' => $inScope->id,
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ]));

    $this->actingAs($admin)
        ->getJson(route('admin.locations.data'))
        ->assertOk()
        ->assertJsonCount(3, 'projects')
        ->assertJsonFragment(['id' => $inScope->id, 'can_manage_location' => true])
        ->assertJsonFragment(['specific_location' => 'Existing site'])
        ->assertJsonFragment(['id' => $otherSector->id, 'can_manage_location' => false])
        ->assertJsonFragment(['id' => $noSector->id, 'can_manage_location' => false]);

    $this->actingAs($admin)
        ->getJson(route('admin.locations.data', ['business_unit_id' => $unitB->id]))
        ->assertOk()
        ->assertJsonCount(0, 'projects');

    $this->actingAs($admin)
        ->putJson(route('admin.locations.save', $inScope), locationTestData())
        ->assertOk();

    $this->actingAs($admin)
        ->putJson(route('admin.locations.save', $otherSector), locationTestData())
        ->assertForbidden();

    $this->actingAs($admin)
        ->putJson(route('admin.locations.save', $noSector), locationTestData())
        ->assertForbidden();

    $this->actingAs($admin)
        ->deleteJson(route('admin.locations.remove', $inScope))
        ->assertOk();

    $this->actingAs($admin)
        ->deleteJson(route('admin.locations.remove', $otherSector))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.locations.index'))
        ->assertOk()
        ->assertSee('Manage Project Location');

    $this->actingAs($manager)
        ->getJson(route('admin.locations.data'))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $inScope->id)
        ->assertJsonMissingPath('projects.0.budget');

    $this->actingAs($manager)
        ->get(route('admin.locations.index'))
        ->assertOk()
        ->assertDontSee('Manage Project Location');
});

it('exports scoped project location information as an Excel workbook', function () {
    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
    $project = locationTestProject('Exported Project', ['contract_budget' => 125000]);
    ProjectLocation::create(array_merge(locationTestData(), [
        'project_id' => $project->id,
        'created_by' => $superadmin->id,
        'updated_by' => $superadmin->id,
    ]));

    $response = $this->actingAs($superadmin)
        ->get(route('admin.locations.export'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tempFile = tempnam(sys_get_temp_dir(), 'locations-export-test-');
    file_put_contents($tempFile, $response->streamedContent());

    try {
        $sheet = IOFactory::load($tempFile)->getActiveSheet();
        expect($sheet->getHighestDataRow())->toBe(2)
            ->and($sheet->getCell('A2')->getValue())->toBe($project->project_code)
            ->and($sheet->getCell('I2')->getValue())->toBe('Ethiopia');
    } finally {
        unlink($tempFile);
    }
});

it('uses the rate-limited Nominatim proxy only on an explicit search', function () {
    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
    Http::fake([
        'nominatim.openstreetmap.org/search*' => Http::response([[
            'name' => 'Addis Ababa',
            'display_name' => 'Addis Ababa, Ethiopia',
            'lat' => '9.03',
            'lon' => '38.74',
            'address' => ['city' => 'Addis Ababa', 'country' => 'Ethiopia'],
        ]], 200),
    ]);

    $this->actingAs($superadmin)
        ->getJson(route('admin.locations.geocode', ['q' => 'Addis Ababa']))
        ->assertOk()
        ->assertJsonPath('0.address.country', 'Ethiopia');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://nominatim.openstreetmap.org/search')
        && str_contains($request->header('User-Agent')[0] ?? '', 'EECProjectPortfolio'));

    $this->actingAs($superadmin)
        ->getJson(route('admin.locations.geocode', ['q' => 'Another place']))
        ->assertTooManyRequests();

    Http::assertSentCount(1);
});
