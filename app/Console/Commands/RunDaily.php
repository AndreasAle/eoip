<?php

namespace App\Console\Commands;

use App\Integration\Connectors\RestConnector;
use App\Models\DataSource;
use App\Models\ImportRow;
use App\Models\ReportSchedule;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Analytics;
use App\Services\ReportService;
use App\Workflows\WorkflowEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class RunDaily extends Command
{
    protected $signature = 'eoip:run-daily {--date= : Tanggal acuan (default: tanggal data terakhir)} {--skip-sync}';

    protected $description = 'Workflow harian, sinkronisasi connector terjadwal, laporan terjadwal, dan retensi staging';

    public function handle(WorkflowEngine $engine, RestConnector $rest, ReportService $reports): int
    {
        $date = $this->option('date') ?: Analytics::latestDate();
        $system = User::where('role', 'super_admin')->firstOrFail();

        if (! $this->option('skip-sync')) {
            foreach (DataSource::where('is_active', true)->where('type', 'rest_api')->where('schedule', 'daily')->get() as $src) {
                $syncDate = Carbon::parse($date)->addDay()->toDateString();
                if ($syncDate > now()->toDateString()) {
                    $this->line("Lewati {$src->code}: tanggal {$syncDate} belum lewat");
                    continue;
                }
                try {
                    $b = $rest->sync($src, $system, $syncDate);
                    $this->info("Sync {$src->code} {$syncDate}: {$b->code} {$b->status}");
                    $date = $syncDate;
                } catch (\Throwable $e) {
                    $this->error("Sync {$src->code} gagal: ".$e->getMessage());
                }
            }
        }

        foreach ($engine->dispatch('schedule.daily', ['date' => $date], "daily:{$date}") as $run) {
            $this->info("{$run->workflow->code}: {$run->status} — {$run->result}{$run->error}");
        }

        foreach (ReportSchedule::where('is_active', true)->where(fn ($q) => $q->whereNull('next_run_on')->orWhere('next_run_on', '<=', now()->toDateString()))->get() as $s) {
            $r = $reports->generate($s->report_type, $s->filters ?? [], $s->format, $s->user ?? $system, $s->id, $s->name.' — '.$date);
            $next = match ($s->frequency) { 'weekly' => now()->addWeek(), 'monthly' => now()->addMonthNoOverflow()->startOfMonth(), default => now()->addDay() };
            $s->update(['last_run_at' => now(), 'next_run_on' => $next->toDateString()]);
            $this->info("Laporan terjadwal {$s->name}: {$r->code}");
        }

        $days = (int) SystemSetting::get('staging_retention_days', 90);
        $deleted = ImportRow::where('status', 'committed')->where('created_at', '<', now()->subDays($days))->delete();
        $this->line("Retensi staging: {$deleted} baris dihapus (> {$days} hari)");

        return self::SUCCESS;
    }
}
