<?php

namespace App\Console\Commands;

use App\Services\Analytics;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Membuat file contoh impor di public/samples (data sintetis, aman diunduh). */
class MakeSampleFiles extends Command
{
    protected $signature = 'eoip:sample-files';

    protected $description = 'Buat contoh file Excel/CSV untuk demo integrasi data';

    private string $dir;

    public function handle(): int
    {
        $this->dir = public_path('samples');
        @mkdir($this->dir, 0775, true);
        mt_srand(77);
        $next = Carbon::parse(Analytics::latestDate())->addDay();
        $d = $next->toDateString();
        $cats = DB::table('product_categories')->orderBy('id')->get(['code', 'name']);
        $stores = DB::table('stores')->orderBy('code')->pluck('code')->all();
        $avg = DB::table('sales_daily as s')->join('stores as t', 't.id', '=', 's.store_id')->join('product_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.sales_date', '>=', $next->copy()->subDays(7)->toDateString())->selectRaw('t.code sc, c.code cc, avg(s.sales_amount) a, avg(s.transactions) t')->groupBy('t.code', 'c.code')->get()->keyBy(fn ($r) => $r->sc.$r->cc);
        $amt = fn ($s, $c, $f = 1.0) => round(($avg[$s.$c]->a ?? 2_000_000) * $f * (0.92 + mt_rand(0, 16) / 100), -2);
        $trx = fn ($s, $c) => (int) round($avg[$s.$c]->t ?? 40);

        // 1. daily_sales.xlsx — dua sheet dengan struktur kolom berbeda (Format A cabang Jabar, Format B cabang Jatim)
        $a = [['Kode Toko', 'Tanggal', 'Kategori', 'Penjualan', 'Jumlah Transaksi']];
        foreach (array_slice($stores, 0, 15) as $s) {
            foreach ($cats as $c) {
                $weak = in_array(substr($s, -2), ['04', '09', '13'], true);
                $a[] = [$s, $next->format('d/m/Y'), $c->code, $amt($s, $c->code, $weak ? 0.55 : 1), $trx($s, $c->code)];
            }
        }
        $b = [['Store ID', 'Transaction Date', 'Category', 'Revenue', 'Trx']];
        foreach (array_slice($stores, 30, 15) as $s) {
            foreach ($cats as $c) {
                $b[] = [$s, $d, $c->name, number_format($amt($s, $c->code), 0, ',', '.'), $trx($s, $c->code)];
            }
        }
        $this->xlsx('daily_sales.xlsx', ['Format A - Jabar' => $a, 'Format B - Jatim' => $b]);

        // 2. daily_sales_problematic.xlsx — duplikat, kolom wajib kosong, tipe tidak valid, kode tidak terdaftar
        $p = [['Kode Toko', 'Tanggal', 'Kategori', 'Penjualan', 'Jumlah Transaksi']];
        foreach (array_slice($stores, 15, 5) as $s) {
            foreach ($cats as $c) {
                $p[] = [$s, $d, $c->code, $amt($s, $c->code), $trx($s, $c->code)];
            }
        }
        $p[] = [$stores[15], $d, 'CAT-01', 1500000, 30];          // duplikat baris ke-2
        $p[] = [$stores[16], $d, 'CAT-02', 1750000, 41];          // duplikat
        $p[] = ['', $d, 'CAT-03', 2100000, 50];                    // kode toko kosong
        $p[] = [$stores[17], '', 'CAT-04', 900000, 20];            // tanggal kosong
        $p[] = [$stores[18], $d, 'CAT-05', 'satu juta', 15];       // tipe angka tidak valid
        $p[] = [$stores[19], '31/02/2026', 'CAT-06', 800000, 12];  // tanggal tidak valid
        $p[] = ['ST-999', $d, 'CAT-01', 1200000, 25];              // toko tidak terdaftar
        $p[] = [$stores[19], $d, 'CAT-99', 500000, 10];            // kategori tidak terdaftar
        $p[] = [$stores[18], $d, 'CAT-06', -250000, 5];            // nilai negatif
        $this->xlsx('daily_sales_problematic.xlsx', ['Penjualan' => $p]);

        // 3. store_targets.xlsx — target bulan berikutnya
        $period = $next->copy()->addMonthNoOverflow()->format('Y-m');
        $t = [['Kode Toko', 'Periode', 'Target Penjualan']];
        foreach (DB::table('sales_targets as t')->join('stores as s', 's.id', '=', 't.store_id')->where('period', $next->format('Y-m'))->orderBy('s.code')->get(['s.code', 't.target_amount']) as $r) {
            $t[] = [$r->code, $period, round($r->target_amount * 1.03, -5)];
        }
        $t[] = ['ST-101', $period, ''];       // target kosong
        $this->xlsx('store_targets.xlsx', ['Target '.$period => $t]);

        // 4. inventory_report.xlsx
        $inv = [['Store Code', 'Kode Barang', 'Tanggal Stok', 'Stok Sistem', 'Hasil Hitung', 'Barang Masuk', 'Terjual']];
        $products = DB::table('products')->orderBy('sku')->get(['sku', 'min_stock', 'max_stock']);
        foreach (array_slice($stores, 0, 5) as $si => $s) {
            foreach ($products as $pi => $pr) {
                $qty = ($pi + $si) % 9 === 0 ? mt_rand(0, max(0, $pr->min_stock - 2)) : mt_rand($pr->min_stock, $pr->max_stock);
                $phys = ($pi + $si) % 13 === 0 ? max(0, $qty - mt_rand(2, 6)) : $qty;
                $inv[] = [$s, $pr->sku, $d, $qty, $phys, mt_rand(0, 20), mt_rand(2, 25)];
            }
        }
        $inv[] = [$stores[0], 'PRD-001', $d, 'dua belas', '', 0, 0]; // duplikat + tipe salah
        $this->xlsx('inventory_report.xlsx', ['Stok' => $inv]);

        // 5. employee_attendance.xlsx — format mesin absensi
        $att = [['NIK', 'Tanggal', 'Keterangan', 'Jam Masuk', 'Jam Pulang']];
        foreach (DB::table('employees')->whereIn('store_id', DB::table('stores')->whereIn('code', array_slice($stores, 0, 5))->pluck('id'))->orderBy('code')->get(['code']) as $i => $e) {
            $st = ['H', 'H', 'H', 'H', 'T', 'H', 'S', 'H', 'I', 'H'][$i % 10];
            $att[] = [$e->code, $next->format('d-m-Y'), $st, in_array($st, ['H', 'T'], true) ? ($st === 'T' ? '07:'.mt_rand(10, 45) : '06:5'.mt_rand(0, 9)) : '', in_array($st, ['H', 'T'], true) ? '16:0'.mt_rand(0, 9) : ''];
        }
        $att[] = ['EMP-99999', $next->format('d-m-Y'), 'H', '07:00', '16:00']; // NIK tidak terdaftar
        $att[] = ['EMP-00001', $next->format('d-m-Y'), 'Libur', '', ''];       // status tidak dikenal + duplikat
        $this->xlsx('employee_attendance.xlsx', ['Absensi' => $att]);

        // 6. operational_audit.xlsx
        $aud = [['No Temuan', 'Toko', 'Tanggal Audit', 'Kategori', 'Prioritas', 'Uraian Temuan', 'PIC', 'Deadline']];
        $items = [['kebersihan', 'Tinggi', 'Area gudang lembap, ada kardus rusak'], ['stok', 'Kritis', 'Produk susu kedaluwarsa di chiller'], ['kas', 'Sedang', 'Selisih kas shift pagi Rp 45.000'], ['display', 'Rendah', 'Label harga promo belum diganti'], ['keamanan', 'Tinggi', 'APAR belum diinspeksi 3 bulan'], ['pelayanan', 'Sedang', 'Antrean kasir > 6 menit pada jam sibuk']];
        foreach (array_slice($stores, 0, 12) as $i => $s) {
            [$cat, $prio, $desc] = $items[$i % 6];
            $aud[] = [sprintf('AUD-%s-%03d', $next->format('ym'), $i + 1), $s, $d, $cat, $prio, $desc, 'Kepala Toko', $next->copy()->addDays($prio === 'Kritis' ? 3 : 10)->toDateString()];
        }
        $aud[] = [sprintf('AUD-%s-%03d', $next->format('ym'), 99), $stores[3], $d, 'parkir', 'Sedang', 'Kategori tidak dikenal', '', $next->copy()->subDay()->toDateString()];
        $this->xlsx('operational_audit.xlsx', ['Temuan' => $aud]);

        $this->info('File contoh dibuat di public/samples untuk tanggal '.$d);

        return self::SUCCESS;
    }

    private function xlsx(string $name, array $sheets): void
    {
        $book = new Spreadsheet;
        $i = 0;
        foreach ($sheets as $title => $rows) {
            $ws = $i++ ? $book->createSheet() : $book->getActiveSheet();
            $ws->setTitle(mb_substr($title, 0, 31));
            $ws->fromArray($rows, null, 'A1', true);
            $ws->getStyle('1:1')->getFont()->setBold(true);
            foreach (range('A', chr(ord('A') + count($rows[0]) - 1)) as $c) {
                $ws->getColumnDimension($c)->setAutoSize(true);
            }
        }
        (new Xlsx($book))->save($this->dir.'/'.$name);
        $this->line("  $name");
    }
}
