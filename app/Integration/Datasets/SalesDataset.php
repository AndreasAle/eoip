<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;

class SalesDataset extends Dataset
{
    public function key(): string { return 'sales'; }

    public function label(): string { return 'Penjualan harian'; }

    public function table(): string { return 'sales_daily'; }

    public function fields(): array
    {
        return [
            'store_code' => ['label' => 'Kode toko', 'type' => 'code', 'required' => true, 'aliases' => ['kode toko', 'store id', 'store code', 'kd toko', 'toko', 'id toko', 'store', 'outlet', 'kode outlet', 'branch code']],
            'sales_date' => ['label' => 'Tanggal', 'type' => 'date', 'required' => true, 'aliases' => ['tanggal', 'transaction date', 'tgl', 'date', 'tanggal transaksi', 'sales date', 'tgl penjualan']],
            'category_code' => ['label' => 'Kode kategori', 'type' => 'code', 'required' => true, 'aliases' => ['kategori', 'category', 'kode kategori', 'category code', 'kat', 'dept']],
            'sales_amount' => ['label' => 'Nilai penjualan', 'type' => 'number', 'required' => true, 'aliases' => ['penjualan', 'revenue', 'sales', 'omzet', 'net sales', 'nilai penjualan', 'total penjualan', 'sales amount', 'amount']],
            'transactions' => ['label' => 'Jumlah transaksi', 'type' => 'integer', 'required' => false, 'aliases' => ['jumlah transaksi', 'transactions', 'trx', 'jml trx', 'struk', 'qty transaksi', 'transaction count']],
        ];
    }

    public function normalize(array $m): array
    {
        $err = [];
        $store = $this->req($m, 'store_code', $err);
        $date = $this->req($m, 'sales_date', $err);
        $cat = $this->req($m, 'category_code', $err);
        $amt = $this->req($m, 'sales_amount', $err);
        $data = [];
        if ($store !== null) {
            $data['store_id'] = $this->lookup('stores')[mb_strtoupper($store)] ?? null;
            if (! $data['store_id']) $err[] = "Kode toko '$store' tidak terdaftar di master data";
        }
        if ($date !== null) {
            $data['sales_date'] = self::parseDate($date);
            if (! $data['sales_date']) $err[] = "Tanggal '$date' tidak valid";
            elseif ($data['sales_date'] > now()->toDateString()) $err[] = 'Tanggal di masa depan';
        }
        if ($cat !== null) {
            $catId = $this->lookup('product_categories')[mb_strtoupper($cat)] ?? $this->lookup('product_categories', 'name')[mb_strtoupper($cat)] ?? null;
            $data['category_id'] = $catId;
            if (! $catId) $err[] = "Kategori '$cat' tidak terdaftar";
        }
        if ($amt !== null) {
            $data['sales_amount'] = self::parseNumber($amt);
            if ($data['sales_amount'] === null) $err[] = "Nilai penjualan '$amt' bukan angka";
            elseif ($data['sales_amount'] < 0) $err[] = 'Nilai penjualan negatif';
        }
        $trx = trim((string) ($m['transactions'] ?? ''));
        $data['transactions'] = 0;
        if ($trx !== '') {
            $n = self::parseNumber($trx);
            if ($n === null || $n < 0) $err[] = "Jumlah transaksi '$trx' tidak valid";
            else $data['transactions'] = (int) $n;
        }

        return [$data, $err];
    }

    public function businessKey(array $d): string
    {
        return $d['store_id'].'|'.$d['sales_date'].'|'.$d['category_id'];
    }

    public function commit(array $rows, ImportBatch $batch): array
    {
        return $this->upsert($rows, ['store_id', 'sales_date', 'category_id'], ['sales_amount', 'transactions'], $batch);
    }
}
