<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\OperationalAlert;
use App\Models\WorkflowRun;
use App\Services\Analytics;
use App\Support\DataScope;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function executive(Request $request)
    {
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);
        $level = $scope->storeId ? 'store' : ($scope->areaId ? 'store' : ($scope->regionId ? 'area' : 'region'));
        $stores = $a->breakdown('store');

        return Inertia::render('dashboard/executive', [
            'filters' => $scope->filters(),
            'kpi' => [
                'sales' => $a->salesSummary(),
                'achievement' => $a->achievement(),
                'activeStores' => $a->activeStores(),
                'attendance' => $a->attendance(),
                'findings' => $a->findings(),
                'alerts' => $scope->applyAllowed(OperationalAlert::query())->whereNull('resolved_at')->count(),
                'timeSaving' => $a->timeSaving(),
                'sync' => $this->syncHealth(),
            ],
            'trend' => $a->trend(),
            'breakdown' => ['level' => $level, 'rows' => $a->breakdown($level)],
            'ranking' => ['top' => array_slice($stores, 0, 5), 'bottom' => array_slice(array_reverse($stores), 0, 5), 'below80' => count(array_filter($stores, fn ($s) => $s['pct'] !== null && $s['pct'] < 80)), 'total' => count($stores)],
            'alerts' => $scope->applyAllowed(OperationalAlert::query())->whereNull('resolved_at')->with('store:id,code,name')->orderByRaw("case severity when 'critical' then 0 when 'warning' then 1 else 2 end")->latest()->limit(6)->get(),
            'activity' => ActivityLog::with('user:id,name')->whereIn('category', ['import', 'workflow', 'report', 'approval'])->latest('id')->limit(8)->get(),
        ]);
    }

    private function syncHealth(): array
    {
        $sources = DataSource::where('is_active', true)->get();
        $failed = ImportBatch::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();

        return [
            'sources' => $sources->count(),
            'healthy' => $sources->filter(fn ($s) => in_array($s->last_status, [null, 'success'], true))->count(),
            'failedSources' => $sources->where('last_status', 'failed')->pluck('name')->values(),
            'failedImports7d' => $failed,
            'lastCommit' => ImportBatch::where('status', 'committed')->max('committed_at'),
            'workflowFailures7d' => WorkflowRun::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count(),
        ];
    }

    public function overview(Request $request)
    {
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);

        return Inertia::render('dashboard/overview', [
            'filters' => $scope->filters(),
            'inventory' => $a->inventory(),
            'attendance' => $a->attendance(),
            'findings' => $a->findings(),
            'compliance' => $a->checklistCompliance(),
            'alertsByType' => $scope->applyAllowed(OperationalAlert::query())->whereNull('resolved_at')->selectRaw('type, severity, count(*) n')->groupBy('type', 'severity')->get(),
            'imports' => ImportBatch::with('user:id,name')->latest('id')->limit(8)->get(['id', 'code', 'dataset', 'original_filename', 'status', 'valid_rows', 'invalid_rows', 'duplicate_rows', 'user_id', 'created_at']),
            'runs' => WorkflowRun::with('workflow:id,code,name')->latest('id')->limit(8)->get(),
            'sync' => $this->syncHealth(),
        ]);
    }
}
