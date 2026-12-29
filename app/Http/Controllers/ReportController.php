<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\GeneratedReport;
use App\Models\ReportSchedule;
use App\Models\ReportTemplate;
use App\Services\ReportService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from',
            'region_id' => 'nullable|integer', 'area_id' => 'nullable|integer', 'store_id' => 'nullable|integer',
        ]), fn ($v) => $v !== null && $v !== '');
    }

    public function index(Request $request)
    {
        $this->authorize('reports.view');
        $type = $request->string('type', 'monthly_management')->toString();
        $preview = null;
        if ($request->boolean('preview')) {
            try {
                $preview = $this->reports->build($type, $this->filters($request), $request->user());
            } catch (\DomainException $e) {
                session()->flash('error', $e->getMessage());
            }
        }

        return Inertia::render('reports/center', [
            'types' => ReportService::TYPES,
            'type' => $type,
            'query' => $request->only(['from', 'to', 'region_id', 'area_id', 'store_id']),
            'preview' => $preview,
            'templates' => ReportTemplate::where('user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function generate(Request $request)
    {
        $this->authorize('reports.generate');
        $data = $request->validate(['type' => 'required|in:'.implode(',', array_keys(ReportService::TYPES)), 'format' => 'required|in:xlsx,csv,pdf']);
        $r = $this->reports->generate($data['type'], $this->filters($request), $data['format'], $request->user());

        return redirect('/reports/history?highlight='.$r->id)->with('success', "Laporan {$r->code} siap diunduh");
    }

    public function download(Request $request, GeneratedReport $report)
    {
        $this->authorize('reports.view');
        $u = $request->user();
        // laporan dibuat dalam scope pembuatnya; user lain hanya boleh jika scope-nya seluruh perusahaan atau pembuatnya sendiri
        abort_unless($report->user_id === $u->id || config('eoip.roles.'.$u->role.'.scope') === 'all' || $u->can('approvals.decide'), 403);
        abort_unless($report->file_path && Storage::disk('local')->exists($report->file_path), 404);
        Audit::log('report', 'download', "Mengunduh {$report->code}", $report);

        return Storage::disk('local')->download($report->file_path, \Illuminate\Support\Str::slug($report->title).'.'.$report->format);
    }

    public function history(Request $request)
    {
        $this->authorize('reports.view');
        $u = $request->user();
        $q = GeneratedReport::with(['user:id,name', 'approval:id,approvable_id,approvable_type,status']);
        if (config('eoip.roles.'.$u->role.'.scope') !== 'all' && ! $u->can('approvals.decide')) {
            $q->where('user_id', $u->id);
        }
        if ($t = $request->string('type')->toString()) $q->where('report_type', $t);

        return Inertia::render('reports/history', ['reports' => $q->latest('id')->paginate(20)->withQueryString(), 'types' => ReportService::TYPES, 'filters' => $request->only(['type', 'highlight']), 'canSubmit' => $u->can('approvals.submit') || $u->can('*')]);
    }

    public function saveTemplate(Request $request)
    {
        $this->authorize('reports.generate');
        $data = $request->validate(['name' => 'required|string|max:120', 'type' => 'required|in:'.implode(',', array_keys(ReportService::TYPES))]);
        $t = ReportTemplate::create(['name' => $data['name'], 'report_type' => $data['type'], 'filters' => $this->filters($request), 'user_id' => $request->user()->id]);
        Audit::log('report', 'template.save', "Menyimpan template laporan '{$t->name}'", $t);

        return back()->with('success', 'Template laporan tersimpan');
    }

    public function deleteTemplate(Request $request, ReportTemplate $template)
    {
        abort_unless($template->user_id === $request->user()->id, 403);
        $template->delete();

        return back()->with('success', 'Template dihapus');
    }

    public function schedules(Request $request)
    {
        $this->authorize('reports.generate');

        return Inertia::render('reports/schedules', [
            'schedules' => ReportSchedule::with('user:id,name')->where('user_id', $request->user()->id)->orWhere(fn ($q) => $request->user()->can('admin.settings') ? $q->whereNotNull('id') : $q->whereRaw('1=0'))->latest()->get(),
            'types' => ReportService::TYPES,
        ]);
    }

    public function saveSchedule(Request $request, ?ReportSchedule $schedule = null)
    {
        $this->authorize('reports.generate');
        abort_if($schedule && $schedule->user_id !== $request->user()->id && ! $request->user()->can('admin.settings'), 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'report_type' => 'required|in:'.implode(',', array_keys(ReportService::TYPES)), 'frequency' => 'required|in:daily,weekly,monthly', 'format' => 'required|in:xlsx,csv,pdf', 'is_active' => 'boolean', 'region_id' => 'nullable|integer', 'area_id' => 'nullable|integer', 'store_id' => 'nullable|integer']);
        $payload = ['name' => $data['name'], 'report_type' => $data['report_type'], 'frequency' => $data['frequency'], 'format' => $data['format'], 'is_active' => $data['is_active'] ?? true, 'filters' => array_filter(['region_id' => $data['region_id'] ?? null, 'area_id' => $data['area_id'] ?? null, 'store_id' => $data['store_id'] ?? null])];
        $schedule ? $schedule->update($payload) : $schedule = ReportSchedule::create($payload + ['user_id' => $request->user()->id, 'next_run_on' => now()->addDay()->toDateString()]);
        Audit::log('report', 'schedule.save', "Menyimpan jadwal laporan '{$schedule->name}'", $schedule, $payload);

        return back()->with('success', 'Jadwal laporan tersimpan');
    }

    public function runSchedule(Request $request, ReportSchedule $schedule)
    {
        abort_unless($schedule->user_id === $request->user()->id || $request->user()->can('admin.settings'), 403);
        $r = $this->reports->generate($schedule->report_type, $schedule->filters ?? [], $schedule->format, $schedule->user, $schedule->id, $schedule->name);
        $schedule->update(['last_run_at' => now()]);

        return redirect('/reports/history?highlight='.$r->id)->with('success', "Jadwal dijalankan: {$r->code}");
    }

    public function deleteSchedule(Request $request, ReportSchedule $schedule)
    {
        abort_unless($schedule->user_id === $request->user()->id || $request->user()->can('admin.settings'), 403);
        Audit::log('report', 'schedule.delete', "Menghapus jadwal '{$schedule->name}'", $schedule);
        $schedule->delete();

        return back()->with('success', 'Jadwal dihapus');
    }

    // ---------------- Approvals ----------------

    public function submit(Request $request, GeneratedReport $report)
    {
        abort_unless($request->user()->can('approvals.submit') || $request->user()->can('approvals.decide'), 403);
        abort_unless($report->user_id === $request->user()->id || $request->user()->hasPermission('*'), 403);

        return $this->attempt(fn () => $this->reports->submitForApproval($report, $request->user(), $request->input('note')) && null, 'Laporan diajukan untuk persetujuan');
    }

    public function approvals(Request $request)
    {
        $u = $request->user();
        abort_unless($u->can('approvals.decide') || $u->can('approvals.submit') || $u->can('reports.view'), 403);
        $q = Approval::with(['approvable', 'submitter:id,name', 'reviewer:id,name', 'histories.user:id,name']);
        if (! $u->can('approvals.decide')) {
            $q->where('submitted_by', $u->id);
        }
        $status = $request->string('status', 'pending')->toString();
        $status === 'pending' ? $q->whereIn('status', ['submitted', 'under_review']) : ($status !== 'all' ? $q->where('status', $status) : null);

        return Inertia::render('reports/approvals', ['approvals' => $q->latest('updated_at')->paginate(15)->withQueryString(), 'status' => $status, 'canDecide' => $u->can('approvals.decide'), 'userId' => $u->id]);
    }

    public function transition(Request $request, Approval $approval)
    {
        $data = $request->validate(['to' => 'required|in:submitted,under_review,approved,rejected,revision_required', 'note' => 'nullable|string|max:1000']);
        if ($data['to'] === 'submitted') {
            abort_unless($approval->submitted_by === $request->user()->id, 403);
        }

        return $this->attempt(fn () => $this->reports->transition($approval, $data['to'], $request->user(), $data['note'] ?? null) && null, 'Status approval diperbarui');
    }
}
