<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;

class TargetDataset extends Dataset
{
    public function key(): string { return 'targets'; }

    public function label(): string { return 'Target bulanan toko'; }

    public function table(): string { return 'sales_targets'; }

    public function fields(): array
    {
        return [
            'store_code' => ['label' => 'Kode toko', 'type' => 'code', 'required' => true, 'aliases' => ['kode toko', 'store id', 'store code', 'toko', 'outlet']],
            'period' => ['label' => 'Periode (YYYY-MM)', 'type' => 'period', 'required' => true, 'aliases' => ['periode', 'period', 'bulan', 'month']],
            'target_amount' => ['label' => 'Target penjualan', 'type' => 'number', 'required' => true, 'aliases' => ['target', 'target penjualan', 'sales target', 'target amount', 'target omzet']],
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
        if (($p = $this->req($m, 'period', $err)) !== null) {
            $period = null;
            if (preg_match('/^(\d{4})[-\/](\d{1,2})$/', $p, $x)) $period = sprintf('%04d-%02d', $x[1], $x[2]);
            elseif (preg_match('/^(\d{1,2})[-\/](\d{4})$/', $p, $x)) $period = sprintf('%04d-%02d', $x[2], $x[1]);
            elseif ($d = self::parseDate($p)) $period = substr($d, 0, 7);
            if (! $period || (int) substr($period, 5) < 1 || (int) substr($period, 5) > 12) $err[] = "Periode '$p' tidak valid (gunakan YYYY-MM)";
            $data['period'] = $period;
        }
        if (($a = $this->req($m, 'target_amount', $err)) !== null) {
            $data['target_amount'] = self::parseNumber($a);
            if ($data['target_amount'] === null || $data['target_amount'] <= 0) $err[] = "Target '$a' harus angka positif";
        }

        return [$data, $err];
    }

    public function businessKey(array $d): string { return $d['store_id'].'|'.$d['period']; }

    public function commit(array $rows, ImportBatch $batch): array
    {
        return $this->upsert($rows, ['store_id', 'period'], ['target_amount'], $batch);
    }
}
