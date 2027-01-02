<?php

use App\Models\Project;
use App\Models\BusinessUnit;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function projectStatusTestAdmin(): User
{
    $unit = BusinessUnit::create(['name' => 'Project Status Test Unit', 'code' => 'STATUS-UNIT']);

    return User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'business_unit_id' => $unit->id,
    ]);
}

it('shows the project status select in the create modal with the correct defaults', function () {
    $admin = projectStatusTestAdmin();

    $html = $this->actingAs($admin)
        ->get(route('admin.projects.create', ['partial' => 1]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Project Status')
        ->and(strpos($html, 'value="in progress" selected'))->not->toBeFalse()
        ->and(strpos($html, 'value="suspended"'))->not->toBeFalse()
        ->and(preg_match('/value="completed"[^>]*disabled/', $html))->toBe(1);
});

it('stores a manually chosen suspended project status', function () {
    $admin = projectStatusTestAdmin();

    $this->actingAs($admin)->post(route('admin.projects.store'), [
        'project_name' => 'Suspended Status Project',
        'project_code' => 'SSP-001',
        'status' => 'suspended',
    ])->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'project_code' => 'SSP-001',
        'status' => 'suspended',
    ]);
});

it('auto-completes the status when an actual finish date is provided', function () {
    $admin = projectStatusTestAdmin();

    $this->actingAs($admin)->post(route('admin.projects.store'), [
        'project_name' => 'Completed Via Finish Date',
        'project_code' => 'CFN-001',
        'status' => 'suspended',
        'actual_finish_date' => '2026-10-20',
    ])->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'project_code' => 'CFN-001',
        'status' => 'completed',
    ]);
});

it('updates a project status from suspended to in progress', function () {
    $admin = projectStatusTestAdmin();
    $project = Project::create([
        'project_name' => 'Edit Status Project',
        'project_code' => 'ESP-001',
        'business_unit_id' => $admin->business_unit_id,
        'status' => 'suspended',
    ]);

    $this->actingAs($admin)->put(route('admin.projects.update', $project), [
        'project_name' => 'Edit Status Project',
        'status' => 'in progress',
    ])->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'project_code' => 'ESP-001',
        'status' => 'in progress',
    ]);
});

it('saves edit-modal delivery methods for admins and superadmins', function () {
    $unit = BusinessUnit::create(['name' => 'Update Modal Unit', 'code' => 'UPD-MOD']);
    $sector = Sector::create(['business_unit_id' => $unit->id, 'name' => 'Update Modal Sector']);
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'business_unit_id' => $unit->id,
    ]);
    $adminProject = Project::create([
        'project_name' => 'Admin Modal Project',
        'project_code' => 'AMP-001',
        'business_unit_id' => $unit->id,
        'sector_id' => $sector->id,
        'status' => 'in progress',
        'delivery_method' => 'DBB',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.projects.update', $adminProject), [
            'project_name' => 'Admin Modal Project Updated',
            'status' => 'in progress',
            'delivery_method' => 'PPP',
            'sector_id' => $sector->id,
        ])
        ->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'id' => $adminProject->id,
        'project_name' => 'Admin Modal Project Updated',
        'delivery_method' => 'PPP',
    ]);

    $superadmin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
    $superadminProject = Project::create([
        'project_name' => 'Superadmin Modal Project',
        'project_code' => 'SMP-001',
        'business_unit_id' => $unit->id,
        'sector_id' => $sector->id,
        'status' => 'in progress',
        'delivery_method' => 'DB',
    ]);

    $this->actingAs($superadmin)
        ->put(route('admin.projects.update', $superadminProject), [
            'project_name' => 'Superadmin Modal Project Updated',
            'status' => 'in progress',
            'delivery_method' => 'EPC Turnkey',
            'business_unit_id' => $unit->id,
            'sector_id' => $sector->id,
        ])
        ->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'id' => $superadminProject->id,
        'project_name' => 'Superadmin Modal Project Updated',
        'delivery_method' => 'EPC Turnkey',
    ]);
});

it('allows project coordinators to update assigned projects without submitting organizational assignments', function () {
    $unit = BusinessUnit::create(['name' => 'Coordinator Update Unit', 'code' => 'COORD-UPD']);
    $sector = Sector::create(['business_unit_id' => $unit->id, 'name' => 'Coordinator Update Sector']);
    $coordinator = User::factory()->create(['role' => 'user', 'is_active' => true]);
    $project = Project::create([
        'project_name' => 'Coordinator Modal Project',
        'project_code' => 'CMP-001',
        'business_unit_id' => $unit->id,
        'sector_id' => $sector->id,
        'status' => 'in progress',
        'delivery_method' => 'DB',
    ]);
    $project->coordinators()->attach($coordinator->id);

    $this->actingAs($coordinator)
        ->get(route('admin.projects.edit', ['project' => $project->id, 'partial' => 1]))
        ->assertOk()
        ->assertDontSee('name="sector_id"');

    $this->actingAs($coordinator)
        ->put(route('admin.projects.update', $project), [
            'project_name' => 'Coordinator Modal Project Updated',
            'status' => 'in progress',
            'delivery_method' => 'BOT',
        ])
        ->assertRedirect(route('admin.projects.index'));

    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'project_name' => 'Coordinator Modal Project Updated',
        'delivery_method' => 'BOT',
        'sector_id' => $sector->id,
    ]);
});

it('keeps project edit access view-only for managers', function () {
    $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
    $project = Project::create([
        'project_name' => 'Manager View-only Project',
        'project_code' => 'MVP-001',
        'status' => 'in progress',
    ]);

    $this->actingAs($manager)
        ->get(route('admin.projects.edit', ['project' => $project->id, 'partial' => 1]))
        ->assertForbidden();

    $this->actingAs($manager)
        ->put(route('admin.projects.update', $project), [
            'project_name' => 'Should Not Update',
            'status' => 'in progress',
        ])
        ->assertForbidden();
});

it('renders a static (non-clickable) project status pill in the table', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

    $html = $this->actingAs($admin)->get(route('admin.projects.index'))->assertOk()->getContent();

    expect(strpos($html, 'toggleStatus'))->toBeFalse()
        ->and(strpos($html, 'Click to toggle status'))->toBeFalse()
        ->and(strpos($html, 'Suspended'))->not->toBeFalse();
});
