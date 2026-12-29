<?php

namespace App\Console\Commands;

use App\Services\Analytics;
use App\Workflows\WorkflowEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class RunMonthly extends Command
{
    protected $signature = 'eoip:run-monthly {--month= : Bulan laporan YYYY-MM (default: bulan data terakhir)}';

    protected $description = 'Workflow bulanan (laporan performa akhir bulan)';

    public function handle(WorkflowEngine $engine): int
    {
        $month = $this->option('month') ?: substr(Analytics::latestDate(), 0, 7);
        $end = Carbon::parse($month.'-01')->endOfMonth()->toDateString();
        foreach ($engine->dispatch('schedule.monthly', ['date' => min($end, Analytics::latestDate())], "monthly:{$month}") as $run) {
            $this->info("{$run->workflow->code}: {$run->status} — {$run->result}{$run->error}");
        }

        return self::SUCCESS;
    }
}
