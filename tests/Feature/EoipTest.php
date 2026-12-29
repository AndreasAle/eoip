<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\GeneratedReport;
use App\Models\ImportBatch;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\ReportService;
use App\Workflows\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tes alur utama EOIP: impor idempoten, validasi, RBAC + scope data,
 * dedupe workflow, aturan approval, dan laporan.
 */
class EoipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // seed di dalam transaksi tes (di-rollback tiap tes) agar tiap tes mulai dari data identik
        if (! User::where('email', 'mt@eoip.test')->exists()) {
            $this->seed();
        }
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function sample(string $name): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'eoip').'.xlsx';
        copy(public_path("samples/$name"), $tmp);

        return new UploadedFile($tmp, $name, null, null, true);
    }

    /** Unggah → validasi (mapping saran otomatis) → commit; kembalikan batch. */
    private function importSales(User $u, string $file = 'daily_sales.xlsx', ?string $sheet = null): ImportBatch
    {
        $this->actingAs($u)->post('/imports', ['file' => $this->sample($file), 'dataset' => 'sales'])->assertRedirect();
        $batch = ImportBatch::latest('id')->first();
        if ($sheet) {
            $this->post("/imports/{$batch->id}/sheet", ['sheet' => $sheet]);
        }
        $page = $this->get("/imports/{$batch->id}")->assertOk()->viewData('page');
        $mapping = array_filter($page['props']['suggestion']['mapping']);
        $this->post("/imports/{$batch->id}/validate", ['mapping' => $mapping])->assertRedirect();
        $this->post("/imports/{$batch->id}/commit")->assertRedirect();

        return $batch->fresh();
    }

    public function test_guest_is_redirected_and_registration_is_disabled(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
    }

    public function test_every_main_page_renders_for_super_admin(): void
    {
        $this->actingAs($this->user('superadmin@eoip.test'));
        foreach (['/dashboard', '/operations-overview', '/sales', '/inventory', '/workforce', '/operations/findings', '/data-sources', '/imports', '/mapping-templates', '/data-quality', '/master-data/stores', '/master-data/targets', '/workflows', '/workflow-runs', '/automation-alerts', '/reports?preview=1', '/reports/history', '/report-schedules', '/approvals', '/notifications', '/admin/users', '/admin/organization', '/admin/audit-logs', '/admin/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_import_is_idempotent_and_reimport_updates_instead_of_duplicating(): void
    {
        $mt = $this->user('mt@eoip.test');
        $first = $this->importSales($mt);
        $this->assertSame('committed', $first->status);
        $this->assertSame(90, $first->inserted_rows);
        $sum = DB::table('sales_daily')->sum('sales_amount');
        $rows = DB::table('sales_daily')->count();

        $second = $this->importSales($mt);
        $this->assertSame($first->id, $second->duplicate_of_batch_id, 'file identik harus terdeteksi');
        $this->assertSame(0, $second->inserted_rows);
        $this->assertSame(90, $second->updated_rows);
        $this->assertEquals($sum, DB::table('sales_daily')->sum('sales_amount'));
        $this->assertSame($rows, DB::table('sales_daily')->count());

        // commit ulang batch yang sama tidak boleh memproses ulang
        $this->post("/imports/{$second->id}/commit");
        $this->assertSame($rows, DB::table('sales_daily')->count());
    }

    public function test_second_sheet_with_different_column_format_is_mapped_automatically(): void
    {
        $batch = $this->importSales($this->user('mt@eoip.test'), 'daily_sales.xlsx', 'Format B - Jatim');
        $this->assertSame('committed', $batch->status);
        $this->assertGreaterThan(0, $batch->inserted_rows);
        $this->assertSame(0, $batch->invalid_rows);
    }

    public function test_problematic_file_is_validated_and_only_valid_rows_are_committed(): void
    {
        $batch = $this->importSales($this->user('mt@eoip.test'), 'daily_sales_problematic.xlsx');
        $this->assertSame(30, $batch->valid_rows);
        $this->assertSame(7, $batch->invalid_rows);
        $this->assertSame(2, $batch->duplicate_rows);
        $this->assertSame(30, $batch->inserted_rows);
        $errors = $batch->rows()->where('status', 'invalid')->pluck('errors')->flatten()->implode(' | ');
        foreach (['Kode toko wajib diisi', 'bukan angka', 'tidak terdaftar', 'negatif', 'tidak valid'] as $msg) {
            $this->assertStringContainsString($msg, $errors);
        }
    }

    public function test_commit_triggers_workflow_once_and_notifies_area_managers(): void
    {
        $batch = $this->importSales($this->user('mt@eoip.test'));
        $runs = WorkflowRun::where('dedupe_key', 'like', '%:import:'.$batch->id)->get();
        $this->assertTrue($runs->contains(fn ($r) => $r->workflow->code === 'WF-01' && $r->status === 'success'));

        // event yang sama dikirim ulang → tidak ada eksekusi kedua
        app(WorkflowEngine::class)->dispatch('import.committed', ['batch_id' => $batch->id, 'dataset' => 'sales', 'duplicates' => 0], 'import:'.$batch->id);
        $this->assertSame($runs->count(), WorkflowRun::where('dedupe_key', 'like', '%:import:'.$batch->id)->count());

        // toko lemah ST-104 berada di area AR-01-01 → Area Manager area itu menerima notifikasi
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->user('area@eoip.test')->id, 'type' => 'target_missed']);
    }

    public function test_store_manager_only_sees_own_store_and_cannot_import_other_stores(): void
    {
        $sm = $this->user('store@eoip.test');
        $page = $this->actingAs($sm)->get('/dashboard')->assertOk()->viewData('page');
        $this->assertSame(1, $page['props']['kpi']['activeStores']);
        $this->assertCount(1, $page['props']['org']['stores']);
        // meminta toko lain lewat URL tidak membocorkan data
        $other = DB::table('stores')->where('code', 'ST-301')->value('id');
        $page = $this->get('/dashboard?store_id='.$other)->assertOk()->viewData('page');
        $this->assertSame(0, $page['props']['kpi']['activeStores']);
        $this->assertEquals(0, $page['props']['kpi']['sales']['total']);

        // Store manager boleh impor, tetapi baris milik toko lain ditolak saat validasi
        $before = DB::table('sales_daily')->count();
        $batch = $this->importSales($sm);
        $this->assertSame(6, $batch->valid_rows, 'hanya 6 kategori milik ST-101');
        $this->assertSame(84, $batch->invalid_rows);
        $this->assertStringContainsString('tidak berwenang', implode(' ', $batch->rows()->where('status', 'invalid')->first()->errors));
        $this->assertSame($before + 6, DB::table('sales_daily')->count());
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
    }

    public function test_area_manager_scope_is_limited_to_area(): void
    {
        $am = $this->user('area@eoip.test');
        $page = $this->actingAs($am)->get('/sales')->assertOk()->viewData('page');
        $codes = collect($page['props']['stores'])->pluck('code');
        $this->assertCount(5, $codes);
        $this->assertTrue($codes->every(fn ($c) => str_starts_with($c, 'ST-10') || in_array($c, ['ST-101', 'ST-102', 'ST-103', 'ST-104', 'ST-105'], true)));
    }

    public function test_approval_rules_block_self_approval_and_require_note(): void
    {
        $director = $this->user('director@eoip.test');
        $mt = $this->user('mt@eoip.test');
        $svc = app(ReportService::class);
        $report = $svc->generate('weekly_performance', [], 'xlsx', $mt);
        Storage::disk('local')->assertExists($report->file_path);

        $this->actingAs($mt)->post("/reports/{$report->id}/submit", ['note' => 'mohon cek'])->assertRedirect();
        $approval = Approval::firstOrFail();
        $this->assertSame('submitted', $approval->status);

        // MT tidak berwenang memutuskan
        $this->post("/approvals/{$approval->id}/transition", ['to' => 'approved'])->assertSessionHas('error');
        // Penolakan tanpa catatan ditolak
        $this->actingAs($director)->post("/approvals/{$approval->id}/transition", ['to' => 'rejected'])->assertSessionHas('error');
        $this->assertSame('submitted', $approval->fresh()->status);

        $this->post("/approvals/{$approval->id}/transition", ['to' => 'revision_required', 'note' => 'tambahkan area'])->assertSessionHas('success');
        $this->actingAs($mt)->post("/reports/{$report->id}/submit")->assertSessionHas('success');
        $this->actingAs($director)->post("/approvals/{$approval->id}/transition", ['to' => 'approved'])->assertSessionHas('success');
        $this->assertSame('approved', GeneratedReport::find($report->id)->approval_status);
        $this->assertSame(['submitted', 'revision_required', 'submitted', 'approved'], $approval->histories()->orderBy('id')->pluck('to_status')->all());

        // direktur yang mengajukan sendiri tidak boleh menyetujui
        $own = $svc->generate('weekly_performance', [], 'csv', $director);
        $this->post("/reports/{$own->id}/submit");
        $a2 = Approval::where('approvable_id', $own->id)->firstOrFail();
        $this->post("/approvals/{$a2->id}/transition", ['to' => 'approved'])->assertSessionHas('error');
    }

    public function test_reports_generate_all_formats(): void
    {
        $this->actingAs($this->user('mt@eoip.test'));
        foreach (['xlsx', 'csv', 'pdf'] as $f) {
            $this->post('/reports/generate', ['type' => 'monthly_management', 'format' => $f])->assertRedirect();
            $r = GeneratedReport::latest('id')->first();
            $this->assertSame($f, $r->format);
            $this->get("/reports/{$r->id}/download")->assertOk();
        }
    }

    public function test_daily_scheduler_runs_without_error_and_is_idempotent(): void
    {
        $this->artisan('eoip:run-daily')->assertSuccessful();
        $count = WorkflowRun::count();
        $this->assertGreaterThan(0, $count);
        $this->artisan('eoip:run-daily')->assertSuccessful();
        $this->assertSame($count, WorkflowRun::where('trigger_event', '!=', 'import.committed')->count() + WorkflowRun::where('trigger_event', 'import.committed')->count());
        $this->assertSame(0, WorkflowRun::where('status', 'failed')->count(), WorkflowRun::where('status', 'failed')->pluck('error')->implode('; '));
    }

    public function test_audit_log_records_login_and_import(): void
    {
        $this->post('/login', ['email' => 'mt@eoip.test', 'password' => 'salah'])->assertSessionHasErrors();
        $this->assertDatabaseHas('activity_logs', ['category' => 'auth', 'action' => 'login.failed']);
        $this->importSales($this->user('mt@eoip.test'));
        $this->assertDatabaseHas('activity_logs', ['category' => 'import', 'action' => 'commit']);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $u = $this->user('hr@eoip.test');
        $u->update(['is_active' => false]);
        $this->post('/login', ['email' => 'hr@eoip.test', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
    }
}
