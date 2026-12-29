<?php

namespace App\Services;

use App\Support\DataScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Semua KPI dihitung langsung dari tabel operasional, dibatasi DataScope.
 * Rumus KPI terdokumentasi di tabel kpi_definitions (Master Data > Definisi KPI).
 */
class Analytics
{
    public function __construct(private DataScope $scope) {}

    public static function latestDate(): string
    {
        return DB::table('sales_daily')->max('sales_date') ?? now()->toDateString();
    }

    private function sales()
    {
        return $this->scope->apply(DB::table('sales_daily'));
    }

    public function salesTotal(string $from, string $to): float
    {
        return (float) $this->sales()->whereBetween('sales_date', [$from, $to])->sum('sales_amount');
    }

    public function salesSummary(): array
    {
        $from = $this->scope->from;
        $to = $this->scope->to;
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $prevTo = Carbon::parse($from)->subDay()->toDateString();
        $prevFrom = Carbon::parse($prevTo)->subDays($days - 1)->toDateString();
        $cur = $this->salesTotal($from, $to);
        $prev = $this->salesTotal($prevFrom, $prevTo);
        $trx = (int) $this->sales()->whereBetween('sales_date', [$from, $to])->sum('transactions');

        return [
            'total' => $cur,
            'previous' => $prev,
            'growth' => $prev > 0 ? round(($cur - $prev) / $prev * 100, 1) : null,
            'transactions' => $trx,
            'basket' => $trx ? round($cur / $trx) : null,
            'prev_period' => [$prevFrom, $prevTo],
        ];
    }

    /** Pencapaian target: realisasi vs target prorata hari dalam rentang. */
    public function achievement(?array $storeIds = null): array
    {
        $from = $this->scope->from;
        $to = $this->scope->to;
        $targetQ = $this->scope->apply(DB::table('sales_targets'));
        if ($storeIds !== null) {
            $targetQ->whereIn('store_id', $storeIds ?: [0]);
        }
        $target = 0.0;
        foreach ($targetQ->whereBetween('period', [substr($from, 0, 7), substr($to, 0, 7)])->get(['period', 'target_amount']) as $t) {
            $ms = Carbon::parse($t->period.'-01');
            $me = $ms->copy()->endOfMonth();
            $s = max($ms->toDateString(), $from);
            $e = min($me->toDateString(), $to);
            if ($s <= $e) {
                $target += $t->target_amount * (Carbon::parse($s)->diffInDays(Carbon::parse($e)) + 1) / $ms->daysInMonth;
            }
        }
        $sq = $this->sales()->whereBetween('sales_date', [$from, $to]);
        if ($storeIds !== null) {
            $sq->whereIn('store_id', $storeIds ?: [0]);
        }
        $actual = (float) $sq->sum('sales_amount');

        return ['actual' => $actual, 'target' => round($target), 'pct' => $target > 0 ? round($actual / $target * 100, 1) : null];
    }

    /** Pencapaian per toko untuk satu bulan s.d. tanggal tertentu (dipakai workflow). */
    public static function monthToDateByStore(string $asOf, ?array $storeIds = null): array
    {
        $ms = Carbon::parse($asOf)->startOfMonth();
        $elapsed = $ms->diffInDays(Carbon::parse($asOf)) + 1;
        $q = DB::table('stores as s')
            ->join('sales_targets as t', fn ($j) => $j->on('t.store_id', '=', 's.id')->where('t.period', $ms->format('Y-m')))
            ->leftJoin(DB::raw("(select store_id, sum(sales_amount) amt from sales_daily where sales_date between '{$ms->toDateString()}' and '{$asOf}' group by store_id) x"), 'x.store_id', '=', 's.id')
            ->select('s.id', 's.code', 's.name', 's.area_id', 't.target_amount', DB::raw('coalesce(x.amt,0) as actual'));
        if ($storeIds !== null) {
            $q->whereIn('s.id', $storeIds ?: [0]);
        }

        return $q->get()->map(function ($r) use ($ms, $elapsed) {
            $prorata = $r->target_amount * $elapsed / $ms->daysInMonth;

            return ['store_id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'area_id' => $r->area_id, 'actual' => (float) $r->actual, 'target_prorata' => round($prorata), 'target_month' => (float) $r->target_amount, 'pct' => $prorata > 0 ? round($r->actual / $prorata * 100, 1) : null];
        })->all();
    }

    public function trend(): array
    {
        $from = $this->scope->from;
        $to = $this->scope->to;
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $monthly = $days > 92;
        $expr = $monthly ? "substr(sales_date,1,7)" : 'sales_date';
        $rows = $this->sales()->whereBetween('sales_date', [$from, $to])->selectRaw("$expr as k, sum(sales_amount) v, sum(transactions) t")->groupBy('k')->orderBy('k')->get();
        // target per bucket
        $targets = $this->scope->apply(DB::table('sales_targets'))->whereBetween('period', [substr($from, 0, 7), substr($to, 0, 7)])->selectRaw('period, sum(target_amount) v')->groupBy('period')->pluck('v', 'period');

        return ['granularity' => $monthly ? 'month' : 'day', 'points' => $rows->map(function ($r) use ($monthly, $targets) {
            $period = substr($r->k, 0, 7);
            $dim = Carbon::parse($period.'-01')->daysInMonth;
            $t = isset($targets[$period]) ? ($monthly ? (float) $targets[$period] : (float) $targets[$period] / $dim) : null;

            return ['k' => $r->k, 'sales' => (float) $r->v, 'transactions' => (int) $r->t, 'target' => $t ? round($t) : null];
        })->values()];
    }

    /** Performa per level hirarki (region/area/store) dalam scope. */
    public function breakdown(string $level): array
    {
        $from = $this->scope->from;
        $to = $this->scope->to;
        [$col, $name, $code] = match ($level) {
            'region' => ['r.id', 'r.name', 'r.code'],
            'area' => ['a.id', 'a.name', 'a.code'],
            default => ['s.id', 's.name', 's.code'],
        };
        $q = DB::table('sales_daily as d')->join('stores as s', 's.id', '=', 'd.store_id')->join('areas as a', 'a.id', '=', 's.area_id')->join('regions as r', 'r.id', '=', 'a.region_id')
            ->whereBetween('d.sales_date', [$from, $to]);
        $this->scope->apply($q, 'd.store_id');
        $rows = $q->selectRaw("$col as id, $name as name, $code as code, sum(d.sales_amount) sales, count(distinct d.store_id) stores")->groupBy($col, $name, $code)->get();

        $result = [];
        foreach ($rows as $r) {
            $ids = match ($level) {
                'region' => DB::table('stores')->join('areas', 'areas.id', '=', 'stores.area_id')->where('areas.region_id', $r->id)->pluck('stores.id')->all(),
                'area' => DB::table('stores')->where('area_id', $r->id)->pluck('id')->all(),
                default => [$r->id],
            };
            $a = $this->achievement($ids);
            $result[] = ['id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'sales' => (float) $r->sales, 'stores' => $r->stores, 'target' => $a['target'], 'pct' => $a['pct']];
        }
        usort($result, fn ($x, $y) => ($y['pct'] ?? 0) <=> ($x['pct'] ?? 0));

        return $result;
    }

    public function categoryPerformance(): array
    {
        $q = DB::table('sales_daily as d')->join('product_categories as c', 'c.id', '=', 'd.category_id')->whereBetween('d.sales_date', [$this->scope->from, $this->scope->to]);
        $this->scope->apply($q, 'd.store_id');

        return $q->selectRaw('c.code, c.name, sum(d.sales_amount) sales, sum(d.transactions) trx')->groupBy('c.code', 'c.name')->orderByDesc('sales')->get()->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'sales' => (float) $r->sales, 'transactions' => (int) $r->trx])->all();
    }

    public function attendance(): array
    {
        $q = $this->scope->apply(DB::table('attendances'))->whereBetween('work_date', [$this->scope->from, $this->scope->to]);
        $c = $q->selectRaw('status, count(*) n, sum(late_minutes) lm')->groupBy('status')->get()->keyBy('status');
        $n = fn ($s) => (int) ($c[$s]->n ?? 0);
        $total = $c->sum('n');
        $present = $n('hadir') + $n('terlambat');

        return [
            'records' => $total,
            'rate' => $total ? round($present / $total * 100, 1) : null,
            'late_rate' => $present ? round($n('terlambat') / $present * 100, 1) : null,
            'by_status' => collect(['hadir', 'terlambat', 'izin', 'sakit', 'cuti', 'alpa'])->map(fn ($s) => ['status' => $s, 'count' => $n($s)])->all(),
            'avg_late_minutes' => $n('terlambat') ? round(($c['terlambat']->lm ?? 0) / $n('terlambat')) : 0,
        ];
    }

    public function findings(): array
    {
        $base = fn () => $this->scope->apply(DB::table('audit_findings'));

        return [
            'open' => $base()->whereIn('status', ['open', 'in_progress', 'overdue'])->count(),
            'overdue' => $base()->where('status', 'overdue')->count(),
            'critical_open' => $base()->whereIn('status', ['open', 'in_progress', 'overdue'])->whereIn('priority', ['kritis', 'tinggi'])->count(),
            'new_in_period' => $base()->whereBetween('audit_date', [$this->scope->from, $this->scope->to])->count(),
            'resolved_in_period' => $base()->whereBetween('resolved_at', [$this->scope->from, $this->scope->to])->count(),
        ];
    }

    public function inventory(): array
    {
        $latest = $this->scope->apply(DB::table('inventory_snapshots'))->where('snapshot_date', '<=', $this->scope->to)->max('snapshot_date');
        if (! $latest) {
            return ['date' => null, 'skus' => 0, 'low' => 0, 'out' => 0, 'over' => 0, 'discrepancy' => 0, 'value' => 0];
        }
        $q = $this->scope->apply(DB::table('inventory_snapshots as i'), 'i.store_id')->join('products as p', 'p.id', '=', 'i.product_id')->where('i.snapshot_date', $latest);
        $r = $q->selectRaw('count(*) skus,
            sum(case when i.system_qty < p.min_stock and i.system_qty > 0 then 1 else 0 end) low,
            sum(case when i.system_qty = 0 then 1 else 0 end) outs,
            sum(case when i.system_qty > p.max_stock then 1 else 0 end) over,
            sum(case when i.physical_qty is not null and i.physical_qty <> i.system_qty then 1 else 0 end) disc,
            sum(i.system_qty * p.unit_price) value')->first();

        return ['date' => $latest, 'skus' => (int) $r->skus, 'low' => (int) $r->low, 'out' => (int) $r->outs, 'over' => (int) $r->over, 'discrepancy' => (int) $r->disc, 'value' => (float) $r->value];
    }

    public function checklistCompliance(): ?float
    {
        $r = $this->scope->apply(DB::table('store_checklists'))->whereBetween('check_date', [$this->scope->from, $this->scope->to])->selectRaw('sum(items_passed) p, sum(items_total) t')->first();

        return $r && $r->t ? round($r->p / $r->t * 100, 1) : null;
    }

    public function activeStores(): int
    {
        return $this->scope->apply(DB::table('stores'), 'id')->where('is_active', true)->count();
    }

    /** Estimasi penghematan waktu berdasarkan asumsi di config/eoip.php (terdokumentasi). */
    public function timeSaving(): array
    {
        $cfg = config('eoip.time_saving');
        $from = $this->scope->from.' 00:00:00';
        $to = $this->scope->to.' 23:59:59';
        $rows = (int) DB::table('import_batches')->where('status', 'committed')->whereBetween('committed_at', [$from, $to])->sum(DB::raw('inserted_rows + updated_rows'));
        $reports = DB::table('generated_reports')->whereBetween('created_at', [$from, $to])->count();
        $actions = (int) DB::table('workflow_runs')->where('status', 'success')->whereBetween('finished_at', [$from, $to])->sum('affected');
        $minutes = $rows * $cfg['minutes_per_imported_row'] + $reports * $cfg['minutes_per_generated_report'] + $actions * $cfg['minutes_per_workflow_action'];

        return ['hours' => round($minutes / 60, 1), 'rows' => $rows, 'reports' => $reports, 'actions' => $actions, 'assumption' => $cfg['note']];
    }
}
