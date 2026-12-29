<?php

namespace App\Http\Controllers;

use App\Integration\Connectors\DatabaseAdapter;
use App\Integration\Connectors\RestConnector;
use App\Integration\Datasets\Dataset;
use App\Integration\ImportService;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\MappingTemplate;
use App\Models\User;
use App\Services\Analytics;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Data Sources, Import Center, Mapping Templates, Data Quality. */
class IntegrationController extends Controller
{
    public function __construct(private ImportService $imports) {}

    private function datasets(User $user): array
    {
        return collect(Dataset::REGISTRY)->keys()->filter(fn ($k) => $user->can("imports.dataset.$k"))->map(fn ($k) => Dataset::make($k)->describe())->values()->all();
    }

    private function guardBatch(Request $request, ImportBatch $batch): void
    {
        $u = $request->user();
        abort_unless($u->can('imports.manage') && $u->can("imports.dataset.{$batch->dataset}"), 403);
        // pengguna dengan scope terbatas hanya melihat batch miliknya
        if (config('eoip.roles.'.$u->role.'.scope') !== 'all') {
            abort_unless($batch->user_id === $u->id, 403);
        }
    }

    // ---------------- Data sources ----------------

    public function sources(Request $request)
    {
        $this->authorize('imports.manage');
        $sources = DataSource::with('owner:id,name')->withCount(['batches', 'batches as failed_count' => fn ($q) => $q->where('status', 'failed')])->orderBy('code')->get();
        $stats = ImportBatch::selectRaw('data_source_id, max(committed_at) last_commit, sum(inserted_rows + updated_rows) rows_total')->groupBy('data_source_id')->get()->keyBy('data_source_id');

        return Inertia::render('data/sources', [
            'sources' => $sources->map(fn ($s) => $s->toArray() + ['last_commit' => $stats[$s->id]->last_commit ?? null, 'rows_total' => (int) ($stats[$s->id]->rows_total ?? 0)]),
            'datasets' => collect(Dataset::REGISTRY)->keys()->map(fn ($k) => ['key' => $k, 'label' => Dataset::make($k)->label()]),
            'canManage' => $request->user()->can('sources.manage'),
            'roles' => collect(config('eoip.roles'))->map(fn ($r, $k) => ['key' => $k, 'label' => $r['label']])->values(),
        ]);
    }

    public function saveSource(Request $request, ?DataSource $source = null)
    {
        $this->authorize('sources.manage');
        $data = $request->validate([
            'code' => 'required|string|max:40|unique:data_sources,code'.($source ? ','.$source->id : ''),
            'name' => 'required|string|max:160', 'type' => 'required|in:excel,csv,manual,rest_api,database',
            'dataset' => 'required|in:'.implode(',', array_keys(Dataset::REGISTRY)), 'owner_role' => 'nullable|string',
            'description' => 'nullable|string|max:1000', 'purpose' => 'nullable|string|max:255',
            'schedule' => 'nullable|in:daily', 'retention_days' => 'required|integer|min:30|max:3650', 'is_active' => 'boolean',
            'endpoint' => 'nullable|string|max:255', 'data_path' => 'nullable|string|max:60',
        ]);
        $cfg = $data['type'] === 'rest_api' ? ['endpoint' => $data['endpoint'] ?? null, 'method' => 'GET', 'data_path' => $data['data_path'] ?: 'data'] : ($source?->config ?? []);
        unset($data['endpoint'], $data['data_path']);
        $data['is_simulated'] = $data['type'] === 'rest_api' && str_starts_with((string) ($cfg['endpoint'] ?? ''), '/api/mock');
        $old = $source?->toArray();
        $source ? $source->update($data + ['config' => $cfg]) : $source = DataSource::create($data + ['config' => $cfg]);
        Audit::log('admin', $old ? 'source.update' : 'source.create', ($old ? 'Mengubah' : 'Menambah').' sumber data '.$source->code, $source, $old ? ['before' => array_intersect_key($old, $data), 'after' => $data] : $data);

        return back()->with('success', 'Sumber data tersimpan');
    }

    public function syncSource(Request $request, DataSource $source, RestConnector $rest, DatabaseAdapter $db)
    {
        $this->authorize('sources.manage');
        if ($source->type === 'database') {
            $r = $db->test($source);
            $source->update(['last_run_at' => now(), 'last_status' => $r['ok'] ? 'success' : 'not_configured']);

            return back()->with($r['ok'] ? 'success' : 'error', $r['message']);
        }
        abort_unless($source->type === 'rest_api', 422);
        $date = $request->input('date') ?: \Illuminate\Support\Carbon::parse(Analytics::latestDate())->addDay()->toDateString();

        return $this->attempt(function () use ($rest, $source, $request, $date) {
            $b = $rest->sync($source, $request->user(), $date);

            return redirect("/imports/{$b->id}")->with('success', "Sinkronisasi {$date} selesai: {$b->inserted_rows} baru, {$b->updated_rows} diperbarui");
        }, '');
    }

    // ---------------- Imports ----------------

    public function index(Request $request)
    {
        $this->authorize('imports.manage');
        $u = $request->user();
        $q = ImportBatch::with(['user:id,name', 'source:id,code,name'])->whereIn('dataset', collect(Dataset::REGISTRY)->keys()->filter(fn ($k) => $u->can("imports.dataset.$k")));
        if (config('eoip.roles.'.$u->role.'.scope') !== 'all') {
            $q->where('user_id', $u->id);
        }
        foreach (['status', 'dataset'] as $f) {
            if ($v = $request->string($f)->toString()) $q->where($f, $v);
        }
        if ($s = $request->string('q')->toString()) {
            $q->where(fn ($w) => $w->where('code', 'like', "%$s%")->orWhere('original_filename', 'like', "%$s%"));
        }

        return Inertia::render('data/imports', [
            'batches' => $q->latest('id')->paginate(20)->withQueryString(),
            'filters' => $request->only(['status', 'dataset', 'q']),
            'datasets' => $this->datasets($u),
            'sources' => DataSource::where('is_active', true)->whereIn('type', ['excel', 'csv'])->get(['id', 'code', 'name', 'dataset']),
            'samples' => collect(glob(public_path('samples/*')))->map(fn ($p) => ['name' => basename($p), 'url' => '/samples/'.basename($p), 'size' => filesize($p)])->values(),
        ]);
    }

    public function upload(Request $request)
    {
        $this->authorize('imports.manage');
        $data = $request->validate(['file' => 'required|file|max:20480|mimes:xlsx,xls,csv,txt', 'dataset' => 'required|in:'.implode(',', array_keys(Dataset::REGISTRY)), 'data_source_id' => 'nullable|exists:data_sources,id']);
        abort_unless($request->user()->can("imports.dataset.{$data['dataset']}"), 403, 'Anda tidak berwenang mengimpor dataset ini');
        $batch = $this->imports->upload($request->file('file'), $data['dataset'], $data['data_source_id'] ?? null, $request->user());
        if ($batch->status === 'failed') {
            return redirect("/imports/{$batch->id}")->with('error', $batch->error_message);
        }

        return redirect("/imports/{$batch->id}")->with('success', 'File diunggah. Pilih worksheet dan periksa mapping kolom.');
    }

    public function show(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        $preview = null;
        $suggestion = null;
        if (in_array($batch->status, ['uploaded', 'validated', 'failed'], true) && $batch->stored_path) {
            try {
                $preview = $this->imports->read($batch, 15);
                $suggestion = $batch->mapping && $batch->status !== 'uploaded' ? ['mapping' => $batch->mapping, 'template_id' => $batch->mapping_template_id, 'template_name' => $batch->template?->name, 'confidence' => []] : $this->imports->suggest($batch->dataset, $preview['headers']);
                $preview['rows'] = array_values(array_map(fn ($r, $n) => ['_row' => $n] + $r, $preview['rows'], array_keys($preview['rows'])));
            } catch (\Throwable $e) {
                $preview = ['error' => $e->getMessage()];
            }
        }
        $tab = $request->string('tab', 'issues')->toString();
        $rowsQ = $batch->rows()->orderBy('row_number');
        match ($tab) {
            'review' => $rowsQ->where('status', 'duplicate'),
            'valid' => $rowsQ->whereIn('status', ['valid', 'committed']),
            'skipped' => $rowsQ->where('status', 'skipped'),
            default => $rowsQ->where('status', 'invalid'),
        };

        return Inertia::render('data/import-show', [
            'batch' => $batch->load(['user:id,name', 'source:id,code,name', 'template:id,name']),
            'dataset' => Dataset::make($batch->dataset)->describe(),
            'preview' => $preview,
            'suggestion' => $suggestion,
            'tab' => $tab,
            'rows' => $batch->status === 'uploaded' ? null : $rowsQ->paginate(25)->withQueryString(),
            'previous' => $batch->duplicate_of_batch_id ? ImportBatch::find($batch->duplicate_of_batch_id, ['id', 'code', 'committed_at']) : null,
            'runs' => \App\Models\WorkflowRun::with('workflow:id,code,name')->where('dedupe_key', 'like', '%:import:'.$batch->id)->get(),
        ]);
    }

    public function selectSheet(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        $data = $request->validate(['sheet' => 'required|string']);
        abort_unless(in_array($data['sheet'], $batch->sheets ?? [], true), 422);
        $batch->update(['sheet_name' => $data['sheet'], 'status' => $batch->status === 'committed' ? 'committed' : 'uploaded', 'mapping' => null]);

        return back();
    }

    public function validateBatch(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        abort_if($batch->status === 'committed', 422, 'Batch sudah di-commit');
        $mapping = array_filter($request->validate(['mapping' => 'required|array'])['mapping'], fn ($v) => $v !== null && $v !== '');
        $allowed = array_keys(Dataset::make($batch->dataset)->fields());
        $mapping = array_intersect_key($mapping, array_flip($allowed));

        return $this->attempt(function () use ($batch, $mapping, $request) {
            $b = $this->imports->validate($batch, $mapping, $request->user());
            if ($request->boolean('save_template') && $request->filled('template_name')) {
                $this->imports->saveTemplate($b, $request->string('template_name'), $request->user());
            }

            return redirect("/imports/{$b->id}?tab=".($b->invalid_rows ? 'issues' : ($b->duplicate_rows ? 'review' : 'valid')))->with('success', "Validasi selesai: {$b->valid_rows} valid, {$b->invalid_rows} tidak valid, {$b->duplicate_rows} duplikat");
        }, '');
    }

    public function commit(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);

        return $this->attempt(function () use ($batch, $request) {
            $b = $this->imports->commit($batch, $request->user());

            return redirect("/imports/{$b->id}?tab=valid")->with('success', "Commit selesai: {$b->inserted_rows} baris baru, {$b->updated_rows} diperbarui. Workflow terkait dijalankan.");
        }, '');
    }

    public function retry(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        abort_unless($batch->status === 'failed', 422);

        return $this->attempt(function () use ($batch, $request) {
            $b = $batch->mapping ? $this->imports->validate($batch, $batch->mapping, $request->user()) : $batch;
            if ($b->status === 'validated') {
                $b = $this->imports->commit($b, $request->user());
            }

            return redirect("/imports/{$b->id}")->with('success', 'Percobaan ulang: status '.$b->status);
        }, '');
    }

    public function cancel(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        abort_if($batch->status === 'committed', 422);
        $batch->update(['status' => 'cancelled']);
        Audit::log('import', 'cancel', "Membatalkan {$batch->code}", $batch);

        return redirect('/imports')->with('success', "Batch {$batch->code} dibatalkan; tidak ada data yang masuk ke database operasional");
    }

    public function saveTemplate(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        abort_unless($batch->mapping, 422);
        $t = $this->imports->saveTemplate($batch, $request->validate(['name' => 'required|string|max:120'])['name'], $request->user());

        return back()->with('success', "Template '{$t->name}' tersimpan. File dengan header yang sama akan dipetakan otomatis.");
    }

    public function fixRow(Request $request, ImportRow $row)
    {
        $this->guardBatch($request, $row->batch);
        $row = $this->imports->fixRow($row, $request->validate(['values' => 'required|array'])['values'], $request->user());

        return back()->with($row->status === 'valid' ? 'success' : 'error', $row->status === 'valid' ? "Baris {$row->row_number} kini valid" : 'Masih ada kesalahan: '.implode('; ', $row->errors ?? []));
    }

    public function skipRow(Request $request, ImportRow $row)
    {
        $this->guardBatch($request, $row->batch);
        $this->imports->skipRow($row, $request->user());

        return back()->with('success', "Baris {$row->row_number} diabaikan");
    }

    public function errorsCsv(Request $request, ImportBatch $batch)
    {
        $this->guardBatch($request, $batch);
        $rows = $batch->rows()->whereIn('status', ['invalid', 'duplicate'])->orderBy('row_number')->get();
        $headers = $batch->headers ?? [];

        return response()->streamDownload(function () use ($rows, $headers) {
            $fh = fopen('php://output', 'w');
            fwrite($fh, "\xEF\xBB\xBF");
            fputcsv($fh, ['Baris', 'Status', 'Kesalahan', ...$headers]);
            foreach ($rows as $r) {
                fputcsv($fh, [$r->row_number, $r->status, implode('; ', $r->errors ?? []), ...array_map(fn ($h) => $r->raw_data[$h] ?? '', $headers)]);
            }
            fclose($fh);
        }, "error-log-{$batch->code}.csv", ['Content-Type' => 'text/csv']);
    }

    // ---------------- Mapping templates ----------------

    public function templates(Request $request)
    {
        $this->authorize('imports.manage');

        return Inertia::render('data/templates', [
            'templates' => MappingTemplate::with('creator:id,name')->latest('updated_at')->get(),
            'datasets' => collect(Dataset::REGISTRY)->keys()->mapWithKeys(fn ($k) => [$k => Dataset::make($k)->describe()]),
        ]);
    }

    public function deleteTemplate(Request $request, MappingTemplate $template)
    {
        $this->authorize('sources.manage');
        Audit::log('import', 'template.delete', "Menghapus template '{$template->name}'", $template, $template->toArray());
        $template->delete();

        return back()->with('success', 'Template dihapus; batch lama tetap menyimpan mapping-nya sendiri');
    }

    // ---------------- Data quality ----------------

    public function quality(Request $request)
    {
        $this->authorize('imports.manage');
        $since = now()->subDays(30);
        $byDataset = ImportBatch::where('created_at', '>=', $since)->whereNotIn('status', ['cancelled'])
            ->selectRaw('dataset, count(*) batches, sum(total_rows) total, sum(valid_rows) valid, sum(invalid_rows) invalid, sum(duplicate_rows) dup, sum(case when status=\'failed\' then 1 else 0 end) failed')->groupBy('dataset')->get();
        $errors = ImportRow::join('import_batches as b', 'b.id', '=', 'import_rows.import_batch_id')->where('import_rows.status', 'invalid')->where('import_rows.created_at', '>=', $since)->pluck('import_rows.errors')
            ->flatMap(fn ($e) => is_array($e) ? $e : (json_decode($e, true) ?? []))->map(fn ($e) => preg_replace("/'[^']*'/", "'…'", $e))->countBy()->sortDesc()->take(10);
        $freshness = collect([
            ['dataset' => 'sales', 'label' => 'Penjualan', 'latest' => DB::table('sales_daily')->max('sales_date')],
            ['dataset' => 'inventory', 'label' => 'Stok', 'latest' => DB::table('inventory_snapshots')->max('snapshot_date')],
            ['dataset' => 'attendance', 'label' => 'Absensi', 'latest' => DB::table('attendances')->max('work_date')],
            ['dataset' => 'audit', 'label' => 'Temuan audit', 'latest' => DB::table('audit_findings')->max('audit_date')],
            ['dataset' => 'targets', 'label' => 'Target', 'latest' => DB::table('sales_targets')->max('period')],
        ]);
        $ref = Analytics::latestDate();
        $missing = DB::table('stores')->where('is_active', true)->whereNotExists(fn ($q) => $q->from('sales_daily')->whereColumn('sales_daily.store_id', 'stores.id')->where('sales_date', $ref))->get(['code', 'name']);
        $noTarget = DB::table('stores')->where('is_active', true)->whereNotExists(fn ($q) => $q->from('sales_targets')->whereColumn('sales_targets.store_id', 'stores.id')->where('period', substr($ref, 0, 7)))->get(['code', 'name']);

        return Inertia::render('data/quality', [
            'byDataset' => $byDataset, 'topErrors' => $errors->map(fn ($n, $e) => ['error' => $e, 'count' => $n])->values(), 'freshness' => $freshness,
            'completeness' => ['date' => $ref, 'missingSales' => $missing, 'missingTargets' => $noTarget],
            'review' => ImportRow::where('status', 'duplicate')->count(),
        ]);
    }
}
