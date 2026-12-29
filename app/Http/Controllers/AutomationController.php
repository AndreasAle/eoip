<?php

namespace App\Http\Controllers;

use App\Models\OperationalAlert;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Support\Audit;
use App\Support\DataScope;
use App\Workflows\Actions;
use App\Workflows\WorkflowEngine;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AutomationController extends Controller
{
    public function __construct(private WorkflowEngine $engine) {}

    public function index(Request $request)
    {
        $this->authorize('workflows.view');

        return Inertia::render('automation/workflows', [
            'workflows' => Workflow::withCount(['runs', 'runs as failed_count' => fn ($q) => $q->where('status', 'failed')])->with(['runs' => fn ($q) => $q->limit(1)])->orderBy('code')->get(),
            'triggers' => WorkflowEngine::triggers(),
            'actions' => Actions::LABELS,
            'canManage' => $request->user()->can('workflows.manage'),
        ]);
    }

    public function save(Request $request, ?Workflow $workflow = null)
    {
        $this->authorize('workflows.manage');
        $data = $request->validate([
            'name' => 'required|string|max:160', 'description' => 'nullable|string|max:1000',
            'trigger' => 'required|in:'.implode(',', array_keys(WorkflowEngine::triggers())),
            'action' => 'required|in:'.implode(',', array_keys(Actions::LABELS)),
            'conditions.dataset' => 'nullable|in:sales,targets,inventory,attendance,audit',
            'conditions.threshold' => 'nullable|numeric|min:1|max:200',
            'conditions.min_duplicates' => 'nullable|integer|min:1',
            'notify_roles' => 'array', 'notify_roles.*' => 'in:area_manager,regional_manager,store_manager,operations_officer,director',
            'max_retries' => 'required|integer|min:0|max:10', 'is_enabled' => 'boolean',
        ]);
        $payload = [
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'trigger' => $data['trigger'], 'action' => $data['action'],
            'conditions' => array_filter($data['conditions'] ?? [], fn ($v) => $v !== null && $v !== ''),
            'action_params' => ['notify_roles' => $data['notify_roles'] ?? ['area_manager']],
            'max_retries' => $data['max_retries'], 'is_enabled' => $data['is_enabled'] ?? true,
        ];
        if ($workflow) {
            $before = $workflow->only(array_keys($payload));
            $workflow->update($payload);
        } else {
            $workflow = Workflow::create($payload + ['code' => 'WF-'.str_pad((string) (Workflow::count() + 1), 2, '0', STR_PAD_LEFT), 'created_by' => $request->user()->id]);
        }
        Audit::log('workflow', isset($before) ? 'update' : 'create', ($workflow->wasRecentlyCreated ? 'Membuat' : 'Mengubah')." workflow {$workflow->code}", $workflow, ['before' => $before ?? null, 'after' => $payload]);

        return redirect('/workflows')->with('success', "Workflow {$workflow->code} tersimpan");
    }

    public function toggle(Request $request, Workflow $workflow)
    {
        $this->authorize('workflows.manage');
        $workflow->update(['is_enabled' => ! $workflow->is_enabled]);
        Audit::log('workflow', $workflow->is_enabled ? 'enable' : 'disable', ($workflow->is_enabled ? 'Mengaktifkan' : 'Menonaktifkan')." {$workflow->code}", $workflow);

        return back()->with('success', $workflow->code.($workflow->is_enabled ? ' aktif' : ' nonaktif'));
    }

    public function run(Request $request, Workflow $workflow)
    {
        $this->authorize('workflows.manage');
        $run = $this->engine->runManually($workflow, $request->input('date'));

        return redirect('/workflow-runs?highlight='.$run?->id)->with($run?->status === 'success' ? 'success' : 'error', "{$workflow->code}: ".($run?->result ?? $run?->error ?? 'tidak dijalankan'));
    }

    public function runs(Request $request)
    {
        $this->authorize('workflows.view');
        $q = WorkflowRun::with('workflow:id,code,name,max_retries');
        foreach (['status', 'workflow_id'] as $f) {
            if ($v = $request->string($f)->toString()) $q->where($f, $v);
        }

        return Inertia::render('automation/runs', [
            'runs' => $q->latest('id')->paginate(25)->withQueryString(),
            'filters' => $request->only(['status', 'workflow_id', 'highlight']),
            'workflows' => Workflow::orderBy('code')->get(['id', 'code', 'name']),
            'canManage' => $request->user()->can('workflows.manage'),
        ]);
    }

    public function retry(Request $request, WorkflowRun $run)
    {
        $this->authorize('workflows.manage');

        return $this->attempt(fn () => $this->engine->retry($run) && null, 'Eksekusi diulang; lihat status terbaru');
    }

    public function alerts(Request $request)
    {
        $scope = DataScope::fromRequest($request);
        $q = $scope->applyAllowed(OperationalAlert::query())->with('store:id,code,name');
        $request->string('state', 'active')->toString() === 'resolved' ? $q->whereNotNull('resolved_at') : $q->whereNull('resolved_at');
        if ($t = $request->string('type')->toString()) $q->where('type', $t);
        if ($s = $request->string('severity')->toString()) $q->where('severity', $s);

        return Inertia::render('automation/alerts', [
            'alerts' => $q->orderByRaw("case severity when 'critical' then 0 when 'warning' then 1 else 2 end")->latest()->paginate(25)->withQueryString(),
            'filters' => $request->only(['state', 'type', 'severity']),
            'counts' => $scope->applyAllowed(OperationalAlert::query())->whereNull('resolved_at')->selectRaw('type, count(*) n')->groupBy('type')->pluck('n', 'type'),
            'canResolve' => $request->user()->can('operations.manage'),
        ]);
    }

    public function resolveAlert(Request $request, OperationalAlert $alert)
    {
        $this->authorize('operations.manage');
        abort_unless(! $alert->store_id || DataScope::fromRequest($request)->canAccessStore($alert->store_id), 403);
        $alert->update(['resolved_at' => now()]);
        Audit::log('workflow', 'alert.resolve', "Menutup alert: {$alert->title}", $alert);

        return back()->with('success', 'Alert ditandai selesai');
    }
}
