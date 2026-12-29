<?php

namespace App\Workflows;

use App\Models\AuditFinding;
use App\Models\CorrectiveAction;
use App\Models\ImportBatch;
use App\Models\OperationalAlert;
use App\Models\User;
use App\Models\WorkflowRun;
use App\Services\Analytics;
use App\Services\ReportService;
use App\Support\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Aksi workflow yang benar-benar mengubah data / membuat notifikasi. Mengembalikan [affected, ringkasan]. */
class Actions
{
    public const LABELS = [
        'recalculate_achievement_notify' => 'Hitung ulang pencapaian target & notifikasi toko di bawah ambang',
        'duplicate_review_notify' => 'Kirim baris duplikat ke daftar review & notifikasi',
        'low_stock_alert' => 'Buat operational alert untuk stok di bawah minimum',
        'mark_overdue_actions' => 'Tandai corrective action lewat deadline sebagai overdue',
        'generate_monthly_report' => 'Hasilkan laporan manajemen bulanan & ajukan approval',
    ];

    public function __construct(private ReportService $reports) {}

    public function run(string $action, array $params, array $conditions, array $ctx, WorkflowRun $run): array
    {
        return match ($action) {
            'recalculate_achievement_notify' => $this->achievement($params, $conditions, $ctx, $run),
            'duplicate_review_notify' => $this->duplicates($ctx),
            'low_stock_alert' => $this->lowStock($params, $ctx, $run),
            'mark_overdue_actions' => $this->overdue($params, $ctx, $run),
            'generate_monthly_report' => $this->monthlyReport($params, $ctx),
            default => throw new \DomainException("Aksi '$action' tidak terdaftar"),
        };
    }

    private function asOf(array $ctx): string
    {
        return $ctx['date'] ?? Analytics::latestDate();
    }

    private function achievement(array $p, array $c, array $ctx, WorkflowRun $run): array
    {
        $threshold = (float) ($c['threshold'] ?? config('eoip.import.achievement_alert_threshold'));
        $storeIds = null;
        $asOf = $this->asOf($ctx);
        if (! empty($ctx['batch_id'])) {
            $rows = DB::table('sales_daily')->where('import_batch_id', $ctx['batch_id']);
            $storeIds = (clone $rows)->distinct()->pluck('store_id')->all();
            $asOf = (clone $rows)->max('sales_date') ?? $asOf;
        }
        $period = substr($asOf, 0, 7);
        $list = Analytics::monthToDateByStore($asOf, $storeIds);
        $low = array_filter($list, fn ($s) => $s['pct'] !== null && $s['pct'] < $threshold);
        $notified = 0;
        foreach ($low as $s) {
            $title = "Pencapaian {$s['code']} {$s['pct']}% (< {$threshold}%)";
            $body = "{$s['name']}: realisasi Rp ".number_format($s['actual'], 0, ',', '.').' vs target prorata Rp '.number_format($s['target_prorata'], 0, ',', '.')." per {$asOf}.";
            OperationalAlert::updateOrCreate(['dedupe_key' => "low_target:{$s['store_id']}:{$period}"], ['type' => 'low_target', 'severity' => $s['pct'] < $threshold - 15 ? 'critical' : 'warning', 'store_id' => $s['store_id'], 'title' => $title, 'detail' => $body, 'link' => "/sales?store_id={$s['store_id']}", 'workflow_run_id' => $run->id, 'resolved_at' => null]);
            $notified += Notifier::rolesForStore($p['notify_roles'] ?? ['area_manager'], $s['store_id'], 'target_missed', 'warning', $title, $body, "/sales?store_id={$s['store_id']}", "low_target:{$s['store_id']}:{$asOf}");
        }
        // toko yang sudah pulih -> alert diselesaikan
        $ok = array_column(array_filter($list, fn ($s) => $s['pct'] !== null && $s['pct'] >= $threshold), 'store_id');
        OperationalAlert::where('type', 'low_target')->whereIn('store_id', $ok)->where('dedupe_key', 'like', "low_target:%:{$period}")->whereNull('resolved_at')->update(['resolved_at' => now()]);

        return [count($low), count($list).' toko dihitung per '.$asOf.'; '.count($low)." di bawah {$threshold}%; {$notified} notifikasi dikirim"];
    }

    private function duplicates(array $ctx): array
    {
        $batch = ImportBatch::find($ctx['batch_id'] ?? 0);
        if (! $batch || ! $batch->duplicate_rows) {
            return [0, 'Tidak ada duplikat'];
        }
        $title = "{$batch->duplicate_rows} baris duplikat pada {$batch->code}";
        $n = 0;
        if ($batch->user_id) {
            $n += Notifier::user($batch->user_id, 'duplicate_data', 'warning', $title, 'Baris duplikat ditahan di daftar review dan tidak ikut dihitung.', "/imports/{$batch->id}?tab=review", "dup:{$batch->id}") ? 1 : 0;
        }
        $n += Notifier::roles(['operations_officer'], 'duplicate_data', 'warning', $title, 'Perlu review: '.$batch->original_filename, "/imports/{$batch->id}?tab=review", "dup:{$batch->id}");

        return [$batch->duplicate_rows, "{$batch->duplicate_rows} baris di daftar review; {$n} notifikasi"];
    }

    private function lowStock(array $p, array $ctx, WorkflowRun $run): array
    {
        $q = DB::table('inventory_snapshots as i')->join('products as p', 'p.id', '=', 'i.product_id');
        if (! empty($ctx['batch_id'])) {
            $q->where('i.import_batch_id', $ctx['batch_id']);
        } else {
            $q->where('i.snapshot_date', DB::table('inventory_snapshots')->max('snapshot_date'));
        }
        $rows = $q->whereColumn('i.system_qty', '<', 'p.min_stock')->selectRaw('i.store_id, i.snapshot_date, count(*) n, sum(case when i.system_qty = 0 then 1 else 0 end) zero')->groupBy('i.store_id', 'i.snapshot_date')->get();
        $notified = 0;
        foreach ($rows as $r) {
            $title = "{$r->n} SKU di bawah stok minimum".($r->zero ? " ({$r->zero} habis)" : '');
            $store = DB::table('stores')->where('id', $r->store_id)->value('code');
            OperationalAlert::updateOrCreate(['dedupe_key' => "low_stock:{$r->store_id}:{$r->snapshot_date}"], ['type' => 'low_stock', 'severity' => $r->zero ? 'critical' : 'warning', 'store_id' => $r->store_id, 'title' => "$store: $title", 'detail' => "Snapshot {$r->snapshot_date}", 'link' => "/inventory?store_id={$r->store_id}&view=low", 'workflow_run_id' => $run->id]);
            $notified += Notifier::rolesForStore($p['notify_roles'] ?? ['store_manager'], $r->store_id, 'low_stock', $r->zero ? 'critical' : 'warning', "$store: $title", "Snapshot {$r->snapshot_date}", "/inventory?store_id={$r->store_id}&view=low", "low_stock:{$r->store_id}:{$r->snapshot_date}");
        }

        return [$rows->sum('n'), $rows->count().' toko memiliki SKU di bawah minimum; '.$rows->sum('n')." SKU; {$notified} notifikasi"];
    }

    private function overdue(array $p, array $ctx, WorkflowRun $run): array
    {
        $asOf = $this->asOf($ctx);
        $items = AuditFinding::whereIn('status', ['open', 'in_progress'])->where('due_date', '<', $asOf)->get();
        foreach ($items as $f) {
            DB::transaction(function () use ($f, $run) {
                CorrectiveAction::create(['audit_finding_id' => $f->id, 'action' => "Otomatis ditandai overdue oleh workflow (run #{$run->id})", 'status_from' => $f->status, 'status_to' => 'overdue']);
                $f->update(['status' => 'overdue']);
            });
            OperationalAlert::updateOrCreate(['dedupe_key' => "overdue:{$f->id}"], ['type' => 'overdue_action', 'severity' => in_array($f->priority, ['kritis', 'tinggi'], true) ? 'critical' : 'warning', 'store_id' => $f->store_id, 'title' => "Temuan {$f->code} melewati deadline", 'detail' => $f->description.' (deadline '.$f->due_date->toDateString().')', 'link' => "/operations/findings/{$f->id}", 'workflow_run_id' => $run->id]);
            Notifier::rolesForStore($p['notify_roles'] ?? ['area_manager'], $f->store_id, 'deadline_missed', 'critical', "Temuan {$f->code} overdue", $f->description, "/operations/findings/{$f->id}", "overdue:{$f->id}");
        }

        return [$items->count(), $items->count()." temuan ditandai overdue per {$asOf}"];
    }

    private function monthlyReport(array $p, array $ctx): array
    {
        $ref = Carbon::parse($this->asOf($ctx));
        $month = $ref->day === 1 || ! empty($ctx['previous_month']) ? $ref->copy()->subMonthNoOverflow() : $ref->copy();
        $system = User::where('role', 'super_admin')->first();
        $report = $this->reports->generate('monthly_management', ['from' => $month->copy()->startOfMonth()->toDateString(), 'to' => min($month->copy()->endOfMonth()->toDateString(), Analytics::latestDate())], $p['format'] ?? 'xlsx', $system, null, 'Laporan Manajemen Bulanan '.$month->translatedFormat('F Y'));
        $this->reports->submitForApproval($report, $system, 'Diajukan otomatis oleh workflow akhir bulan');
        Notifier::roles(['director'], 'approval_request', 'info', 'Persetujuan laporan: '.$report->title, 'Laporan bulanan dibuat otomatis dan menunggu persetujuan.', '/approvals');

        return [1, "Laporan {$report->code} dibuat dan diajukan ke Director"];
    }
}
