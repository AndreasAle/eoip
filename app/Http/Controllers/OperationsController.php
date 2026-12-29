<?php

namespace App\Http\Controllers;

use App\Models\AuditFinding;
use App\Models\CorrectiveAction;
use App\Models\Store;
use App\Services\Analytics;
use App\Support\Audit;
use App\Support\DataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Sales, Inventory, Workforce, Operational Control. */
class OperationsController extends Controller
{
    public function sales(Request $request)
    {
        $this->authorize('sales.view');
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);
        $level = $scope->storeId ? null : ($scope->areaId ? 'store' : ($scope->regionId ? 'area' : 'region'));
        // bulanan 12 bulan terakhir: target vs aktual
        $end = $scope->to;
        $start = Carbon::parse($end)->startOfMonth()->subMonths(11)->toDateString();
        $mq = $scope->apply(DB::table('sales_daily'))->whereBetween('sales_date', [$start, $end])->selectRaw('substr(sales_date,1,7) m, sum(sales_amount) v')->groupBy('m')->pluck('v', 'm');
        $tq = $scope->apply(DB::table('sales_targets'))->whereBetween('period', [substr($start, 0, 7), substr($end, 0, 7)])->selectRaw('period, sum(target_amount) v')->groupBy('period')->pluck('v', 'period');
        $monthly = collect($mq)->map(fn ($v, $m) => ['m' => $m, 'sales' => (float) $v, 'target' => isset($tq[$m]) ? (float) $tq[$m] * (substr($end, 0, 7) === $m ? Carbon::parse($end)->day / Carbon::parse($end)->daysInMonth : 1) : null])->values();
        $stores = $a->breakdown('store');

        return Inertia::render('operations/sales', [
            'filters' => $scope->filters(),
            'summary' => $a->salesSummary() + ['achievement' => $a->achievement()],
            'trend' => $a->trend(),
            'monthly' => $monthly,
            'level' => $level,
            'breakdown' => $level ? $a->breakdown($level) : [],
            'stores' => $stores,
            'underperforming' => array_values(array_filter($stores, fn ($s) => $s['pct'] !== null && $s['pct'] < 80)),
            'categories' => $a->categoryPerformance(),
        ]);
    }

    public function inventory(Request $request)
    {
        $this->authorize('inventory.view');
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);
        $sum = $a->inventory();
        $view = $request->string('view', 'low')->toString();
        $q = DB::table('inventory_snapshots as i')->join('products as p', 'p.id', '=', 'i.product_id')->join('stores as s', 's.id', '=', 'i.store_id')->join('product_categories as c', 'c.id', '=', 'p.category_id')->where('i.snapshot_date', $sum['date']);
        $scope->apply($q, 'i.store_id');
        match ($view) {
            'low' => $q->whereColumn('i.system_qty', '<', 'p.min_stock'),
            'over' => $q->whereColumn('i.system_qty', '>', 'p.max_stock'),
            'discrepancy' => $q->whereNotNull('i.physical_qty')->whereColumn('i.physical_qty', '<>', 'i.system_qty'),
            'slow' => $q->where('i.qty_out', 0)->whereExists(fn ($e) => $e->from('inventory_snapshots as o')->whereColumn('o.store_id', 'i.store_id')->whereColumn('o.product_id', 'i.product_id')->where('o.snapshot_date', '<', $sum['date'])->where('o.snapshot_date', '>=', Carbon::parse($sum['date'] ?? now())->subWeeks(3)->toDateString())->where('o.qty_out', 0)),
            default => null,
        };
        if ($s = $request->string('q')->toString()) {
            $q->where(fn ($w) => $w->where('p.name', 'like', "%$s%")->orWhere('p.sku', 'like', "%$s%")->orWhere('s.code', 'like', "%$s%"));
        }
        $rows = $q->orderBy('s.code')->orderBy('p.sku')->select('s.code as store_code', 's.name as store_name', 'p.sku', 'p.name', 'c.name as category', 'i.system_qty', 'i.physical_qty', 'i.qty_in', 'i.qty_out', 'p.min_stock', 'p.max_stock', 'p.unit_price')->paginate(25)->withQueryString();
        // pergerakan stok per minggu
        $mv = $scope->apply(DB::table('inventory_snapshots'))->selectRaw('snapshot_date d, sum(qty_in) i, sum(qty_out) o, sum(system_qty) s')->groupBy('d')->orderBy('d')->get();
        // ketersediaan per toko
        $avail = DB::table('inventory_snapshots as i')->join('products as p', 'p.id', '=', 'i.product_id')->join('stores as s', 's.id', '=', 'i.store_id')->where('i.snapshot_date', $sum['date']);
        $scope->apply($avail, 'i.store_id');
        $availability = $avail->selectRaw('s.code, s.name, count(*) n, sum(case when i.system_qty >= p.min_stock then 1 else 0 end) ok, sum(case when i.system_qty = 0 then 1 else 0 end) zero')->groupBy('s.code', 's.name')->get()->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'pct' => round($r->ok / max(1, $r->n) * 100, 1), 'zero' => (int) $r->zero])->sortBy('pct')->values()->take(12);

        return Inertia::render('operations/inventory', ['filters' => $scope->filters() + ['view' => $view, 'q' => $request->q], 'summary' => $sum, 'rows' => $rows, 'movement' => $mv, 'availability' => $availability]);
    }

    public function workforce(Request $request)
    {
        $this->authorize('workforce.view');
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);
        $att = $a->attendance();
        $daily = $scope->apply(DB::table('attendances'))->whereBetween('work_date', [$scope->from, $scope->to])->selectRaw("work_date d, sum(case when status in ('hadir','terlambat') then 1 else 0 end) p, sum(case when status='terlambat' then 1 else 0 end) l, count(*) n")->groupBy('d')->orderBy('d')->get()->map(fn ($r) => ['d' => $r->d, 'rate' => round($r->p / max(1, $r->n) * 100, 1), 'late' => (int) $r->l]);
        $dist = $scope->apply(DB::table('employees as e'), 'e.store_id')->join('departments as d', 'd.id', '=', 'e.department_id')->where('e.is_active', true)->selectRaw('d.name, count(*) n')->groupBy('d.name')->orderByDesc('n')->get();
        $q = DB::table('attendances as t')->join('employees as e', 'e.id', '=', 't.employee_id')->join('stores as s', 's.id', '=', 't.store_id')->whereBetween('t.work_date', [$scope->from, $scope->to]);
        $scope->apply($q, 't.store_id');
        if ($s = $request->string('q')->toString()) {
            $q->where(fn ($w) => $w->where('e.name', 'like', "%$s%")->orWhere('e.code', 'like', "%$s%"));
        }
        $employees = $q->selectRaw("e.code, e.name, e.position, s.code store, count(*) n, sum(case when t.status in ('hadir','terlambat') then 1 else 0 end) p, sum(case when t.status='terlambat' then 1 else 0 end) late, sum(t.late_minutes) late_min, sum(case when t.status='alpa' then 1 else 0 end) alpa, sum(case when t.status in ('izin','sakit','cuti') then 1 else 0 end) leave")
            ->groupBy('e.code', 'e.name', 'e.position', 's.code')->orderByRaw($request->sort === 'name' ? 'e.name' : 'alpa desc, late desc')->paginate(20)->withQueryString();

        return Inertia::render('operations/workforce', ['filters' => $scope->filters() + ['q' => $request->q, 'sort' => $request->sort], 'summary' => $att + ['employees' => $scope->apply(DB::table('employees'))->where('is_active', true)->count()], 'daily' => $daily, 'distribution' => $dist, 'employees' => $employees]);
    }

    public function findings(Request $request)
    {
        $this->authorize('operations.view');
        $scope = DataScope::fromRequest($request);
        $a = new Analytics($scope);
        $q = $scope->apply(AuditFinding::query()->with('store:id,code,name'));
        foreach (['status', 'priority', 'category'] as $f) {
            if ($v = $request->string($f)->toString()) {
                $f === 'status' && $v === 'active' ? $q->whereIn('status', ['open', 'in_progress', 'overdue']) : $q->where($f, $v);
            }
        }
        if ($s = $request->string('q')->toString()) {
            $q->where(fn ($w) => $w->where('code', 'like', "%$s%")->orWhere('description', 'like', "%$s%"));
        }
        $byCat = $scope->apply(DB::table('audit_findings'))->whereIn('status', ['open', 'in_progress', 'overdue'])->selectRaw('category, count(*) n')->groupBy('category')->orderByDesc('n')->get();
        $compliance = $scope->apply(DB::table('store_checklists as c'), 'c.store_id')->join('stores as s', 's.id', '=', 'c.store_id')->whereBetween('c.check_date', [$scope->from, $scope->to])->selectRaw('s.code, s.name, sum(items_passed)*100.0/sum(items_total) pct')->groupBy('s.code', 's.name')->orderBy('pct')->limit(8)->get();

        return Inertia::render('operations/findings', [
            'filters' => $scope->filters() + $request->only(['status', 'priority', 'category', 'q']),
            'summary' => $a->findings() + ['compliance' => $a->checklistCompliance()],
            'findings' => $q->orderByRaw("case status when 'overdue' then 0 when 'open' then 1 when 'in_progress' then 2 else 3 end")->orderBy('due_date')->paginate(20)->withQueryString(),
            'byCategory' => $byCat,
            'compliance' => $compliance,
            'canManage' => $request->user()->can('operations.manage'),
        ]);
    }

    public function finding(Request $request, AuditFinding $finding)
    {
        $this->authorize('operations.view');
        abort_unless(DataScope::fromRequest($request)->canAccessStore($finding->store_id), 403);

        return Inertia::render('operations/finding', ['finding' => $finding->load(['store.area', 'actions.user:id,name', 'pic:id,name']), 'canManage' => $request->user()->can('operations.manage')]);
    }

    public function storeFinding(Request $request)
    {
        $this->authorize('operations.manage');
        $data = $request->validate([
            'store_id' => 'required|exists:stores,id', 'audit_date' => 'required|date', 'category' => 'required|in:kebersihan,stok,kas,keamanan,pelayanan,display',
            'priority' => 'required|in:rendah,sedang,tinggi,kritis', 'description' => 'required|string|max:1000', 'pic_name' => 'nullable|string|max:120', 'due_date' => 'required|date|after_or_equal:audit_date',
        ]);
        abort_unless(DataScope::fromRequest($request)->canAccessStore((int) $data['store_id']), 403);
        $f = DB::transaction(function () use ($data, $request) {
            $f = AuditFinding::create($data + ['code' => 'FND-M-'.now()->format('ymdHis'), 'status' => 'open']);
            CorrectiveAction::create(['audit_finding_id' => $f->id, 'action' => 'Temuan dicatat manual', 'status_to' => 'open', 'user_id' => $request->user()->id]);

            return $f;
        });
        Audit::log('data', 'finding.create', "Mencatat temuan {$f->code}", $f);

        return redirect("/operations/findings/{$f->id}")->with('success', "Temuan {$f->code} tersimpan");
    }

    public function updateFinding(Request $request, AuditFinding $finding)
    {
        $this->authorize('operations.manage');
        abort_unless(DataScope::fromRequest($request)->canAccessStore($finding->store_id), 403);
        $data = $request->validate(['status' => 'required|in:open,in_progress,resolved,closed', 'action' => 'required|string|max:1000']);
        $from = $finding->status;
        DB::transaction(function () use ($finding, $data, $from, $request) {
            CorrectiveAction::create(['audit_finding_id' => $finding->id, 'action' => $data['action'], 'status_from' => $from, 'status_to' => $data['status'], 'user_id' => $request->user()->id]);
            $finding->update(['status' => $data['status'], 'resolved_at' => in_array($data['status'], ['resolved', 'closed'], true) ? ($finding->resolved_at ?? Analytics::latestDate()) : null]);
            if (in_array($data['status'], ['resolved', 'closed'], true)) {
                \App\Models\OperationalAlert::where('dedupe_key', "overdue:{$finding->id}")->update(['resolved_at' => now()]);
            }
        });
        Audit::log('data', 'finding.update', "Status {$finding->code}: {$from} → {$data['status']}", $finding, ['from' => $from, 'to' => $data['status'], 'action' => $data['action']]);

        return back()->with('success', 'Status temuan diperbarui');
    }
}
