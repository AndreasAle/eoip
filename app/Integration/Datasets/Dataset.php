<?php

namespace App\Integration\Datasets;

use App\Models\ImportBatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Definisi satu jenis data yang bisa diimpor: skema standar, alias kolom untuk
 * rekomendasi mapping, aturan validasi/normalisasi, business key, dan cara commit.
 */
abstract class Dataset
{
    public const REGISTRY = [
        'sales' => SalesDataset::class,
        'targets' => TargetDataset::class,
        'inventory' => InventoryDataset::class,
        'attendance' => AttendanceDataset::class,
        'audit' => AuditFindingDataset::class,
    ];

    protected array $lookups = [];

    public static function make(string $key): self
    {
        $class = self::REGISTRY[$key] ?? throw new \InvalidArgumentException("Dataset tidak dikenal: $key");

        return new $class;
    }

    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function table(): string;

    /** @return array<string, array{label:string,type:string,required:bool,aliases:array<string>}> */
    abstract public function fields(): array;

    /** Normalisasi satu baris yang sudah dipetakan. @return array{0: array, 1: array<string>} [data, errors] */
    abstract public function normalize(array $mapped): array;

    abstract public function businessKey(array $data): string;

    /** Commit baris valid secara idempoten. @return array{inserted:int, updated:int} */
    abstract public function commit(array $rows, ImportBatch $batch): array;

    /** Kolom toko pada data ternormalisasi (untuk pembatasan scope). */
    public function storeIdOf(array $data): ?int
    {
        return $data['store_id'] ?? null;
    }

    // ---------- helper validasi ----------

    protected function lookup(string $table, string $column = 'code'): array
    {
        return $this->lookups[$table.$column] ??= DB::table($table)->pluck('id', $column)->mapWithKeys(fn ($id, $k) => [mb_strtoupper(trim($k)) => $id])->all();
    }

    protected function req(array $m, string $f, array &$err): ?string
    {
        $v = isset($m[$f]) ? trim((string) $m[$f]) : '';
        if ($v === '') {
            $err[] = $this->fields()[$f]['label'].' wajib diisi';

            return null;
        }

        return $v;
    }

    public static function parseDate(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v) && $v > 20000 && $v < 80000) { // serial tanggal Excel
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        $v = trim((string) $v);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'm/d/Y', 'd.m.Y', 'Y-m-d H:i:s'] as $fmt) {
            $d = \DateTime::createFromFormat('!'.$fmt, $v);
            if ($d && $d->format($fmt) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public static function parseNumber(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);
        if ($s === '' || $s === '-') {
            return null;
        }
        // 1.250.000,50 (ID) atau 1,250,000.50 (EN)
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    protected function upsert(array $rows, array $uniqueBy, array $update, ImportBatch $batch): array
    {
        $now = now();
        $existing = 0;
        foreach (array_chunk($rows, 150) as $chunk) {
            $q = DB::table($this->table());
            $q->where(function ($w) use ($chunk, $uniqueBy) {
                foreach ($chunk as $r) {
                    $w->orWhere(fn ($x) => array_map(fn ($k) => $x->where($k, $r[$k]), $uniqueBy));
                }
            });
            $existing += $q->count();
            $payload = array_map(fn ($r) => $r + ['import_batch_id' => $batch->id, 'created_at' => $now, 'updated_at' => $now], $chunk);
            DB::table($this->table())->upsert($payload, $uniqueBy, [...$update, 'import_batch_id', 'updated_at']);
        }

        return ['inserted' => count($rows) - $existing, 'updated' => $existing];
    }

    public function describe(): array
    {
        return ['key' => $this->key(), 'label' => $this->label(), 'fields' => collect($this->fields())->map(fn ($f, $k) => ['key' => $k] + $f)->values()];
    }
}
