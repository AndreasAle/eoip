<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;

class AuditFindingDataset extends Dataset
{
    private const PRIORITY = ['rendah' => 'rendah', 'low' => 'rendah', 'sedang' => 'sedang', 'medium' => 'sedang', 'tinggi' => 'tinggi', 'high' => 'tinggi', 'kritis' => 'kritis', 'critical' => 'kritis'];

    private const CATEGORY = ['kebersihan', 'stok', 'kas', 'keamanan', 'pelayanan', 'display'];

    public function key(): string { return 'audit'; }

    public function label(): string { return 'Temuan audit operasional'; }

    public function table(): string { return 'audit_findings'; }

    public function fields(): array
    {
        return [
            'code' => ['label' => 'Nomor temuan', 'type' => 'code', 'required' => true, 'aliases' => ['nomor temuan', 'no temuan', 'finding id', 'kode temuan', 'id temuan', 'finding no']],
            'store_code' => ['label' => 'Kode toko', 'type' => 'code', 'required' => true, 'aliases' => ['kode toko', 'store id', 'store code', 'toko', 'outlet']],
            'audit_date' => ['label' => 'Tanggal audit', 'type' => 'date', 'required' => true, 'aliases' => ['tanggal audit', 'audit date', 'tanggal', 'tgl audit', 'date']],
            'category' => ['label' => 'Kategori', 'type' => 'enum', 'required' => true, 'aliases' => ['kategori', 'category', 'jenis temuan', 'area temuan']],
            'priority' => ['label' => 'Prioritas', 'type' => 'enum', 'required' => true, 'aliases' => ['prioritas', 'priority', 'tingkat', 'severity', 'risiko']],
            'description' => ['label' => 'Uraian temuan', 'type' => 'text', 'required' => true, 'aliases' => ['uraian', 'deskripsi', 'description', 'temuan', 'uraian temuan', 'finding']],
            'pic_name' => ['label' => 'Penanggung jawab', 'type' => 'text', 'required' => false, 'aliases' => ['pic', 'penanggung jawab', 'person in charge', 'pj']],
            'due_date' => ['label' => 'Batas waktu', 'type' => 'date', 'required' => true, 'aliases' => ['deadline', 'batas waktu', 'due date', 'target selesai', 'tenggat']],
        ];
    }

    public function normalize(array $m): array
    {
        $err = [];
        $data = [];
        $data['code'] = $this->req($m, 'code', $err);
        if (($s = $this->req($m, 'store_code', $err)) !== null) {
            $data['store_id'] = $this->lookup('stores')[mb_strtoupper($s)] ?? null;
            if (! $data['store_id']) $err[] = "Kode toko '$s' tidak terdaftar di master data";
        }
        foreach (['audit_date', 'due_date'] as $f) {
            if (($d = $this->req($m, $f, $err)) !== null) {
                $data[$f] = self::parseDate($d);
                if (! $data[$f]) $err[] = $this->fields()[$f]['label']." '$d' tidak valid";
            }
        }
        if (! empty($data['audit_date']) && ! empty($data['due_date']) && $data['due_date'] < $data['audit_date']) {
            $err[] = 'Batas waktu lebih awal dari tanggal audit';
        }
        if (($c = $this->req($m, 'category', $err)) !== null) {
            $data['category'] = in_array(mb_strtolower($c), self::CATEGORY, true) ? mb_strtolower($c) : null;
            if (! $data['category']) $err[] = "Kategori '$c' tidak dikenal (".implode('/', self::CATEGORY).')';
        }
        if (($p = $this->req($m, 'priority', $err)) !== null) {
            $data['priority'] = self::PRIORITY[mb_strtolower($p)] ?? null;
            if (! $data['priority']) $err[] = "Prioritas '$p' tidak dikenal";
        }
        $data['description'] = $this->req($m, 'description', $err);
        $data['pic_name'] = trim((string) ($m['pic_name'] ?? '')) ?: null;

        return [$data, $err];
    }

    public function businessKey(array $d): string { return mb_strtoupper((string) $d['code']); }

    public function commit(array $rows, ImportBatch $batch): array
    {
        $res = $this->upsert(array_map(fn ($r) => $r + ['status' => 'open'], $rows), ['code'], ['store_id', 'audit_date', 'category', 'priority', 'description', 'pic_name', 'due_date'], $batch);
        // riwayat awal untuk temuan baru
        $codes = array_column($rows, 'code');
        $ids = DB::table('audit_findings')->whereIn('code', $codes)->whereNotExists(fn ($q) => $q->from('corrective_actions')->whereColumn('audit_finding_id', 'audit_findings.id'))->pluck('id');
        foreach ($ids as $id) {
            DB::table('corrective_actions')->insert(['audit_finding_id' => $id, 'action' => 'Temuan diimpor dari batch '.$batch->code, 'status_to' => 'open', 'user_id' => $batch->user_id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $res;
    }
}
