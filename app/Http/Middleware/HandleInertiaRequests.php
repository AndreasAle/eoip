<?php

namespace App\Http\Middleware;

use App\Models\AppNotification;
use App\Support\DataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'company' => config('eoip.company'),
            'companyNote' => config('eoip.company_note'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role,
                    'role_label' => $user->roleLabel(), 'scope_label' => $user->scopeLabel(),
                ] : null,
                // hanya untuk menampilkan/menyembunyikan menu; otorisasi tetap di backend
                'permissions' => $user ? config('eoip.roles.'.$user->role.'.permissions', []) : [],
            ],
            'unreadCount' => fn () => $user ? AppNotification::where('user_id', $user->id)->whereNull('read_at')->count() : 0,
            'org' => fn () => $user ? $this->org($user) : null,
            'flash' => fn () => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error')],
        ]);
    }

    /** Opsi filter organisasi sesuai hak akses user. */
    private function org($user): array
    {
        $allowed = DataScope::allowedFor($user);
        $stores = DB::table('stores')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed ?: [0]))->orderBy('code')->get(['id', 'code', 'name', 'area_id']);
        $areaIds = $stores->pluck('area_id')->unique();
        $areas = DB::table('areas')->whereIn('id', $areaIds)->orderBy('code')->get(['id', 'code', 'name', 'region_id']);
        $regions = DB::table('regions')->whereIn('id', $areas->pluck('region_id')->unique())->orderBy('code')->get(['id', 'code', 'name']);

        return ['regions' => $regions, 'areas' => $areas, 'stores' => $stores, 'latestDate' => cache()->remember('eoip.latest_sales_date', 60, fn () => DB::table('sales_daily')->max('sales_date'))];
    }
}
