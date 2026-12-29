<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MockApiController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    // OVERVIEW
    Route::get('dashboard', [DashboardController::class, 'executive'])->middleware('can:dashboard.view')->name('dashboard');
    Route::get('operations-overview', [DashboardController::class, 'overview'])->middleware('can:dashboard.view');

    // BUSINESS OPERATIONS
    Route::get('sales', [OperationsController::class, 'sales']);
    Route::get('inventory', [OperationsController::class, 'inventory']);
    Route::get('workforce', [OperationsController::class, 'workforce']);
    Route::get('operations/findings', [OperationsController::class, 'findings']);
    Route::post('operations/findings', [OperationsController::class, 'storeFinding']);
    Route::get('operations/findings/{finding}', [OperationsController::class, 'finding']);
    Route::patch('operations/findings/{finding}', [OperationsController::class, 'updateFinding']);

    // DATA MANAGEMENT
    Route::get('data-sources', [IntegrationController::class, 'sources']);
    Route::post('data-sources', [IntegrationController::class, 'saveSource']);
    Route::put('data-sources/{source}', [IntegrationController::class, 'saveSource']);
    Route::post('data-sources/{source}/sync', [IntegrationController::class, 'syncSource']);
    Route::get('imports', [IntegrationController::class, 'index']);
    Route::post('imports', [IntegrationController::class, 'upload']);
    Route::get('imports/{batch}', [IntegrationController::class, 'show']);
    Route::post('imports/{batch}/sheet', [IntegrationController::class, 'selectSheet']);
    Route::post('imports/{batch}/validate', [IntegrationController::class, 'validateBatch']);
    Route::post('imports/{batch}/commit', [IntegrationController::class, 'commit']);
    Route::post('imports/{batch}/retry', [IntegrationController::class, 'retry']);
    Route::post('imports/{batch}/cancel', [IntegrationController::class, 'cancel']);
    Route::post('imports/{batch}/template', [IntegrationController::class, 'saveTemplate']);
    Route::get('imports/{batch}/errors.csv', [IntegrationController::class, 'errorsCsv']);
    Route::patch('import-rows/{row}', [IntegrationController::class, 'fixRow']);
    Route::post('import-rows/{row}/skip', [IntegrationController::class, 'skipRow']);
    Route::get('mapping-templates', [IntegrationController::class, 'templates']);
    Route::delete('mapping-templates/{template}', [IntegrationController::class, 'deleteTemplate']);
    Route::get('data-quality', [IntegrationController::class, 'quality']);
    Route::get('master-data', fn () => redirect('/master-data/stores'));
    Route::get('master-data/{entity}', [MasterDataController::class, 'index']);
    Route::post('master-data/{entity}', [MasterDataController::class, 'store']);
    Route::put('master-data/{entity}/{id}', [MasterDataController::class, 'update']);
    Route::delete('master-data/{entity}/{id}', [MasterDataController::class, 'destroy']);

    // AUTOMATION
    Route::get('workflows', [AutomationController::class, 'index']);
    Route::post('workflows', [AutomationController::class, 'save']);
    Route::put('workflows/{workflow}', [AutomationController::class, 'save']);
    Route::post('workflows/{workflow}/toggle', [AutomationController::class, 'toggle']);
    Route::post('workflows/{workflow}/run', [AutomationController::class, 'run']);
    Route::get('workflow-runs', [AutomationController::class, 'runs']);
    Route::post('workflow-runs/{run}/retry', [AutomationController::class, 'retry']);
    Route::get('automation-alerts', [AutomationController::class, 'alerts']);
    Route::post('automation-alerts/{alert}/resolve', [AutomationController::class, 'resolveAlert']);

    // REPORTING
    Route::get('reports', [ReportController::class, 'index']);
    Route::post('reports/generate', [ReportController::class, 'generate']);
    Route::get('reports/history', [ReportController::class, 'history']);
    Route::get('reports/{report}/download', [ReportController::class, 'download']);
    Route::post('reports/{report}/submit', [ReportController::class, 'submit']);
    Route::post('report-templates', [ReportController::class, 'saveTemplate']);
    Route::delete('report-templates/{template}', [ReportController::class, 'deleteTemplate']);
    Route::get('report-schedules', [ReportController::class, 'schedules']);
    Route::post('report-schedules', [ReportController::class, 'saveSchedule']);
    Route::put('report-schedules/{schedule}', [ReportController::class, 'saveSchedule']);
    Route::post('report-schedules/{schedule}/run', [ReportController::class, 'runSchedule']);
    Route::delete('report-schedules/{schedule}', [ReportController::class, 'deleteSchedule']);
    Route::get('approvals', [ReportController::class, 'approvals']);
    Route::post('approvals/{approval}/transition', [ReportController::class, 'transition']);

    // NOTIFICATIONS & ADMINISTRATION
    Route::get('notifications', [AdminController::class, 'notifications']);
    Route::post('notifications/read-all', [AdminController::class, 'readAll']);
    Route::post('notifications/{notification}/read', [AdminController::class, 'readNotification']);
    Route::get('admin/users', [AdminController::class, 'users']);
    Route::post('admin/users', [AdminController::class, 'saveUser']);
    Route::put('admin/users/{user}', [AdminController::class, 'saveUser']);
    Route::get('admin/organization', [AdminController::class, 'organization']);
    Route::get('admin/audit-logs', [AdminController::class, 'audit']);
    Route::get('admin/settings', [AdminController::class, 'settings']);
    Route::put('admin/settings', [AdminController::class, 'saveSettings']);

    // MOCK API (SIMULASI) — hanya untuk pengguna login; connector internal memanggil route ini langsung
    Route::get('api/mock/pos/daily-sales', [MockApiController::class, 'dailySales'])->middleware('can:sources.manage');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
