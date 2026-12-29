<?php

namespace App\Workflows;

use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Support\Audit;
use Illuminate\Database\QueryException;

/**
 * Trigger -> Condition -> Action -> Execution Log.
 * Setiap eksekusi memiliki dedupe_key unik sehingga trigger yang sama tidak
 * dieksekusi dua kali (mis. commit yang sama, atau jadwal bulan yang sama).
 */
class WorkflowEngine
{
    public function __construct(private Actions $actions) {}

    public static function triggers(): array
    {
        return [
            'import.committed' => 'Setelah impor data di-commit',
            'schedule.daily' => 'Terjadwal harian (06:00)',
            'schedule.monthly' => 'Terjadwal bulanan (tgl 1, 06:30)',
            'manual' => 'Dijalankan manual',
        ];
    }

    /** @return array<WorkflowRun> */
    public function dispatch(string $trigger, array $context, string $eventKey): array
    {
        $runs = [];
        foreach (Workflow::where('trigger', $trigger)->where('is_enabled', true)->get() as $wf) {
            if (! $this->conditionsPass($wf, $context)) {
                continue;
            }
            $run = $this->execute($wf, $context, "{$wf->code}:{$eventKey}", $trigger);
            if ($run) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    public function conditionsPass(Workflow $wf, array $ctx): bool
    {
        $c = $wf->conditions ?? [];
        if (! empty($c['dataset']) && ($ctx['dataset'] ?? null) !== $c['dataset']) {
            return false;
        }
        if (isset($c['min_duplicates']) && ($ctx['duplicates'] ?? 0) < $c['min_duplicates']) {
            return false;
        }

        return true;
    }

    public function execute(Workflow $wf, array $context, string $dedupeKey, string $event): ?WorkflowRun
    {
        try {
            $run = WorkflowRun::create(['workflow_id' => $wf->id, 'dedupe_key' => $dedupeKey, 'trigger_event' => $event, 'context' => $context, 'status' => 'running', 'started_at' => now()]);
        } catch (QueryException) {
            return null; // sudah pernah dieksekusi untuk event ini
        }

        return $this->perform($wf, $run);
    }

    public function perform(Workflow $wf, WorkflowRun $run): WorkflowRun
    {
        try {
            [$affected, $summary] = $this->actions->run($wf->action, $wf->action_params ?? [], $wf->conditions ?? [], $run->context ?? [], $run);
            $run->update(['status' => 'success', 'affected' => $affected, 'result' => $summary, 'error' => null, 'finished_at' => now()]);
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
        }
        $wf->update(['last_run_at' => now()]);
        Audit::log('workflow', 'run.'.$run->status, "{$wf->code} {$wf->name}: ".($run->result ?? $run->error), $run);

        return $run;
    }

    public function retry(WorkflowRun $run): WorkflowRun
    {
        $wf = $run->workflow;
        if ($run->status !== 'failed') {
            throw new \DomainException('Hanya eksekusi gagal yang dapat diulang.');
        }
        if ($run->attempt >= $wf->max_retries) {
            throw new \DomainException("Batas percobaan ({$wf->max_retries}) tercapai.");
        }
        $run->update(['attempt' => $run->attempt + 1, 'status' => 'running', 'started_at' => now()]);

        return $this->perform($wf, $run);
    }

    public function runManually(Workflow $wf, ?string $date = null): ?WorkflowRun
    {
        $date ??= now()->toDateString();

        return $this->execute($wf, ['date' => $date, 'manual' => true], "{$wf->code}:manual:".now()->format('YmdHis'), 'manual');
    }
}
