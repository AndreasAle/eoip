<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;

class AttendanceDataset extends Dataset
{
    private const STATUS = ['hadir' => 'hadir', 'present' => 'hadir', 'h' => 'hadir', 'terlambat' => 'terlambat', 'late' => 'terlambat', 't' => 'terlambat', 'izin' => 'izin', 'i' => 'izin', 'permission' => 'izin', 'sakit' => 'sakit', 's' => 'sakit', 'sick' => 'sakit', 'alpa' => 'alpa', 'a' => 'alpa', 'absent' => 'alpa', 'cuti' => 'cuti', 'c' => 'cuti', 'leave' => 'cuti'];

    public function key(): string { return 'attendance'; }

    public function label(): string { return 'Absensi karyawan'; }

    public function table(): string { return 'attendances'; }

    public function fields(): array
    {
        return [
            'employee_code' => ['label' => 'NIK karyawan', 'type' => 'code', 'required' => true, 'aliases' => ['nik', 'kode karyawan', 'employee id', 'employee code', 'id karyawan', 'emp id']],
            'work_date' => ['label' => 'Tanggal', 'type' => 'date', 'required' => true, 'aliases' => ['tanggal', 'date', 'work date', 'tgl', 'tanggal kerja']],
            'status' => ['label' => 'Status', 'type' => 'enum', 'required' => true, 'aliases' => ['status', 'keterangan', 'attendance status', 'ket']],
            'check_in' => ['label' => 'Jam masuk', 'type' => 'time', 'required' => false, 'aliases' => ['jam masuk', 'check in', 'masuk', 'clock in', 'in']],
            'check_out' => ['label' => 'Jam pulang', 'type' => 'time', 'required' => false, 'aliases' => ['jam pulang', 'check out', 'pulang', 'clock out', 'out']],
        ];
    }

    private function time(mixed $v): ?string
    {
        if (is_numeric($v) && $v >= 0 && $v < 1) { // pecahan hari Excel
            $m = (int) round($v * 1440);

            return sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        }

        return preg_match('/^(\d{1,2})[:.](\d{2})(?::(\d{2}))?$/', trim((string) $v), $x) && $x[1] < 24 && $x[2] < 60 ? sprintf('%02d:%02d:00', $x[1], $x[2]) : null;
    }

    public function normalize(array $m): array
    {
        $err = [];
        $data = [];
        if (($e = $this->req($m, 'employee_code', $err)) !== null) {
            $emp = $this->lookups['emp'] ??= \DB::table('employees')->get(['id', 'code', 'store_id'])->keyBy(fn ($r) => mb_strtoupper($r->code))->all();
            $row = $emp[mb_strtoupper($e)] ?? null;
            $data['employee_id'] = $row?->id;
            $data['store_id'] = $row?->store_id;
            if (! $row) $err[] = "NIK '$e' tidak terdaftar di master karyawan";
        }
        if (($d = $this->req($m, 'work_date', $err)) !== null) {
            $data['work_date'] = self::parseDate($d);
            if (! $data['work_date']) $err[] = "Tanggal '$d' tidak valid";
        }
        if (($s = $this->req($m, 'status', $err)) !== null) {
            $data['status'] = self::STATUS[mb_strtolower($s)] ?? null;
            if (! $data['status']) $err[] = "Status '$s' tidak dikenal (hadir/terlambat/izin/sakit/alpa/cuti)";
        }
        foreach (['check_in', 'check_out'] as $f) {
            $raw = $m[$f] ?? '';
            $data[$f] = $raw === '' || $raw === null ? null : $this->time($raw);
            if ($raw !== '' && $raw !== null && ! $data[$f]) $err[] = $this->fields()[$f]['label']." '$raw' tidak valid";
        }
        $data['late_minutes'] = 0;
        if (($data['status'] ?? null) === 'terlambat' && $data['check_in']) {
            [$h, $i] = explode(':', $data['check_in']);
            $data['late_minutes'] = max(0, ((int) $h * 60 + (int) $i) - 7 * 60);
        }
        if (in_array($data['status'] ?? null, ['hadir', 'terlambat'], true) && empty($data['check_in'])) {
            $err[] = 'Jam masuk wajib untuk status hadir/terlambat';
        }

        return [$data, $err];
    }

    public function businessKey(array $d): string { return $d['employee_id'].'|'.$d['work_date']; }

    public function commit(array $rows, ImportBatch $batch): array
    {
        return $this->upsert($rows, ['employee_id', 'work_date'], ['store_id', 'status', 'check_in', 'check_out', 'late_minutes'], $batch);
    }
}
