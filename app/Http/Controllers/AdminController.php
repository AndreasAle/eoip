<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppNotification;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\NotificationChannel;
use App\Models\Region;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WorkflowRun;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Notification Center, Users & Roles, Organization, Audit Logs, System Settings. */
class AdminController extends Controller
{
    public function notifications(Request $request)
    {
        $q = AppNotification::where('user_id', $request->user()->id);
        if ($request->string('state')->toString() === 'unread') $q->whereNull('read_at');
        if ($t = $request->string('type')->toString()) $q->where('type', $t);

        return Inertia::render('admin/notifications', [
            'notifications' => $q->latest('id')->paginate(25)->withQueryString(),
            'filters' => $request->only(['state', 'type']),
            'types' => AppNotification::where('user_id', $request->user()->id)->distinct()->pluck('type'),
            'channels' => NotificationChannel::all(['channel', 'is_configured', 'is_enabled']),
        ]);
    }

    public function readNotification(Request $request, AppNotification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return $notification->link && $request->boolean('go') ? redirect($notification->link) : back();
    }

    public function readAll(Request $request)
    {
        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca');
    }

    public function users(Request $request)
    {
        $this->authorize('admin.users');
        $q = User::with(['region:id,name', 'area:id,name', 'store:id,code,name']);
        if ($s = $request->string('q')->toString()) $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        if ($r = $request->string('role')->toString()) $q->where('role', $r);

        return Inertia::render('admin/users', [
            'users' => $q->orderBy('role')->orderBy('name')->paginate(25)->withQueryString(),
            'roles' => collect(config('eoip.roles'))->map(fn ($r, $k) => ['key' => $k, 'label' => $r['label'], 'scope' => $r['scope'], 'permissions' => $r['permissions']])->values(),
            'filters' => $request->only(['q', 'role']),
            'options' => ['regions' => DB::table('regions')->get(['id', 'code', 'name']), 'areas' => DB::table('areas')->get(['id', 'code', 'name', 'region_id']), 'stores' => DB::table('stores')->orderBy('code')->get(['id', 'code', 'name', 'area_id'])],
        ]);
    }

    public function saveUser(Request $request, ?User $user = null)
    {
        $this->authorize('admin.users');
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => ['required', 'email', Rule::unique('users')->ignore($user?->id)],
            'role' => 'required|in:'.implode(',', array_keys(config('eoip.roles'))),
            'region_id' => 'nullable|exists:regions,id', 'area_id' => 'nullable|exists:areas,id', 'store_id' => 'nullable|exists:stores,id',
            'is_active' => 'boolean', 'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
        ]);
        $scope = config('eoip.roles.'.$data['role'].'.scope');
        $need = ['region' => 'region_id', 'area' => 'area_id', 'store' => 'store_id'][$scope] ?? null;
        if ($need && empty($data[$need])) {
            return back()->withErrors([$need => 'Role ini wajib memiliki penempatan '.$scope]);
        }
        if ($user && $user->id === $request->user()->id && ($data['role'] !== $user->role || ! ($data['is_active'] ?? true))) {
            return back()->with('error', 'Anda tidak dapat mengubah role atau menonaktifkan akun sendiri');
        }
        // turunkan hirarki
        if (! empty($data['store_id'])) {
            $st = DB::table('stores')->join('areas', 'areas.id', '=', 'stores.area_id')->where('stores.id', $data['store_id'])->first(['stores.area_id', 'areas.region_id']);
            [$data['area_id'], $data['region_id']] = [$st->area_id, $st->region_id];
        } elseif (! empty($data['area_id'])) {
            $data['region_id'] = DB::table('areas')->where('id', $data['area_id'])->value('region_id');
        }
        if (empty($data['password'])) unset($data['password']);
        $before = $user?->only(['name', 'email', 'role', 'region_id', 'area_id', 'store_id', 'is_active']);
        $user ? $user->update($data) : $user = User::create($data + ['email_verified_at' => now()]);
        Audit::log('admin', $before ? 'user.update' : 'user.create', ($before ? 'Mengubah' : 'Membuat')." akun {$user->email} ({$user->roleLabel()})", $user, ['before' => $before, 'after' => $user->only(['name', 'email', 'role', 'region_id', 'area_id', 'store_id', 'is_active'])]);

        return back()->with('success', 'Akun tersimpan');
    }

    public function organization(Request $request)
    {
        $this->authorize('masterdata.view');
        $sales = DB::table('sales_daily')->where('sales_date', '>=', now()->subDays(30)->toDateString())->selectRaw('store_id, sum(sales_amount) v')->groupBy('store_id')->pluck('v', 'store_id');
        $emp = DB::table('employees')->where('is_active', true)->selectRaw('store_id, count(*) n')->groupBy('store_id')->pluck('n', 'store_id');

        return Inertia::render('admin/organization', [
            'tree' => Region::with(['areas.stores:id,area_id,code,name,city,format,is_active'])->orderBy('code')->get()->map(fn ($r) => [
                'id' => $r->id, 'code' => $r->code, 'name' => $r->name,
                'manager' => User::where('role', 'regional_manager')->where('region_id', $r->id)->value('name'),
                'areas' => $r->areas->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'manager' => User::where('role', 'area_manager')->where('area_id', $a->id)->value('name'),
                    'stores' => $a->stores->map(fn ($s) => ['code' => $s->code, 'name' => $s->name, 'city' => $s->city, 'format' => $s->format, 'active' => $s->is_active, 'employees' => (int) ($emp[$s->id] ?? 0)])]),
            ]),
            'departments' => DB::table('departments')->leftJoin('employees', 'employees.department_id', '=', 'departments.id')->selectRaw('departments.code, departments.name, count(employees.id) n')->groupBy('departments.code', 'departments.name')->get(),
            'totals' => ['regions' => DB::table('regions')->count(), 'areas' => DB::table('areas')->count(), 'stores' => DB::table('stores')->count(), 'employees' => DB::table('employees')->count(), 'departments' => DB::table('departments')->count()],
        ]);
    }

    public function audit(Request $request)
    {
        $this->authorize('audit.view');
        $q = ActivityLog::with('user:id,name,role');
        foreach (['category', 'user_id'] as $f) {
            if ($v = $request->string($f)->toString()) $q->where($f, $v);
        }
        if ($s = $request->string('q')->toString()) $q->where('description', 'like', "%$s%");
        if ($d = $request->string('from')->toString()) $q->where('created_at', '>=', $d);
        if ($d = $request->string('to')->toString()) $q->where('created_at', '<=', $d.' 23:59:59');

        return Inertia::render('admin/audit', [
            'logs' => $q->latest('id')->paginate(30)->withQueryString(),
            'filters' => $request->only(['category', 'user_id', 'q', 'from', 'to']),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'counts' => ActivityLog::selectRaw('category, count(*) n')->groupBy('category')->pluck('n', 'category'),
        ]);
    }

    public function settings(Request $request)
    {
        $this->authorize('admin.settings');
        $dbSize = config('database.default') === 'sqlite' ? @filesize(config('database.connections.sqlite.database')) : null;

        return Inertia::render('admin/settings', [
            'settings' => SystemSetting::orderBy('key')->get(),
            'channels' => NotificationChannel::all(),
            'health' => [
                'database' => config('database.default'), 'db_size' => $dbSize, 'queue' => config('queue.default'),
                'php' => PHP_VERSION, 'laravel' => app()->version(),
                'imports_failed_7d' => ImportBatch::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count(),
                'workflows_failed_7d' => WorkflowRun::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count(),
                'last_daily_run' => WorkflowRun::where('trigger_event', 'schedule.daily')->max('finished_at'),
                'sources' => DataSource::get(['code', 'name', 'type', 'is_active', 'is_simulated', 'last_status', 'last_run_at']),
                'staging_rows' => DB::table('import_rows')->count(),
                'audit_rows' => ActivityLog::count(),
            ],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $this->authorize('admin.settings');
        $data = $request->validate(['settings' => 'required|array', 'settings.*' => 'required|integer|min:1|max:100000']);
        foreach ($data['settings'] as $k => $v) {
            $s = SystemSetting::find($k);
            if ($s && $s->value != $v) {
                Audit::log('admin', 'setting.update', "Mengubah {$k}: {$s->value} → {$v}", null, ['key' => $k, 'from' => $s->value, 'to' => $v]);
                $s->update(['value' => (string) $v]);
            }
        }

        return back()->with('success', 'Pengaturan tersimpan');
    }
}
