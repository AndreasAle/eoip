<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data sintetis PT Sentra Ritel Nusantara (fiktif).
 * 3 regional, 9 area, 45 toko, 6 departemen, 300 karyawan, 12 bulan data operasional.
 * Deterministik (seed acak tetap) supaya demo dan test dapat diulang.
 */
class DatabaseSeeder extends Seeder
{
    private Carbon $end;

    private Carbon $start;

    public function run(): void
    {
        mt_srand(20261229);
        $this->end = Carbon::parse(config('eoip.demo_end_date', now()->subDay()->toDateString()));
        $this->start = $this->end->copy()->subMonths(12)->addDay();
        $now = now();

        DB::transaction(function () use ($now) {
            $this->organization($now);
            $this->products($now);
            $this->users($now);
            $this->employees($now);
            $this->platform($now);
        });
        $this->sales($now);
        $this->targets($now);
        $this->inventory($now);
        $this->attendance($now);
        $this->operations($now);
    }

    private function organization($now): void
    {
        $regions = [['REG-01', 'Jawa Barat'], ['REG-02', 'Jawa Tengah & DIY'], ['REG-03', 'Jawa Timur']];
        $areaNames = [
            ['Bandung Raya', 'Bogor–Depok', 'Cirebon'],
            ['Semarang', 'Yogyakarta', 'Solo Raya'],
            ['Surabaya', 'Malang', 'Kediri'],
        ];
        $cities = [
            ['Bandung', 'Cimahi', 'Sumedang', 'Bogor', 'Depok', 'Cibinong', 'Cirebon', 'Kuningan', 'Indramayu'],
            ['Semarang', 'Kendal', 'Ungaran', 'Yogyakarta', 'Sleman', 'Bantul', 'Surakarta', 'Sukoharjo', 'Klaten'],
            ['Surabaya', 'Sidoarjo', 'Gresik', 'Malang', 'Batu', 'Pasuruan', 'Kediri', 'Blitar', 'Tulungagung'],
        ];
        foreach ($regions as $ri => [$rc, $rn]) {
            $regionId = DB::table('regions')->insertGetId(['code' => $rc, 'name' => $rn, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($areaNames[$ri] as $ai => $an) {
                $areaCode = sprintf('AR-%02d-%02d', $ri + 1, $ai + 1);
                $areaId = DB::table('areas')->insertGetId(['region_id' => $regionId, 'code' => $areaCode, 'name' => $an, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                for ($s = 1; $s <= 5; $s++) {
                    $city = $cities[$ri][$ai * 3 + ($s - 1) % 3];
                    $n = $ai * 5 + $s;
                    DB::table('stores')->insert([
                        'area_id' => $areaId,
                        'code' => sprintf('ST-%d%02d', $ri + 1, $n),
                        'name' => 'SRN '.$city.' '.['Utama', 'Timur', 'Barat', 'Raya', 'Plaza'][$s - 1],
                        'city' => $city,
                        'format' => $s === 1 ? 'besar' : ($s === 5 ? 'express' : 'reguler'),
                        'floor_area_m2' => $s === 1 ? 320 : ($s === 5 ? 90 : 180 + mt_rand(0, 60)),
                        'opened_at' => Carbon::create(2015 + mt_rand(0, 9), mt_rand(1, 12), 1)->toDateString(),
                        'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
        foreach ([['DEP-OPS', 'Operasional Toko'], ['DEP-KAS', 'Kasir'], ['DEP-GDG', 'Gudang & Penerimaan'], ['DEP-ADM', 'Administrasi'], ['DEP-KEU', 'Keuangan'], ['DEP-SDM', 'SDM']] as [$c, $n]) {
            DB::table('departments')->insert(['code' => $c, 'name' => $n, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function products($now): void
    {
        $cats = [
            'CAT-01' => ['Makanan Ringan', [['Keripik Kentang 68g', 12500], ['Biskuit Cokelat 120g', 9800], ['Wafer Vanila 150g', 11200], ['Kacang Atom 250g', 14500], ['Roti Tawar Kupas', 16500], ['Mi Instan Goreng', 3500], ['Mi Instan Kuah Ayam', 3300]]],
            'CAT-02' => ['Minuman', [['Air Mineral 600ml', 4000], ['Teh Botol 450ml', 5500], ['Kopi Susu Kaleng 240ml', 8500], ['Susu UHT Cokelat 1L', 19500], ['Minuman Isotonik 500ml', 7500], ['Jus Jeruk 1L', 22000]]],
            'CAT-03' => ['Kebutuhan Pokok', [['Beras Premium 5kg', 78000], ['Minyak Goreng 2L', 38500], ['Gula Pasir 1kg', 17500], ['Telur Ayam 10 butir', 29500], ['Tepung Terigu 1kg', 13500], ['Kecap Manis 520ml', 24500], ['Garam Halus 500g', 6000]]],
            'CAT-04' => ['Perawatan Diri', [['Sabun Mandi Cair 450ml', 27500], ['Sampo 170ml', 23500], ['Pasta Gigi 190g', 14800], ['Deodoran Roll 50ml', 21000], ['Tisu Wajah 250 lbr', 18500], ['Pembalut 20 pcs', 16500]]],
            'CAT-05' => ['Kebutuhan Rumah Tangga', [['Deterjen Bubuk 1.8kg', 42500], ['Sabun Cuci Piring 780ml', 15500], ['Pewangi Pakaian 900ml', 19800], ['Pembersih Lantai 800ml', 17200], ['Kantong Sampah 30 pcs', 12500], ['Baterai AA isi 2', 15000]]],
            'CAT-06' => ['Produk Segar & Beku', [['Nugget Ayam 500g', 42000], ['Sosis Sapi 375g', 36500], ['Es Krim Cup 100ml', 9500], ['Yoghurt 250ml', 14500], ['Buah Pisang 1 sisir', 24000], ['Roti Isi Cokelat', 8500], ['Daging Ayam Fillet 500g', 39500], ['Bakso Sapi 500g', 44500]]],
        ];
        $i = 1;
        foreach ($cats as $code => [$name, $items]) {
            $cid = DB::table('product_categories')->insertGetId(['code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($items as [$pn, $price]) {
                $min = mt_rand(8, 20);
                DB::table('products')->insert([
                    'sku' => sprintf('PRD-%03d', $i++), 'name' => $pn, 'category_id' => $cid, 'unit' => 'pcs',
                    'unit_price' => $price, 'min_stock' => $min, 'max_stock' => $min * mt_rand(8, 12),
                    'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    private function users($now): void
    {
        $pw = Hash::make('password');
        $region = DB::table('regions')->where('code', 'REG-01')->value('id');
        $area = DB::table('areas')->where('code', 'AR-01-01')->value('id');
        $store = DB::table('stores')->where('code', 'ST-101')->value('id');
        $users = [
            ['Sari Wulandari', 'superadmin@eoip.test', 'super_admin', null, null, null],
            ['Dimas Prakoso', 'it@eoip.test', 'it_admin', null, null, null],
            ['Hendra Gunawan', 'director@eoip.test', 'director', null, null, null],
            ['Rina Kartika', 'regional@eoip.test', 'regional_manager', $region, null, null],
            ['Budi Santoso', 'area@eoip.test', 'area_manager', $region, $area, null],
            ['Nadia Putri', 'mt@eoip.test', 'management_trainee', null, null, null],
            ['Fajar Nugroho', 'finance@eoip.test', 'finance_officer', null, null, null],
            ['Maya Lestari', 'hr@eoip.test', 'hr_officer', null, null, null],
            ['Agus Setiawan', 'ops@eoip.test', 'operations_officer', null, null, null],
            ['Tono Wijaya', 'store@eoip.test', 'store_manager', $region, $area, $store],
            ['Lina Marlina', 'auditor@eoip.test', 'auditor', null, null, null],
        ];
        foreach ($users as [$n, $e, $r, $rg, $ar, $st]) {
            DB::table('users')->insert(['name' => $n, 'email' => $e, 'password' => $pw, 'role' => $r, 'region_id' => $rg, 'area_id' => $ar, 'store_id' => $st, 'email_verified_at' => $now, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Area Manager & Regional Manager untuk setiap unit lain (penerima notifikasi workflow).
        $first = ['Yusuf', 'Dewi', 'Rizky', 'Indah', 'Andi', 'Ratna', 'Bayu', 'Wulan', 'Eko', 'Fitri', 'Galih', 'Sinta'];
        $last = ['Hidayat', 'Saputra', 'Permata', 'Kusuma', 'Pratama', 'Anggraini', 'Firmansyah', 'Rahmawati'];
        $k = 0;
        foreach (DB::table('areas')->where('code', '!=', 'AR-01-01')->get() as $a) {
            DB::table('users')->insert(['name' => $first[$k % 12].' '.$last[$k % 8], 'email' => strtolower(str_replace('-', '', $a->code)).'@eoip.test', 'password' => $pw, 'role' => 'area_manager', 'region_id' => $a->region_id, 'area_id' => $a->id, 'email_verified_at' => $now, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $k++;
        }
        foreach (DB::table('regions')->where('code', '!=', 'REG-01')->get() as $r) {
            DB::table('users')->insert(['name' => $first[$k % 12].' '.$last[($k + 3) % 8], 'email' => strtolower(str_replace('-', '', $r->code)).'@eoip.test', 'password' => $pw, 'role' => 'regional_manager', 'region_id' => $r->id, 'email_verified_at' => $now, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $k++;
        }
    }

    private function employees($now): void
    {
        $first = ['Ahmad', 'Siti', 'Rudi', 'Ayu', 'Dedi', 'Nur', 'Joko', 'Lia', 'Hadi', 'Tika', 'Iwan', 'Rani', 'Bambang', 'Vina', 'Arif', 'Desi', 'Yoga', 'Mega', 'Rahmat', 'Putri', 'Wahyu', 'Novi', 'Kevin', 'Sari', 'Teguh', 'Eka', 'Fikri', 'Dian', 'Gilang', 'Intan'];
        $last = ['Saputra', 'Lestari', 'Hidayat', 'Wibowo', 'Purnama', 'Rahayu', 'Setiadi', 'Susanti', 'Kurniawan', 'Maharani', 'Nugraha', 'Utami', 'Syahputra', 'Handayani', 'Ramadhan'];
        $stores = DB::table('stores')->pluck('id')->all();
        $deps = DB::table('departments')->pluck('id', 'code');
        $plan = [['DEP-OPS', 'Pramuniaga'], ['DEP-KAS', 'Kasir'], ['DEP-GDG', 'Staf Gudang'], ['DEP-OPS', 'Kepala Toko'], ['DEP-KAS', 'Kasir'], ['DEP-OPS', 'Pramuniaga']];
        $rows = [];
        $n = 1;
        // 6 per toko (270) + 30 staf kantor area/regional
        foreach ($stores as $sid) {
            foreach ($plan as [$dep, $pos]) {
                $rows[] = $this->emp($n++, $first, $last, $sid, $deps[$dep], $pos, $now);
            }
        }
        $officePlan = [['DEP-ADM', 'Staf Administrasi Area'], ['DEP-KEU', 'Staf Keuangan'], ['DEP-SDM', 'Staf SDM']];
        for ($i = 0; $i < 30; $i++) {
            [$dep, $pos] = $officePlan[$i % 3];
            $rows[] = $this->emp($n++, $first, $last, $stores[($i * 3) % count($stores)], $deps[$dep], $pos, $now);
        }
        DB::table('employees')->insert($rows);
    }

    private function emp(int $n, array $first, array $last, int $sid, int $dep, string $pos, $now): array
    {
        return [
            'code' => sprintf('EMP-%05d', $n), 'name' => $first[mt_rand(0, count($first) - 1)].' '.$last[mt_rand(0, count($last) - 1)],
            'store_id' => $sid, 'department_id' => $dep, 'position' => $pos,
            'employment_type' => mt_rand(1, 10) > 7 ? 'kontrak' : 'tetap',
            'joined_at' => Carbon::create(2018 + mt_rand(0, 7), mt_rand(1, 12), mt_rand(1, 28))->toDateString(),
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ];
    }

    /** Profil performa toko: sebagian sengaja lemah supaya deteksi underperform punya kasus nyata. */
    private function storeProfiles(): array
    {
        $profiles = [];
        foreach (DB::table('stores')->get() as $s) {
            $base = match ($s->format) { 'besar' => 26_000_000, 'express' => 9_000_000, default => 15_500_000 };
            $profiles[$s->id] = [
                'base' => $base * (0.85 + mt_rand(0, 30) / 100),
                'trend' => (mt_rand(-8, 14)) / 100, // pertumbuhan tahunan
                'weak' => in_array(substr($s->code, -2), ['04', '09', '13'], true),
            ];
        }

        return $profiles;
    }

    private function sales($now): void
    {
        $profiles = $this->storeProfiles();
        cache()->put('seed.profiles', $profiles, 600);
        $cats = DB::table('product_categories')->orderBy('id')->pluck('id')->all();
        $share = [0.17, 0.19, 0.27, 0.13, 0.12, 0.12];
        $days = $this->start->diffInDays($this->end) + 1;
        $buffer = [];
        DB::beginTransaction();
        for ($d = 0; $d < $days; $d++) {
            $date = $this->start->copy()->addDays($d);
            $dow = $date->dayOfWeekIso;
            $season = 1 + ($dow >= 6 ? 0.18 : 0) + ($date->day >= 25 || $date->day <= 3 ? 0.08 : 0)
                + ($date->month === 12 ? 0.12 : 0) + (in_array($date->format('Y-m'), ['2026-03'], true) ? 0.2 : 0);
            $progress = $d / $days;
            foreach ($profiles as $sid => $p) {
                $level = $p['base'] * (1 + $p['trend'] * $progress) * $season * ($p['weak'] && $progress > 0.6 ? 0.78 : 1);
                foreach ($cats as $ci => $cid) {
                    $amt = $level * $share[$ci] * (0.88 + mt_rand(0, 24) / 100);
                    $buffer[] = ['store_id' => $sid, 'sales_date' => $date->toDateString(), 'category_id' => $cid, 'sales_amount' => round($amt, -2), 'transactions' => (int) round($amt / mt_rand(42000, 68000)), 'created_at' => $now, 'updated_at' => $now];
                }
            }
            if (count($buffer) >= 2000) {
                DB::table('sales_daily')->insert($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table('sales_daily')->insert($buffer);
        }
        DB::commit();
    }

    private function targets($now): void
    {
        $profiles = cache()->get('seed.profiles');
        $rows = [];
        $m = $this->start->copy()->startOfMonth();
        while ($m <= $this->end) {
            foreach ($profiles as $sid => $p) {
                $actual = DB::table('sales_daily')->where('store_id', $sid)->whereBetween('sales_date', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])->sum('sales_amount');
                $daysInMonth = $m->daysInMonth;
                $daysWithData = DB::table('sales_daily')->where('store_id', $sid)->whereBetween('sales_date', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])->distinct()->count('sales_date');
                $projected = $daysWithData ? $actual / $daysWithData * $daysInMonth : $p['base'] * $daysInMonth;
                $recent = $m->gte($this->end->copy()->startOfMonth()->subMonths(2));
                $target = $projected * ($p['weak'] ? ($recent ? 1.26 + mt_rand(0, 140) / 1000 : 1.04 + mt_rand(0, 60) / 1000) : (0.93 + mt_rand(0, 130) / 1000));
                $rows[] = ['store_id' => $sid, 'period' => $m->format('Y-m'), 'target_amount' => round($target, -5), 'created_at' => $now, 'updated_at' => $now];
            }
            $m->addMonth();
        }
        foreach (array_chunk($rows, 500) as $c) {
            DB::table('sales_targets')->insert($c);
        }
    }

    private function inventory($now): void
    {
        $products = DB::table('products')->get();
        $stores = DB::table('stores')->pluck('id')->all();
        $rows = [];
        $state = [];
        for ($w = 3; $w >= 0; $w--) {
            $date = $this->end->copy()->subWeeks($w)->toDateString();
            foreach ($stores as $sid) {
                foreach ($products as $p) {
                    $key = $sid.'-'.$p->id;
                    $slow = ($p->id + $sid) % 11 === 0;
                    if (! isset($state[$key])) {
                        $state[$key] = mt_rand($p->min_stock, (int) ($p->max_stock * 0.8));
                    }
                    $out = $slow ? 0 : mt_rand((int) ($p->min_stock * 0.5), $p->min_stock * 3);
                    $in = $slow ? 0 : ($state[$key] - $out < $p->min_stock * 1.5 ? mt_rand($p->min_stock * 2, $p->min_stock * 4) : 0);
                    $qty = max(0, $state[$key] - $out + $in);
                    // kasus khusus minggu terakhir: stok rendah, overstock, selisih fisik
                    $physical = null;
                    if ($w === 0) {
                        $r = ($p->id * 7 + $sid * 3) % 29;
                        if ($r === 0) {
                            $qty = mt_rand(0, max(0, $p->min_stock - 3));
                        } elseif ($r === 1) {
                            $qty = (int) ($p->max_stock * 1.4);
                        }
                        $physical = $r === 2 ? max(0, $qty - mt_rand(3, 9)) : $qty;
                    }
                    $state[$key] = $qty;
                    $rows[] = ['store_id' => $sid, 'product_id' => $p->id, 'snapshot_date' => $date, 'system_qty' => $qty, 'physical_qty' => $physical, 'qty_in' => $in, 'qty_out' => $out, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }
        DB::beginTransaction();
        foreach (array_chunk($rows, 1000) as $c) {
            DB::table('inventory_snapshots')->insert($c);
        }
        DB::commit();
    }

    private function attendance($now): void
    {
        $emps = DB::table('employees')->select('id', 'store_id')->get();
        $days = $this->start->diffInDays($this->end) + 1;
        $buffer = [];
        DB::beginTransaction();
        foreach ($emps as $e) {
            $discipline = mt_rand(0, 100);
            for ($d = 0; $d < $days; $d++) {
                $date = $this->start->copy()->addDays($d);
                if (($d + $e->id) % 7 === 0) {
                    continue; // hari libur bergilir
                }
                $r = mt_rand(1, 1000);
                $lateP = $discipline > 85 ? 140 : 45;
                [$status, $late] = match (true) {
                    $r <= 12 => ['sakit', 0],
                    $r <= 22 => ['izin', 0],
                    $r <= 28 => ['cuti', 0],
                    $r <= ($discipline > 90 ? 45 : 32) => ['alpa', 0],
                    $r <= 32 + $lateP => ['terlambat', mt_rand(5, 55)],
                    default => ['hadir', 0],
                };
                $in = in_array($status, ['hadir', 'terlambat'], true) ? sprintf('%02d:%02d:00', 7 + intdiv($late, 60), ($late % 60)) : null;
                $buffer[] = ['employee_id' => $e->id, 'store_id' => $e->store_id, 'work_date' => $date->toDateString(), 'status' => $status, 'check_in' => $in, 'check_out' => $in ? '16:00:00' : null, 'late_minutes' => $late, 'created_at' => $now, 'updated_at' => $now];
                if (count($buffer) >= 2000) {
                    DB::table('attendances')->insert($buffer);
                    $buffer = [];
                }
            }
        }
        if ($buffer) {
            DB::table('attendances')->insert($buffer);
        }
        DB::commit();
    }

    private function operations($now): void
    {
        $stores = DB::table('stores')->pluck('id')->all();
        $cats = [
            'kebersihan' => ['Area gudang belum dibersihkan sesuai jadwal', 'Toilet karyawan tidak memenuhi standar', 'Rak display berdebu'],
            'stok' => ['Produk kedaluwarsa masih di rak', 'Selisih stok fisik dan sistem pada kategori minuman', 'Penerimaan barang tidak dicatat di hari yang sama'],
            'kas' => ['Selisih kas akhir shift', 'Setoran bank terlambat 1 hari', 'Brankas tidak terkunci saat jam operasional'],
            'keamanan' => ['APAR melewati tanggal inspeksi', 'CCTV area kasir tidak merekam', 'Pintu darurat terhalang barang'],
            'pelayanan' => ['Antrean kasir melebihi standar 5 menit', 'Seragam karyawan tidak lengkap', 'Salam pelanggan tidak dilakukan'],
            'display' => ['Label harga tidak sesuai sistem', 'Planogram promo tidak dipasang', 'Produk tidak di-facing'],
        ];
        $prio = ['rendah', 'sedang', 'sedang', 'tinggi', 'tinggi', 'kritis'];
        $pics = ['Kepala Toko', 'Asisten Kepala Toko', 'Staf Gudang', 'Supervisor Kasir'];
        $n = 1;
        for ($i = 0; $i < 220; $i++) {
            $cat = array_keys($cats)[mt_rand(0, 5)];
            $audit = $this->start->copy()->addDays(mt_rand(0, $this->start->diffInDays($this->end)));
            $p = $prio[mt_rand(0, 5)];
            $due = $audit->copy()->addDays(match ($p) { 'kritis' => 3, 'tinggi' => 7, 'sedang' => 14, default => 30 });
            $age = $audit->diffInDays($this->end);
            $resolved = $age > 20 ? mt_rand(1, 100) <= 88 : ($age > 7 ? mt_rand(1, 100) <= 45 : false);
            $status = $resolved ? (mt_rand(0, 3) ? 'closed' : 'resolved') : ($due->lt($this->end) ? 'open' : (mt_rand(0, 1) ? 'in_progress' : 'open'));
            $resolvedAt = $resolved ? $audit->copy()->addDays(mt_rand(1, max(1, min($age, 25))))->toDateString() : null;
            $id = DB::table('audit_findings')->insertGetId([
                'code' => sprintf('FND-%s-%04d', $audit->format('ym'), $n++), 'store_id' => $stores[mt_rand(0, count($stores) - 1)],
                'audit_date' => $audit->toDateString(), 'category' => $cat, 'priority' => $p,
                'description' => $cats[$cat][mt_rand(0, 2)], 'pic_name' => $pics[mt_rand(0, 3)],
                'due_date' => $due->toDateString(), 'status' => $status, 'resolved_at' => $resolvedAt,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('corrective_actions')->insert(['audit_finding_id' => $id, 'action' => 'Temuan dicatat saat audit rutin', 'status_from' => null, 'status_to' => 'open', 'created_at' => $audit, 'updated_at' => $audit]);
            if ($resolved) {
                DB::table('corrective_actions')->insert(['audit_finding_id' => $id, 'action' => 'Perbaikan selesai dan diverifikasi kepala toko', 'status_from' => 'in_progress', 'status_to' => $status, 'created_at' => $resolvedAt, 'updated_at' => $resolvedAt]);
            }
        }
        $rows = [];
        for ($d = 0; $d < 30; $d++) {
            $date = $this->end->copy()->subDays($d)->toDateString();
            foreach ($stores as $sid) {
                $rows[] = ['store_id' => $sid, 'check_date' => $date, 'items_total' => 20, 'items_passed' => max(10, 20 - mt_rand(0, ($sid % 9 === 0) ? 7 : 3)), 'checked_by' => 'Kepala Toko', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 500) as $c) {
            DB::table('store_checklists')->insert($c);
        }
    }

    private function platform($now): void
    {
        $owner = fn ($email) => DB::table('users')->where('email', $email)->value('id');
        $sources = [
            ['SRC-XLS-SALES', 'Rekap penjualan harian toko (Excel)', 'excel', 'sales', 'finance_officer', 'finance@eoip.test', 'Rekap penjualan per kategori yang dikirim toko setiap pagi', 'Monitoring penjualan & pencapaian target', null, false],
            ['SRC-XLS-TARGET', 'Target bulanan toko (Excel)', 'excel', 'targets', 'finance_officer', 'finance@eoip.test', 'Target penjualan bulanan dari Finance', 'Target vs realisasi', null, false],
            ['SRC-XLS-STOCK', 'Laporan stok mingguan (Excel)', 'excel', 'inventory', 'operations_officer', 'ops@eoip.test', 'Stok sistem & fisik per SKU per toko', 'Inventory intelligence', null, false],
            ['SRC-CSV-ATT', 'Ekspor mesin absensi (CSV)', 'csv', 'attendance', 'hr_officer', 'hr@eoip.test', 'Ekspor harian mesin fingerprint', 'Monitoring kehadiran', null, false],
            ['SRC-XLS-AUDIT', 'Temuan audit operasional (Excel)', 'excel', 'audit', 'operations_officer', 'ops@eoip.test', 'Hasil audit toko oleh tim operasional', 'Kontrol operasional', null, false],
            ['SRC-API-POS', 'POS Gateway — penjualan harian', 'rest_api', 'sales', 'it_admin', 'it@eoip.test', 'Connector REST ke gateway POS. SIMULASI: memanggil mock API internal /api/mock/pos/daily-sales', 'Sinkronisasi otomatis penjualan', 'daily', true],
            ['SRC-DB-HRIS', 'HRIS database adapter', 'database', 'attendance', 'it_admin', 'it@eoip.test', 'Adapter database eksternal (belum dikonfigurasi). Kerangka adapter tersedia di App\\Integration\\Adapters\\DatabaseAdapter', 'Sinkronisasi absensi', null, true],
            ['SRC-MANUAL', 'Input manual', 'manual', 'audit', 'operations_officer', 'ops@eoip.test', 'Entri manual melalui form', 'Data yang tidak memiliki sistem sumber', null, false],
        ];
        foreach ($sources as [$code, $name, $type, $ds, $role, $email, $desc, $purpose, $schedule, $sim]) {
            DB::table('data_sources')->insert([
                'code' => $code, 'name' => $name, 'type' => $type, 'dataset' => $ds, 'owner_role' => $role, 'owner_user_id' => $owner($email),
                'description' => $desc, 'purpose' => $purpose, 'schedule' => $schedule, 'is_simulated' => $sim, 'is_active' => $code !== 'SRC-DB-HRIS',
                'config' => json_encode($type === 'rest_api' ? ['endpoint' => '/api/mock/pos/daily-sales', 'method' => 'GET', 'auth' => 'none (simulasi)'] : ($type === 'database' ? ['driver' => 'mysql', 'host' => null, 'table' => 'attendance_log'] : [])),
                'retention_days' => 730, 'last_status' => $type === 'database' ? 'not_configured' : null, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $wf = [
            ['WF-01', 'Hitung ulang pencapaian target setelah impor penjualan', 'Setelah impor penjualan di-commit, hitung pencapaian bulan berjalan per toko pada batch tersebut. Toko di bawah ambang memicu notifikasi ke Area Manager.', 'import.committed', ['dataset' => 'sales', 'threshold' => 80], 'recalculate_achievement_notify', ['notify_roles' => ['area_manager']]],
            ['WF-02', 'Notifikasi target bulanan tidak tercapai (harian)', 'Setiap hari cek pencapaian bulan berjalan seluruh toko.', 'schedule.daily', ['threshold' => 80], 'recalculate_achievement_notify', ['notify_roles' => ['area_manager']]],
            ['WF-03', 'Baris duplikat masuk daftar review', 'Jika impor menemukan baris duplikat, beri tahu pengunggah dan Operations untuk review.', 'import.committed', ['min_duplicates' => 1], 'duplicate_review_notify', []],
            ['WF-04', 'Alert stok di bawah minimum', 'Setelah impor stok atau setiap hari, buat operational alert untuk SKU di bawah stok minimum.', 'import.committed', ['dataset' => 'inventory'], 'low_stock_alert', ['notify_roles' => ['store_manager', 'area_manager']]],
            ['WF-05', 'Tandai corrective action yang terlambat', 'Setiap hari ubah temuan yang lewat deadline menjadi overdue dan beri tahu Area Manager.', 'schedule.daily', [], 'mark_overdue_actions', ['notify_roles' => ['area_manager']]],
            ['WF-06', 'Laporan performa akhir bulan', 'Setiap tanggal 1, buat laporan manajemen bulanan untuk bulan sebelumnya dan ajukan ke approval Director.', 'schedule.monthly', [], 'generate_monthly_report', ['format' => 'xlsx']],
        ];
        foreach ($wf as [$code, $name, $desc, $trigger, $cond, $action, $params]) {
            DB::table('workflows')->insert(['code' => $code, 'name' => $name, 'description' => $desc, 'trigger' => $trigger, 'conditions' => json_encode($cond), 'action' => $action, 'action_params' => json_encode($params), 'is_enabled' => true, 'max_retries' => 3, 'created_by' => $owner('it@eoip.test'), 'created_at' => $now, 'updated_at' => $now]);
        }

        $kpis = [
            ['SALES_TOTAL', 'Total penjualan', 'SUM(sales_daily.sales_amount) pada periode', 'Rp', 'sales_daily', null, null, 'finance_officer'],
            ['TARGET_ACH', 'Pencapaian target', 'Penjualan bulan / target bulan × 100 (target prorata hari untuk bulan berjalan)', '%', 'sales_daily, sales_targets', 100, 80, 'finance_officer'],
            ['SALES_GROWTH', 'Pertumbuhan penjualan', '(Periode ini − periode sebelumnya dengan panjang sama) / periode sebelumnya × 100', '%', 'sales_daily', 0, -5, 'finance_officer'],
            ['ATTENDANCE_RATE', 'Tingkat kehadiran', '(hadir + terlambat) / seluruh catatan jadwal kerja × 100', '%', 'attendances', 95, 90, 'hr_officer'],
            ['LATE_RATE', 'Tingkat keterlambatan', 'terlambat / (hadir + terlambat) × 100', '%', 'attendances', 5, 10, 'hr_officer'],
            ['OPEN_FINDINGS', 'Temuan terbuka', 'COUNT(audit_findings) status open/in_progress/overdue', 'temuan', 'audit_findings', null, null, 'operations_officer'],
            ['LOW_STOCK', 'SKU stok rendah', 'COUNT snapshot terakhir dengan system_qty < products.min_stock', 'SKU', 'inventory_snapshots, products', null, null, 'operations_officer'],
            ['CHECKLIST_COMPLIANCE', 'Kepatuhan checklist', 'SUM(items_passed) / SUM(items_total) × 100', '%', 'store_checklists', 95, 85, 'operations_officer'],
        ];
        foreach ($kpis as [$c, $n, $f, $u, $s, $g, $r, $o]) {
            DB::table('kpi_definitions')->insert(['code' => $c, 'name' => $n, 'formula' => $f, 'unit' => $u, 'source_table' => $s, 'green_threshold' => $g, 'red_threshold' => $r, 'owner_role' => $o, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ([['in_app', true, true], ['email', false, false], ['whatsapp', false, false]] as [$ch, $conf, $en]) {
            DB::table('notification_channels')->insert(['channel' => $ch, 'is_configured' => $conf, 'is_enabled' => $en, 'config' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([
            ['achievement_threshold', '80', 'Ambang pencapaian target (%) untuk notifikasi'],
            ['data_retention_days', '730', 'Retensi default data staging impor (hari)'],
            ['staging_retention_days', '90', 'Baris staging yang sudah di-commit dihapus setelah N hari'],
            ['max_import_rows', '20000', 'Batas baris per impor'],
        ] as [$k, $v, $d]) {
            DB::table('system_settings')->insert(['key' => $k, 'value' => $v, 'description' => $d, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('mapping_templates')->insert([
            'name' => 'Format standar penjualan EOIP', 'dataset' => 'sales',
            'header_signature' => hash('sha256', 'kode toko|tanggal|kategori|penjualan|jumlah transaksi'),
            'source_headers' => json_encode(['Kode Toko', 'Tanggal', 'Kategori', 'Penjualan', 'Jumlah Transaksi']),
            'mapping' => json_encode(['store_code' => 'Kode Toko', 'sales_date' => 'Tanggal', 'category_code' => 'Kategori', 'sales_amount' => 'Penjualan', 'transactions' => 'Jumlah Transaksi']),
            'created_by' => $owner('it@eoip.test'), 'times_used' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
