<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * MOCK API — SIMULASI gateway POS. Bukan sistem nyata.
 * Menghasilkan penjualan per toko & kategori untuk satu tanggal berdasarkan
 * rata-rata 7 hari sebelumnya ± variasi deterministik.
 */
class MockApiController extends Controller
{
    public function dailySales(Request $request)
    {
        $date = $request->query('date') ?: now()->subDay()->toDateString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['error' => 'Parameter date harus YYYY-MM-DD'], 422);
        }
        $from = Carbon::parse($date)->subDays(7)->toDateString();
        $to = Carbon::parse($date)->subDay()->toDateString();
        $avg = DB::table('sales_daily as d')->join('stores as s', 's.id', '=', 'd.store_id')->join('product_categories as c', 'c.id', '=', 'd.category_id')
            ->whereBetween('d.sales_date', [$from, $to])->selectRaw('s.code sc, c.code cc, avg(d.sales_amount) a, avg(d.transactions) t')->groupBy('s.code', 'c.code')->get();
        mt_srand(crc32($date));
        $data = $avg->map(fn ($r) => ['store_code' => $r->sc, 'sales_date' => $date, 'category_code' => $r->cc, 'sales_amount' => round($r->a * (0.9 + mt_rand(0, 20) / 100), -2), 'transactions' => (int) round($r->t)])->values();

        return response()->json(['simulated' => true, 'source' => 'EOIP mock POS gateway', 'date' => $date, 'count' => $data->count(), 'data' => $data]);
    }
}
