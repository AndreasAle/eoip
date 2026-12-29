<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\ApprovalHistory;
use App\Models\GeneratedReport;
use App\Models\User;
use App\Support\Audit;
use App\Support\DataScope;
use App\Support\Notifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportService
{
    public const TYPES = [
        'daily_operational' => 'Laporan operasional harian',
        'weekly_performance' => 'Laporan performa mingguan',
        'monthly_management' => 'Laporan manajemen bulanan',
        'regional_performance' => 'Laporan performa regional',
        'sales_achievement' => 'Laporan pencapaian penjualan',
        'attendance' => 'Laporan kehadiran',
        'inventory' => 'Laporan persediaan',
        'audit_compliance' => 'Laporan audit & kepatuhan',
    ];

    /** Bangun isi laporan dari database dalam scope user. */
    public function build(string $type, array $filters, User $user): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new \DomainException('Jenis laporan tidak dikenal');
        }
        $latest = Analytics::latestDate();
        $filters['to'] ??= $latest;
        $filters['from'] ??= match ($type) {
            'daily_operational' => $filters['to'],
            'weekly_performance' => Carbon::parse($filters['to'])->subDays(6)->toDateString(),
            'monthly_management' => Carbon::parse($filters['to'])->startOfMonth()->toDateString(),
            default => Carbon::parse($filters['to'])->subDays(29)->toDateString(),
        };
        $scope = new DataScope($user, $filters);
        $a = new Analytics($scope);
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $pct = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.').'%';
        $sections = [];
        $summary = [];

        $salesSection = function (string $level, string $title) use ($a, $rp, $pct) {
            return ['title' => $title, 'columns' => ['Kode', 'Nama', 'Penjualan', 'Target (prorata)', 'Pencapaian'], 'rows' => array_map(fn ($r) => [$r['code'], $r['name'], $rp($r['sales']), $rp($r['target']), $pct($r['pct'])], $a->breakdown($level))];
        };

        if (in_array($type, ['daily_operational', 'weekly_performance', 'monthly_management', 'sales_achievement', 'regional_performance'], true)) {
            $s = $a->salesSummary();
            $ach = $a->achievement();
            $summary += ['Total penjualan' => $rp($s['total']), 'Pertumbuhan vs periode sebelumnya' => $pct($s['growth']), 'Pencapaian target' => $pct($ach['pct']), 'Jumlah transaksi' => number_format($s['transactions'], 0, ',', '.')];
        }
        switch ($type) {
            case 'regional_performance':
                $sections[] = $salesSection('region', 'Performa per regional');
                $sections[] = $salesSection('area', 'Performa per area');
                break;
            case 'sales_achievement':
                $sections[] = $salesSection('store', 'Pencapaian per toko');
                $sections[] = ['title' => 'Penjualan per kategori', 'columns' => ['Kode', 'Kategori', 'Penjualan', 'Transaksi'], 'rows' => array_map(fn ($r) => [$r['code'], $r['name'], $rp($r['sales']), number_format($r['transactions'], 0, ',', '.')], $a->categoryPerformance())];
                break;
            case 'attendance':
                $att = $a->attendance();
                $summary += ['Tingkat kehadiran' => $pct($att['rate']), 'Tingkat keterlambatan' => $pct($att['late_rate']), 'Rata-rata terlambat' => $att['avg_late_minutes'].' menit'];
                $q = DB::table('attendances as t')->join('stores as s', 's.id', '=', 't.store_id')->whereBetween('t.work_date', [$scope->from, $scope->to]);
                $scope->apply($q, 't.store_id');
                $rows = $q->selectRaw("s.code, s.name, count(*) n, sum(case when t.status in ('hadir','terlambat') then 1 else 0 end) p, sum(case when t.status='terlambat' then 1 else 0 end) l, sum(case when t.status='alpa' then 1 else 0 end) a")->groupBy('s.code', 's.name')->orderBy('s.code')->get();
                $sections[] = ['title' => 'Kehadiran per toko', 'columns' => ['Kode', 'Toko', 'Catatan', 'Kehadiran', 'Terlambat', 'Alpa'], 'rows' => $rows->map(fn ($r) => [$r->code, $r->name, $r->n, $pct($r->n ? $r->p / $r->n * 100 : null), $r->l, $r->a])->all()];
                break;
            case 'inventory':
                $inv = $a->inventory();
                $summary += ['Tanggal snapshot' => $inv['date'] ?? '–', 'SKU dipantau' => $inv['skus'], 'Di bawah minimum' => $inv['low'], 'Stok habis' => $inv['out'], 'Overstock' => $inv['over'], 'Selisih fisik' => $inv['discrepancy'], 'Nilai persediaan' => $rp($inv['value'])];
                $q = DB::table('inventory_snapshots as i')->join('products as p', 'p.id', '=', 'i.product_id')->join('stores as s', 's.id', '=', 'i.store_id')->where('i.snapshot_date', $inv['date'])
                    ->where(fn ($w) => $w->whereColumn('i.system_qty', '<', 'p.min_stock')->orWhereColumn('i.system_qty', '>', 'p.max_stock')->orWhereRaw('i.physical_qty is not null and i.physical_qty <> i.system_qty'));
                $scope->apply($q, 'i.store_id');
                $sections[] = ['title' => 'SKU yang perlu tindakan', 'columns' => ['Toko', 'SKU', 'Produk', 'Stok sistem', 'Stok fisik', 'Min', 'Max', 'Status'], 'rows' => $q->orderBy('s.code')->limit(500)->get(['s.code', 'p.sku', 'p.name', 'i.system_qty', 'i.physical_qty', 'p.min_stock', 'p.max_stock'])->map(fn ($r) => [$r->code, $r->sku, $r->name, $r->system_qty, $r->physical_qty ?? '–', $r->min_stock, $r->max_stock, $r->system_qty == 0 ? 'Habis' : ($r->system_qty < $r->min_stock ? 'Di bawah minimum' : ($r->system_qty > $r->max_stock ? 'Overstock' : 'Selisih fisik'))])->all()];
                break;
            case 'audit_compliance':
                $f = $a->findings();
                $summary += ['Temuan terbuka' => $f['open'], 'Overdue' => $f['overdue'], 'Prioritas tinggi/kritis terbuka' => $f['critical_open'], 'Temuan baru (periode)' => $f['new_in_period'], 'Diselesaikan (periode)' => $f['resolved_in_period'], 'Kepatuhan checklist' => $pct($a->checklistCompliance())];
                $q = DB::table('audit_findings as f')->join('stores as s', 's.id', '=', 'f.store_id')->where(fn ($w) => $w->whereBetween('f.audit_date', [$scope->from, $scope->to])->orWhereIn('f.status', ['open', 'in_progress', 'overdue']));
                $scope->apply($q, 'f.store_id');
                $sections[] = ['title' => 'Daftar temuan', 'columns' => ['No. temuan', 'Toko', 'Tanggal', 'Kategori', 'Prioritas', 'Uraian', 'Deadline', 'Status'], 'rows' => $q->orderByDesc('f.audit_date')->limit(500)->get(['f.code', 's.code as store', 'f.audit_date', 'f.category', 'f.priority', 'f.description', 'f.due_date', 'f.status'])->map(fn ($r) => [$r->code, $r->store, $r->audit_date, $r->category, $r->priority, $r->description, $r->due_date, $r->status])->all()];
                break;
            default: // daily, weekly, monthly
                $att = $a->attendance();
                $f = $a->findings();
                $inv = $a->inventory();
                $summary += ['Tingkat kehadiran' => $pct($att['rate']), 'Temuan terbuka' => $f['open'], 'SKU di bawah minimum' => $inv['low']];
                if ($type !== 'daily_operational') {
                    $sections[] = $salesSection('region', 'Performa per regional');
                }
                $sections[] = $salesSection($type === 'monthly_management' ? 'area' : 'store', $type === 'monthly_management' ? 'Performa per area' : 'Performa per toko');
                $low = array_values(array_filter($a->breakdown('store'), fn ($r) => $r['pct'] !== null && $r['pct'] < 80));
                $sections[] = ['title' => 'Toko di bawah 80% target', 'columns' => ['Kode', 'Toko', 'Penjualan', 'Target', 'Pencapaian'], 'rows' => array_map(fn ($r) => [$r['code'], $r['name'], $rp($r['sales']), $rp($r['target']), $pct($r['pct'])], $low)];
                $alerts = DB::table('operational_alerts')->whereNull('resolved_at');
                $scope->applyAllowed($alerts);
                $sections[] = ['title' => 'Operational alert aktif', 'columns' => ['Jenis', 'Tingkat', 'Judul', 'Dibuat'], 'rows' => $alerts->latest()->limit(50)->get()->map(fn ($r) => [$r->type, $r->severity, $r->title, substr($r->created_at, 0, 16)])->all()];
        }

        return [
            'type' => $type,
            'title' => self::TYPES[$type],
            'company' => config('eoip.company'),
            'period' => [$scope->from, $scope->to],
            'scope' => $this->scopeLabel($scope, $user),
            'generated_at' => now()->format('Y-m-d H:i'),
            'generated_by' => $user->name,
            'summary' => $summary,
            'sections' => $sections,
            'filters' => $scope->filters(),
        ];
    }

    private function scopeLabel(DataScope $s, User $u): string
    {
        if ($s->storeId) return 'Toko '.DB::table('stores')->where('id', $s->storeId)->value('name');
        if ($s->areaId) return 'Area '.DB::table('areas')->where('id', $s->areaId)->value('name');
        if ($s->regionId) return 'Regional '.DB::table('regions')->where('id', $s->regionId)->value('name');

        return $u->scopeLabel();
    }

    public function generate(string $type, array $filters, string $format, User $user, ?int $scheduleId = null, ?string $title = null): GeneratedReport
    {
        if (! in_array($format, ['xlsx', 'csv', 'pdf'], true)) {
            throw new \DomainException('Format tidak didukung');
        }
        $data = $this->build($type, $filters, $user);
        $title ??= $data['title'].' '.$data['period'][0].' s.d. '.$data['period'][1];
        $data['title'] = $title;
        $code = 'RPT-'.now()->format('ymdHis').'-'.random_int(100, 999);
        $path = "reports/{$code}.{$format}";
        $abs = Storage::disk('local')->path($path);
        @mkdir(dirname($abs), 0775, true);
        match ($format) {
            'xlsx' => $this->xlsx($data, $abs),
            'csv' => $this->csv($data, $abs),
            'pdf' => Pdf::loadView('reports.pdf', ['r' => $data])->setPaper('a4', 'landscape')->save($abs),
        };
        $report = GeneratedReport::create(['code' => $code, 'report_type' => $type, 'title' => $title, 'filters' => $data['filters'], 'format' => $format, 'file_path' => $path, 'row_count' => array_sum(array_map(fn ($s) => count($s['rows']), $data['sections'])), 'approval_status' => 'draft', 'report_schedule_id' => $scheduleId, 'user_id' => $user->id]);
        Audit::log('report', 'generate', "Membuat {$code} ({$format}): {$title}", $report, null, $user->id);
        Notifier::user($user->id, 'report_ready', 'success', 'Laporan siap: '.$title, "Format {$format}", "/reports/history?highlight={$report->id}");

        return $report;
    }

    private function xlsx(array $d, string $abs): void
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('EOIP')->setTitle($d['title']);
        $ws = $book->getActiveSheet()->setTitle('Ringkasan');
        $ws->fromArray([[$d['company']], [$d['title']], ['Periode', $d['period'][0].' s.d. '.$d['period'][1]], ['Cakupan', $d['scope']], ['Dibuat', $d['generated_at'].' oleh '.$d['generated_by']], []]);
        $ws->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);
        $r = 7;
        foreach ($d['summary'] as $k => $v) {
            $ws->fromArray([[$k, $v]], null, "A$r");
            $r++;
        }
        $ws->getColumnDimension('A')->setWidth(36);
        $ws->getColumnDimension('B')->setWidth(28);
        foreach ($d['sections'] as $i => $s) {
            $sheet = $book->createSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $s['title']), 0, 28).($i ? '' : ''));
            $sheet->fromArray([$s['columns']], null, 'A1');
            $sheet->fromArray($s['rows'] ?: [['Tidak ada data']], null, 'A2');
            $last = chr(ord('A') + count($s['columns']) - 1);
            $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1F2A44');
            foreach (range('A', $last) as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }
            $sheet->freezePane('A2');
        }
        (new Xlsx($book))->save($abs);
    }

    private function csv(array $d, string $abs): void
    {
        $fh = fopen($abs, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, [$d['title']]);
        fputcsv($fh, ['Periode', $d['period'][0], $d['period'][1]]);
        fputcsv($fh, ['Cakupan', $d['scope']]);
        foreach ($d['summary'] as $k => $v) {
            fputcsv($fh, [$k, $v]);
        }
        foreach ($d['sections'] as $s) {
            fputcsv($fh, []);
            fputcsv($fh, [$s['title']]);
            fputcsv($fh, $s['columns']);
            foreach ($s['rows'] as $row) {
                fputcsv($fh, $row);
            }
        }
        fclose($fh);
    }

    // ---------------- Approval ----------------

    public const APPROVAL_FLOW = [
        'draft' => ['submitted'],
        'submitted' => ['under_review', 'approved', 'rejected', 'revision_required'],
        'under_review' => ['approved', 'rejected', 'revision_required'],
        'revision_required' => ['submitted'],
        'rejected' => [],
        'approved' => [],
    ];

    public function submitForApproval(GeneratedReport $report, User $user, ?string $note = null): Approval
    {
        $approval = $report->approval ?? Approval::create(['approvable_type' => GeneratedReport::class, 'approvable_id' => $report->id, 'status' => 'draft']);
        $this->transition($approval, 'submitted', $user, $note);
        $approval->update(['submitted_by' => $user->id, 'submitted_at' => now()]);
        Notifier::roles(['director', 'regional_manager'], 'approval_request', 'info', 'Persetujuan dibutuhkan: '.$report->title, $note, '/approvals', "approval:{$approval->id}:".$approval->histories()->count());

        return $approval;
    }

    public function transition(Approval $approval, string $to, User $user, ?string $note = null): Approval
    {
        $from = $approval->status;
        if (! in_array($to, self::APPROVAL_FLOW[$from] ?? [], true)) {
            throw new \DomainException("Status tidak dapat berubah dari {$from} ke {$to}");
        }
        if (in_array($to, ['under_review', 'approved', 'rejected', 'revision_required'], true)) {
            if (! $user->hasPermission('approvals.decide')) {
                throw new \DomainException('Anda tidak berwenang memutuskan approval');
            }
            if ($approval->submitted_by === $user->id) {
                throw new \DomainException('Pengaju tidak boleh menyetujui pengajuannya sendiri');
            }
            if ($to === 'revision_required' || $to === 'rejected') {
                if (! $note) throw new \DomainException('Catatan wajib diisi untuk penolakan atau permintaan revisi');
            }
        }
        DB::transaction(function () use ($approval, $from, $to, $user, $note) {
            ApprovalHistory::create(['approval_id' => $approval->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'user_id' => $user->id, 'created_at' => now()]);
            $approval->update(['status' => $to, 'note' => $note ?? $approval->note] + (in_array($to, ['approved', 'rejected', 'revision_required'], true) ? ['reviewer_id' => $user->id, 'decided_at' => now()] : []) + ($to === 'under_review' ? ['reviewer_id' => $user->id] : []));
            $approval->approvable?->update(['approval_status' => $to]);
        });
        Audit::log('approval', $to, "Approval #{$approval->id}: {$from} → {$to}".($note ? " ({$note})" : ''), $approval, null, $user->id);
        if (in_array($to, ['approved', 'rejected', 'revision_required'], true) && $approval->submitted_by) {
            Notifier::user($approval->submitted_by, 'approval_decision', $to === 'approved' ? 'success' : 'warning', 'Approval '.str_replace('_', ' ', $to).': '.($approval->approvable->title ?? ''), $note, '/approvals');
        }

        return $approval->fresh();
    }
}
