<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('provides Excel downloads for each requested admin listing', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $project = Project::create([
        'project_name' => 'Export Route Project',
        'project_code' => 'ERP-001',
    ]);

    $urls = [
        route('admin.projects.payments.export', $project),
        route('admin.projects.issues.export', ['project' => $project]),
        route('admin.projects.issues.history.export'),
        route('admin.projects.risk.export'),
        route('admin.projects.risk-pool.export'),
        route('admin.projects.risk-pool.eot.export'),
        route('admin.projects.risk-pool.contract-clauses.export'),
        route('admin.material.export'),
        route('admin.material-progress.export'),
    ];

    $pages = [
        route('admin.projects.payments.manage', $project),
        route('admin.projects.issues.manage', $project),
        route('admin.projects.issues.history'),
        route('admin.projects.risk.index'),
        route('admin.projects.risk-pool.index'),
        route('admin.projects.risk-pool.eot'),
        route('admin.projects.risk-pool.contract-clauses'),
        route('admin.material.index'),
        route('admin.material-progress.index'),
    ];

    foreach ($pages as $page) {
        $this->actingAs($admin)
            ->get($page)
            ->assertOk()
            ->assertSee('Export Excel');
    }

    foreach ($urls as $url) {
        $response = $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        expect(substr($response->streamedContent(), 0, 2))->toBe('PK');
    }
});
