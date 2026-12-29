<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;

class InventoryDataset extends Dataset
{
    public function key(): string { return 'inventory'; }

    public function label(): string { return 'Snapshot stok'; }

    public function table(): string { return 'inventory_snapshots'; }

    public function fields(): array
    {
        return [
            'store_code' => ['label' => 'Kode toko', 'type' => 'code', 'required' => true, 'aliases' => ['kode toko', 'store id', 'store code', 'toko', 'outlet']],
            'sku' => ['label' => 'SKU', 'type' => 'code', 'required' => true, 'aliases' => ['sku', 'kode produk', 'product code', 'plu', 'kode barang', 'item code']],
            'snapshot_date' => ['label' => 'Tanggal stok', 'type' => 'date', 'required' => true, 'aliases' => ['tanggal', 'tanggal stok', 'date', 'snapshot date', 'tgl', 'stock date']],
            'system_qty' => ['label' => 'Stok sistem', 'type' => 'integer', 'required' => true, 'aliases' => ['stok sistem', 'system qty', 'stok', 'qty', 'stock', 'saldo akhir', 'on hand']],
            'physical_qty' => ['label' => 'Stok fisik', 'type' => 'integer', 'required' => false, 'aliases' => ['stok fisik', 'physical qty', 'hasil hitung', 'fisik', 'counted qty']],
            'qty_in' => ['label' => 'Barang masuk', 'type' => 'integer', 'required' => false, 'aliases' => ['masuk', 'qty in', 'penerimaan', 'barang masuk', 'received']],
            'qty_out' => ['label' => 'Barang keluar', 'type' => 'integer', 'required' => false, 'aliases' => ['keluar', 'qty out', 'terjual', 'barang keluar', 'sold']],
        ];
    }

    public function normalize(array $m): array
    {
        $err = [];
        $data = [];
        if (($s = $this->req($m, 'store_code', $err)) !== null) {
            $data['store_id'] = $this->lookup('stores')[mb_strtoupper($s)] ?? null;
            if (! $data['store_id']) $err[] = "Kode toko '$s' tidak terdaftar di master data";
        }
        if (($sku = $this->req($m, 'sku', $err)) !== null) {
            $data['product_id'] = $this->lookup('products', 'sku')[mb_strtoupper($sku)] ?? null;
            if (! $data['product_id']) $err[] = "SKU '$sku' tidak terdaftar";
        }
        if (($d = $this->req($m, 'snapshot_date', $err)) !== null) {
            $data['snapshot_date'] = self::parseDate($d);
            if (! $data['snapshot_date']) $err[] = "Tanggal '$d' tidak valid";
        }
        foreach (['system_qty' => true, 'physical_qty' => false, 'qty_in' => false, 'qty_out' => false] as $f => $required) {
            $raw = trim((string) ($m[$f] ?? ''));
            if ($raw === '') {
                if ($required) $err[] = $this->fields()[$f]['label'].' wajib diisi';
                $data[$f] = $f === 'physical_qty' ? null : 0;
                continue;
            }
            $n = self::parseNumber($raw);
            if ($n === null || $n < 0 || floor($n) != $n) {
                $err[] = $this->fields()[$f]['label']." '$raw' harus bilangan bulat ≥ 0";
                $data[$f] = null;
            } else {
                $data[$f] = (int) $n;
            }
        }

        return [$data, $err];
    }

    public function businessKey(array $d): string { return $d['store_id'].'|'.$d['product_id'].'|'.$d['snapshot_date']; }

    public function commit(array $rows, ImportBatch $batch): array
    {
        return $this->upsert($rows, ['store_id', 'product_id', 'snapshot_date'], ['system_qty', 'physical_qty', 'qty_in', 'qty_out'], $batch);
    }
}
