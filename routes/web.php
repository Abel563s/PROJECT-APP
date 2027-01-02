<?php

use App\Http\Controllers\Admin\BusinessUnitController;
use App\Http\Controllers\Admin\ContractClauseController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EotPoolController;
use App\Http\Controllers\Admin\MaterialController;
use App\Http\Controllers\Admin\MaterialProgressController;
use App\Http\Controllers\Admin\ProjectSiteController;
use App\Http\Controllers\Admin\ProjectLocationController;
use App\Http\Controllers\Admin\RiskCategoryController;
use App\Http\Controllers\Admin\RiskPoolController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\FirstLoginPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Protected Routes
Route::middleware(['auth', 'password.change.required'])->group(function () {
    Route::get('password/first-login', [FirstLoginPasswordController::class, 'edit'])->name('password.first-login.edit');
    Route::put('password/first-login', [FirstLoginPasswordController::class, 'update'])->name('password.first-login.update');

    // Dashboard - accessible by all authenticated users
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Admin Routes
    Route::middleware(['role:admin|manager|user', 'role.write', 'admin.business-unit'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/data', [AdminDashboardController::class, 'data'])->name('dashboard.data');

        // Project Locations
        Route::get('/locations', [ProjectLocationController::class, 'index'])->name('locations.index');
        Route::get('/locations/data', [ProjectLocationController::class, 'data'])->name('locations.data');
        Route::get('/locations/export', [ProjectLocationController::class, 'export'])->name('locations.export');
        Route::middleware('role:admin')->group(function () {
            Route::get('/locations/geocode', [ProjectLocationController::class, 'geocode'])->name('locations.geocode');
            Route::put('/locations/{project}', [ProjectLocationController::class, 'save'])->name('locations.save');
            Route::delete('/locations/{project}', [ProjectLocationController::class, 'remove'])->name('locations.remove');
        });

        // Project Risk
        Route::get('/projects/risk/export', [\App\Http\Controllers\ProjectController::class, 'exportRiskIndex'])->name('projects.risk.export');
        Route::get('/projects/risk', [\App\Http\Controllers\ProjectController::class, 'riskIndex'])->name('projects.risk.index');
        Route::get('/projects/risk/manage/{project}', [\App\Http\Controllers\ProjectController::class, 'riskManage'])->name('projects.risk.manage');
        Route::get('/projects/risk/manage/{project}/create-modal', [\App\Http\Controllers\ProjectController::class, 'riskCreateModal'])->name('projects.risk.create-modal');
        Route::get('/projects/risk/manage/{project}/pool-risks', [\App\Http\Controllers\ProjectController::class, 'poolRisksByCategory'])->name('projects.risk.pool-risks');
        Route::post('/projects/risk/manage/{project}', [\App\Http\Controllers\ProjectController::class, 'riskStore'])->name('projects.risk.store');
        Route::get('/projects/risk/{risk}/view-modal', [\App\Http\Controllers\ProjectController::class, 'riskViewModal'])->name('projects.risk.view-modal');
        Route::get('/projects/risk/{risk}/edit-modal', [\App\Http\Controllers\ProjectController::class, 'riskEditModal'])->name('projects.risk.edit-modal');
        Route::put('/projects/risk/{risk}', [\App\Http\Controllers\ProjectController::class, 'riskUpdate'])->name('projects.risk.update');
        Route::delete('/projects/risk/{risk}', [\App\Http\Controllers\ProjectController::class, 'riskDestroy'])->name('projects.risk.destroy');

        // Risk Pool (centralized repository)
        Route::get('/projects/risk-pool', [RiskPoolController::class, 'index'])->name('projects.risk-pool.index');
        Route::get('/projects/risk-pool/export', [RiskPoolController::class, 'export'])->name('projects.risk-pool.export');
        Route::get('/projects/risk-pool/eot', [EotPoolController::class, 'index'])->name('projects.risk-pool.eot');
        Route::get('/projects/risk-pool/eot/export', [EotPoolController::class, 'export'])->name('projects.risk-pool.eot.export');
        Route::get('/projects/risk-pool/eot/create-modal', [EotPoolController::class, 'create'])->name('projects.risk-pool.eot.create-modal');
        Route::get('/projects/risk-pool/eot/suggest-id', [EotPoolController::class, 'suggestId'])->name('projects.risk-pool.eot.suggest-id');
        Route::post('/projects/risk-pool/eot', [EotPoolController::class, 'store'])->name('projects.risk-pool.eot.store');
        Route::get('/projects/risk-pool/eot/categories', [EotPoolController::class, 'categories'])->name('projects.risk-pool.eot.categories.index');
        Route::post('/projects/risk-pool/eot/categories', [EotPoolController::class, 'storeCategory'])->name('projects.risk-pool.eot.categories.store');
        Route::put('/projects/risk-pool/eot/categories/{category}', [EotPoolController::class, 'updateCategory'])->name('projects.risk-pool.eot.categories.update');
        Route::delete('/projects/risk-pool/eot/categories/{category}', [EotPoolController::class, 'destroyCategory'])->name('projects.risk-pool.eot.categories.destroy');
        Route::get('/projects/risk-pool/eot/{eot}', [EotPoolController::class, 'show'])->name('projects.risk-pool.eot.show');
        Route::get('/projects/risk-pool/eot/{eot}/edit-modal', [EotPoolController::class, 'edit'])->name('projects.risk-pool.eot.edit-modal');
        Route::put('/projects/risk-pool/eot/{eot}', [EotPoolController::class, 'update'])->name('projects.risk-pool.eot.update');
        Route::delete('/projects/risk-pool/eot/{eot}', [EotPoolController::class, 'destroy'])->name('projects.risk-pool.eot.destroy');
        Route::get('/projects/risk-pool/contract-clauses', [ContractClauseController::class, 'index'])->name('projects.risk-pool.contract-clauses');
        Route::get('/projects/risk-pool/contract-clauses/export', [ContractClauseController::class, 'export'])->name('projects.risk-pool.contract-clauses.export');
        Route::get('/projects/risk-pool/contract-clauses/create-modal', [ContractClauseController::class, 'create'])->name('projects.risk-pool.contract-clauses.create-modal');
        Route::post('/projects/risk-pool/contract-clauses', [ContractClauseController::class, 'store'])->name('projects.risk-pool.contract-clauses.store');
        Route::get('/projects/risk-pool/contract-clauses/{clause}/view-modal', [ContractClauseController::class, 'show'])->name('projects.risk-pool.contract-clauses.show');
        Route::get('/projects/risk-pool/contract-clauses/{clause}/edit-modal', [ContractClauseController::class, 'edit'])->name('projects.risk-pool.contract-clauses.edit-modal');
        Route::put('/projects/risk-pool/contract-clauses/{clause}', [ContractClauseController::class, 'update'])->name('projects.risk-pool.contract-clauses.update');
        Route::delete('/projects/risk-pool/contract-clauses/{clause}', [ContractClauseController::class, 'destroy'])->name('projects.risk-pool.contract-clauses.destroy');
        Route::get('/projects/risk-pool/create-modal', [RiskPoolController::class, 'create'])->name('projects.risk-pool.create-modal');
        Route::get('/projects/risk-pool/suggest-id', [RiskPoolController::class, 'suggestId'])->name('projects.risk-pool.suggest-id');
        Route::post('/projects/risk-pool', [RiskPoolController::class, 'store'])->name('projects.risk-pool.store');
        Route::post('/projects/risk-pool/bulk', [RiskPoolController::class, 'bulkStore'])->name('projects.risk-pool.bulk-store');

        // Risk Pool categories (admin only)
        Route::get('/projects/risk-pool/categories', [RiskCategoryController::class, 'index'])->name('projects.risk-pool.categories.index');
        Route::post('/projects/risk-pool/categories', [RiskCategoryController::class, 'store'])->name('projects.risk-pool.categories.store');
        Route::put('/projects/risk-pool/categories/{risk_category}', [RiskCategoryController::class, 'update'])->name('projects.risk-pool.categories.update');
        Route::delete('/projects/risk-pool/categories/{risk_category}', [RiskCategoryController::class, 'destroy'])->name('projects.risk-pool.categories.destroy');

        Route::get('/projects/risk-pool/{risk}', [RiskPoolController::class, 'show'])->name('projects.risk-pool.show');
        Route::get('/projects/risk-pool/{risk}/edit-modal', [RiskPoolController::class, 'edit'])->name('projects.risk-pool.edit-modal');
        Route::put('/projects/risk-pool/{risk}', [RiskPoolController::class, 'update'])->name('projects.risk-pool.update');
        Route::delete('/projects/risk-pool/{risk}', [RiskPoolController::class, 'destroy'])->name('projects.risk-pool.destroy');

        Route::get('/projects/closeout', [\App\Http\Controllers\ProjectController::class, 'closeoutIndex'])->name('projects.closeout.index');
        Route::get('/projects/{project}/closeout', [\App\Http\Controllers\ProjectController::class, 'closeoutShow'])->name('projects.closeout.show');
        Route::get('/projects/analytics', [\App\Http\Controllers\ProjectController::class, 'analytics'])->name('projects.analytics');
        Route::get('/projects/ror', [\App\Http\Controllers\ProjectController::class, 'rorIndex'])->name('projects.ror.index');
        Route::get('/projects/sep', [\App\Http\Controllers\ProjectController::class, 'sepIndex'])->name('projects.sep.index');

        Route::get('/projects/issues', [\App\Http\Controllers\Admin\IssueController::class, 'index'])->name('projects.issues.index');
        Route::get('/projects/issues/history', [\App\Http\Controllers\Admin\IssueController::class, 'history'])->name('projects.issues.history');
        Route::get('/projects/issues/history/export', [\App\Http\Controllers\Admin\IssueController::class, 'exportHistory'])->name('projects.issues.history.export');

        // Project Payments
        Route::get('/projects/payments', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'index'])->name('projects.payments.index');
        Route::get('/projects/{project}/payments', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'manage'])->name('projects.payments.manage');
        Route::get('/projects/{project}/payments/export', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'export'])->name('projects.payments.export');
        Route::get('/projects/{project}/payments/create-modal', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'create'])->name('projects.payments.create-modal');
        Route::post('/projects/{project}/payments', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'store'])->name('projects.payments.store');
        Route::get('/payments/{payment}', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'show'])->name('projects.payments.show');
        Route::get('/payments/{payment}/edit-modal', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'edit'])->name('projects.payments.edit-modal');
        Route::put('/payments/{payment}', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'update'])->name('projects.payments.update');
        Route::delete('/payments/{payment}', [\App\Http\Controllers\Admin\ProjectPaymentController::class, 'destroy'])->name('projects.payments.destroy');

        Route::get('/projects/export', [\App\Http\Controllers\ProjectController::class, 'export'])->name('projects.export');
        Route::resource('projects', \App\Http\Controllers\ProjectController::class);
        Route::get('/projects/import/template', [\App\Http\Controllers\ProjectController::class, 'importTemplate'])->name('projects.import.template');
        Route::post('/projects/import/preview', [\App\Http\Controllers\ProjectController::class, 'importPreview'])->name('projects.import.preview');
        Route::post('/projects/import', [\App\Http\Controllers\ProjectController::class, 'importStore'])->name('projects.import.store');
        Route::get('/projects/import/{batchId}/errors', [\App\Http\Controllers\ProjectController::class, 'importErrors'])->name('projects.import.errors');
        Route::patch('/projects/{project}/toggle-status', [\App\Http\Controllers\ProjectController::class, 'toggleStatus'])->name('projects.toggle-status');
        Route::get('/projects/next-code', [\App\Http\Controllers\ProjectController::class, 'nextCode'])->name('projects.next-code');
        Route::get('/projects/{project}/issues', [\App\Http\Controllers\Admin\IssueController::class, 'manage'])->name('projects.issues.manage');
        Route::get('/projects/{project}/issues/export', [\App\Http\Controllers\Admin\IssueController::class, 'exportProjectIssues'])->name('projects.issues.export');
        Route::get('/projects/{project}/issues/create-modal', [\App\Http\Controllers\Admin\IssueController::class, 'create'])->name('projects.issues.create-modal');
        Route::post('/projects/{project}/issues', [\App\Http\Controllers\Admin\IssueController::class, 'store'])->name('projects.issues.store');
        Route::get('/projects/issues/report', [\App\Http\Controllers\ProjectController::class, 'issuesReport'])->name('projects.issues.report');
        Route::get('/projects/issues/{issue}', [\App\Http\Controllers\Admin\IssueController::class, 'show'])->name('projects.issues.show');
        Route::get('/projects/issues/{issue}/edit', [\App\Http\Controllers\Admin\IssueController::class, 'edit'])->name('projects.issues.edit');
        Route::put('/projects/issues/{issue}', [\App\Http\Controllers\Admin\IssueController::class, 'update'])->name('projects.issues.update');
        Route::delete('/projects/issues/{issue}', [\App\Http\Controllers\Admin\IssueController::class, 'destroy'])->name('projects.issues.destroy');
        Route::get('/projects/search', [\App\Http\Controllers\ProjectController::class, 'search'])->name('projects.search');
        Route::get('/progress-updates/export', [\App\Http\Controllers\Admin\ProjectProgressUpdateController::class, 'export'])->name('progress-updates.export');
        Route::resource('progress-updates', \App\Http\Controllers\Admin\ProjectProgressUpdateController::class);
        Route::resource('weekly-updates', \App\Http\Controllers\Admin\ProjectWeeklyUpdateController::class);

        // Material Tracker
        Route::get('material/export', [MaterialController::class, 'export'])->name('material.export');
        Route::resource('material', MaterialController::class);
        Route::get('material-progress', [MaterialProgressController::class, 'index'])->name('material-progress.index');
        Route::get('material-progress/export', [MaterialProgressController::class, 'export'])->name('material-progress.export');
        Route::get('material-progress/{material}', [MaterialProgressController::class, 'show'])->name('material-progress.show');
        Route::get('material-report', [MaterialProgressController::class, 'report'])->name('material.report');
        Route::get('projects/search', [\App\Http\Controllers\ProjectController::class, 'search'])->name('projects.search');
        Route::resource('project-sites', ProjectSiteController::class)->only(['index', 'create', 'store', 'update', 'destroy']);

        // System Settings
        Route::get('/settings', [SystemSettingController::class, 'index'])->name('settings.index');
        Route::patch('/settings/account', [SystemSettingController::class, 'updateAccount'])->name('settings.account.update');
        Route::post('/settings', [SystemSettingController::class, 'updateSetting'])->name('settings.update');
        Route::patch('/settings/profile', [SystemSettingController::class, 'updateProfile'])->name('settings.profile.update');
        Route::put('/settings/password', [SystemSettingController::class, 'updatePassword'])->name('settings.password.update');

        // User Management / Access Control
        Route::middleware('role:admin')->group(function () {
            Route::resource('users', AdminUserController::class)->except(['index', 'show']);
            Route::get('/users/{user}/password-modal', [AdminUserController::class, 'passwordModal'])->name('users.password.modal');
            Route::get('/roles', [AdminUserController::class, 'roles'])->name('roles.index');
            Route::get('/roles/coordinator-directory', [AdminUserController::class, 'coordinatorDirectory'])->name('roles.coordinator-directory');
        });

        // Business Unit & Sector Management (Superadmin only)
        Route::middleware('role:superadmin')->group(function () {
            Route::get('/business-units', [BusinessUnitController::class, 'index'])->name('business-units.index');
            Route::get('/business-units/manage', [BusinessUnitController::class, 'manageHtml'])->name('business-units.manage');
            Route::post('/business-units', [BusinessUnitController::class, 'store'])->name('business-units.store');
            Route::get('/business-units/{businessUnit}', [BusinessUnitController::class, 'show'])->name('business-units.show');
            Route::get('/business-units/{businessUnit}/sectors', [BusinessUnitController::class, 'sectors'])->name('business-units.sectors');
            Route::put('/business-units/{businessUnit}', [BusinessUnitController::class, 'update'])->name('business-units.update');
            Route::delete('/business-units/{businessUnit}', [BusinessUnitController::class, 'destroy'])->name('business-units.destroy');
            Route::patch('/business-units/{businessUnit}/toggle-status', [BusinessUnitController::class, 'toggleStatus'])->name('business-units.toggle-status');

            Route::post('/sectors', [BusinessUnitController::class, 'storeSector'])->name('sectors.store');
            Route::get('/sectors/{sector}', [BusinessUnitController::class, 'showSector'])->name('sectors.show');
            Route::put('/sectors/{sector}', [BusinessUnitController::class, 'updateSector'])->name('sectors.update');
            Route::delete('/sectors/{sector}', [BusinessUnitController::class, 'destroySector'])->name('sectors.destroy');
            Route::patch('/sectors/{sector}/toggle-status', [BusinessUnitController::class, 'toggleSectorStatus'])->name('sectors.toggle-status');

            Route::get('/organization/dropdown-data', [BusinessUnitController::class, 'dropdownData'])->name('organization.dropdown');
        });

        Route::middleware('role:admin')->group(function () {
            Route::get('/organization/admin-dropdown-data', [BusinessUnitController::class, 'adminDropdownData'])->name('organization.admin-dropdown');
        });

    });

    // Notification Routes
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
});
