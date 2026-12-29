<?php

namespace App\Integration;

use App\Integration\Datasets\Dataset;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\MappingTemplate;
use App\Models\User;
use App\Support\Audit;
use App\Support\DataScope;
use App\Support\Notifier;
use App\Workflows\WorkflowEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

/**
 * Pipeline: upload (raw) -> pilih sheet -> preview -> mapping -> validasi ke staging
 * -> commit idempoten ke tabel operasional -> event workflow.
 */
class ImportService
{
    public function __construct(private WorkflowEngine $workflows) {}

    public function upload(UploadedFile $file, string $dataset, ?int $sourceId, User $user): ImportBatch
    {
        Dataset::make($dataset); // validasi dataset
        $hash = hash_file('sha256', $file->getRealPath());
        $path = $file->store('imports', 'local');
        $previous = ImportBatch::where('file_hash', $hash)->where('dataset', $dataset)->where('status', 'committed')->latest('id')->first();
        $ext = strtolower($file->getClientOriginalExtension());

        $batch = ImportBatch::create([
            'code' => 'IMP-'.now()->format('ymd-His').'-'.random_int(100, 999),
            'data_source_id' => $sourceId,
            'dataset' => $dataset,
            'source_type' => $ext === 'csv' ? 'csv' : 'excel',
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'file_hash' => $hash,
            'duplicate_of_batch_id' => $previous?->id,
            'status' => 'uploaded',
            'user_id' => $user->id,
        ]);
        try {
            $batch->sheets = $this->sheetNames($batch);
            $batch->sheet_name = $batch->sheets[0] ?? null;
            $batch->save();
        } catch (\Throwable $e) {
            $this->fail($batch, 'File tidak dapat dibaca: '.$e->getMessage());
        }
        Audit::log('import', 'upload', "Mengunggah {$batch->original_filename} untuk dataset {$dataset}", $batch, ['file_hash' => $hash, 'duplicate_of' => $previous?->code]);

        return $batch;
    }

    private function absolutePath(ImportBatch $batch): string
    {
        return Storage::disk('local')->path($batch->stored_path);
    }

    private function reader(ImportBatch $batch)
    {
        $reader = IOFactory::createReaderForFile($this->absolutePath($batch));
        if ($reader instanceof Csv) {
            $reader->setDelimiter($this->detectDelimiter($this->absolutePath($batch)));
        }
        $reader->setReadDataOnly(true);

        return $reader;
    }

    private function detectDelimiter(string $path): string
    {
        $line = (string) fgets(fopen($path, 'r'));
        $counts = array_map(fn ($d) => substr_count($line, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    public function sheetNames(ImportBatch $batch): array
    {
        $reader = $this->reader($batch);

        return method_exists($reader, 'listWorksheetNames') && ! ($reader instanceof Csv) ? $reader->listWorksheetNames($this->absolutePath($batch)) : ['CSV'];
    }

    /** @return array{headers: array<string>, rows: array<int, array<string, mixed>>} */
    public function read(ImportBatch $batch, ?int $limit = null): array
    {
        $reader = $this->reader($batch);
        if (! ($reader instanceof Csv) && $batch->sheet_name) {
            $reader->setLoadSheetsOnly([$batch->sheet_name]);
        }
        $sheet = $reader->load($this->absolutePath($batch))->getActiveSheet();
        $data = $sheet->toArray(null, true, false, false);
        // baris header = baris pertama yang terisi >= 2 sel
        $hi = 0;
        foreach ($data as $i => $r) {
            if (count(array_filter($r, fn ($v) => $v !== null && $v !== '')) >= 2) {
                $hi = $i;
                break;
            }
        }
        $headers = [];
        foreach ($data[$hi] ?? [] as $c => $h) {
            $h = trim((string) $h);
            if ($h !== '') {
                $headers[$c] = in_array($h, $headers, true) ? $h.' ('.($c + 1).')' : $h;
            }
        }
        $rows = [];
        $max = (int) config('eoip.import.max_rows');
        foreach (array_slice($data, $hi + 1, null, true) as $i => $r) {
            if (count(array_filter($r, fn ($v) => $v !== null && $v !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $c => $h) {
                $assoc[$h] = $r[$c] ?? null;
            }
            $rows[$i + 1] = $assoc; // nomor baris sesuai Excel
            if (($limit && count($rows) >= $limit) || count($rows) >= $max) {
                break;
            }
        }

        return ['headers' => array_values($headers), 'rows' => $rows];
    }

    public static function signature(array $headers): string
    {
        return hash('sha256', implode('|', array_map(fn ($h) => mb_strtolower(trim($h)), $headers)));
    }

    /** Rekomendasi mapping: template tersimpan (signature sama) > alias > kemiripan nama. */
    public function suggest(string $dataset, array $headers): array
    {
        $template = MappingTemplate::where('dataset', $dataset)->where('header_signature', self::signature($headers))->latest('times_used')->first();
        if ($template) {
            return ['mapping' => $template->mapping, 'template_id' => $template->id, 'template_name' => $template->name, 'confidence' => array_fill_keys(array_keys($template->mapping), 100)];
        }
        $norm = fn ($s) => preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(trim($s)));
        $mapping = [];
        $confidence = [];
        $used = [];
        foreach (Dataset::make($dataset)->fields() as $key => $f) {
            $best = null;
            $score = 0;
            foreach ($headers as $h) {
                if (in_array($h, $used, true)) {
                    continue;
                }
                $nh = $norm($h);
                $s = 0;
                foreach ([$key, $f['label'], ...$f['aliases']] as $alias) {
                    $na = $norm(str_replace('_', ' ', $alias));
                    if ($nh === $na) {
                        $s = 100;
                        break;
                    }
                    similar_text($nh, $na, $pct);
                    $s = max($s, (int) $pct, str_contains($nh, $na) && strlen($na) > 3 ? 80 : 0);
                }
                if ($s > $score) {
                    [$best, $score] = [$h, $s];
                }
            }
            if ($best && $score >= 70) {
                $mapping[$key] = $best;
                $confidence[$key] = $score;
                $used[] = $best;
            }
        }

        return ['mapping' => $mapping, 'template_id' => null, 'template_name' => null, 'confidence' => $confidence];
    }

    /** Validasi seluruh baris ke staging. Bisa diulang (staging lama diganti). */
    public function validate(ImportBatch $batch, array $mapping, User $user): ImportBatch
    {
        $ds = Dataset::make($batch->dataset);
        $missing = collect($ds->fields())->filter(fn ($f, $k) => $f['required'] && empty($mapping[$k]))->map(fn ($f) => $f['label'])->values();
        if ($missing->isNotEmpty()) {
            throw new \DomainException('Kolom wajib belum dipetakan: '.$missing->implode(', '));
        }
        $scope = new DataScope($user);
        ['headers' => $headers, 'rows' => $rows] = $this->read($batch);

        DB::transaction(function () use ($batch, $mapping, $ds, $rows, $headers, $scope) {
            $batch->rows()->delete();
            $seen = [];
            $buffer = [];
            $counts = ['valid' => 0, 'invalid' => 0, 'duplicate' => 0];
            foreach ($rows as $n => $raw) {
                $mapped = [];
                foreach ($mapping as $field => $header) {
                    $mapped[$field] = $header ? ($raw[$header] ?? null) : null;
                }
                [$data, $errors] = $ds->normalize($mapped);
                $sid = $ds->storeIdOf($data);
                if ($sid && ! $scope->canAccessStore($sid)) {
                    $errors[] = 'Anda tidak berwenang mengimpor data untuk toko ini';
                }
                $key = null;
                $status = $errors ? 'invalid' : 'valid';
                if (! $errors) {
                    $key = $ds->businessKey($data);
                    if (isset($seen[$key])) {
                        $status = 'duplicate';
                        $errors[] = "Duplikat dengan baris {$seen[$key]} pada file yang sama";
                    } else {
                        $seen[$key] = $n;
                    }
                }
                $counts[$status]++;
                $buffer[] = ['import_batch_id' => $batch->id, 'row_number' => $n, 'raw_data' => json_encode($raw), 'normalized_data' => json_encode($data), 'business_key' => $key, 'status' => $status, 'errors' => $errors ? json_encode($errors) : null, 'created_at' => now(), 'updated_at' => now()];
                if (count($buffer) >= 500) {
                    ImportRow::insert($buffer);
                    $buffer = [];
                }
            }
            if ($buffer) {
                ImportRow::insert($buffer);
            }
            $batch->fill([
                'headers' => $headers, 'mapping' => $mapping, 'status' => 'validated', 'validated_at' => now(),
                'total_rows' => count($rows), 'valid_rows' => $counts['valid'], 'invalid_rows' => $counts['invalid'], 'duplicate_rows' => $counts['duplicate'],
                'error_message' => null,
            ])->save();
        });
        Audit::log('import', 'validate', "Validasi {$batch->code}: {$batch->valid_rows} valid, {$batch->invalid_rows} tidak valid, {$batch->duplicate_rows} duplikat", $batch);

        return $batch->fresh();
    }

    public function saveTemplate(ImportBatch $batch, string $name, User $user): MappingTemplate
    {
        $sig = self::signature($batch->headers ?? []);
        $t = MappingTemplate::updateOrCreate(
            ['dataset' => $batch->dataset, 'header_signature' => $sig],
            ['name' => $name, 'source_headers' => $batch->headers, 'mapping' => $batch->mapping, 'created_by' => $user->id],
        );
        $batch->update(['mapping_template_id' => $t->id]);
        Audit::log('import', 'template.save', "Menyimpan template mapping '{$name}'", $t);

        return $t;
    }

    /** Commit idempoten: upsert pada business key dalam satu transaksi. */
    public function commit(ImportBatch $batch, User $user): ImportBatch
    {
        if ($batch->status === 'committed') {
            return $batch; // mencegah double-commit
        }
        if ($batch->status !== 'validated' && $batch->status !== 'failed') {
            throw new \DomainException('Batch harus divalidasi sebelum di-commit.');
        }
        $ds = Dataset::make($batch->dataset);
        $batch->increment('attempts');
        try {
            $result = DB::transaction(function () use ($batch, $ds) {
                $locked = ImportBatch::whereKey($batch->id)->where('status', '!=', 'committed')->lockForUpdate()->first();
                if (! $locked) {
                    return null;
                }
                $rows = $batch->rows()->where('status', 'valid')->orderBy('row_number')->pluck('normalized_data')->map(fn ($d) => is_array($d) ? $d : json_decode($d, true))->all();
                $res = $rows ? $ds->commit($rows, $batch) : ['inserted' => 0, 'updated' => 0];
                $batch->rows()->where('status', 'valid')->update(['status' => 'committed']);
                $batch->update(['status' => 'committed', 'committed_at' => now(), 'inserted_rows' => $res['inserted'], 'updated_rows' => $res['updated'], 'error_message' => null]);
                if ($batch->mapping_template_id) {
                    MappingTemplate::whereKey($batch->mapping_template_id)->increment('times_used');
                }

                return $res;
            });
        } catch (\Throwable $e) {
            $this->fail($batch, 'Commit gagal: '.$e->getMessage());
            throw new \DomainException('Commit gagal dan dibatalkan seluruhnya: '.$e->getMessage(), 0, $e);
        }
        $batch->refresh();
        if ($result !== null) {
            cache()->forget('eoip.latest_sales_date');
            DataSource::whereKey($batch->data_source_id)->update(['last_run_at' => now(), 'last_status' => 'success']);
            Audit::log('import', 'commit', "Commit {$batch->code}: {$result['inserted']} baris baru, {$result['updated']} diperbarui (idempoten)", $batch, $result);
            Notifier::user($user->id, 'import_completed', 'success', "Impor {$batch->code} selesai", "{$result['inserted']} baris baru, {$result['updated']} diperbarui, {$batch->invalid_rows} tidak valid, {$batch->duplicate_rows} duplikat.", "/imports/{$batch->id}");
            $this->workflows->dispatch('import.committed', ['batch_id' => $batch->id, 'dataset' => $batch->dataset, 'duplicates' => $batch->duplicate_rows, 'user_id' => $user->id], "import:{$batch->id}");
        }

        return $batch;
    }

    public function fail(ImportBatch $batch, string $message): void
    {
        $batch->update(['status' => 'failed', 'error_message' => $message]);
        DataSource::whereKey($batch->data_source_id)->update(['last_run_at' => now(), 'last_status' => 'failed']);
        Audit::log('import', 'failed', "Impor {$batch->code} gagal: {$message}", $batch);
        if ($batch->user_id) {
            Notifier::user($batch->user_id, 'import_failed', 'critical', "Impor {$batch->code} gagal", $message, "/imports/{$batch->id}");
        }
    }

    /** Baris yang diperbaiki di review queue divalidasi ulang. */
    public function fixRow(ImportRow $row, array $values, User $user): ImportRow
    {
        $batch = $row->batch;
        $ds = Dataset::make($batch->dataset);
        $raw = $row->raw_data;
        foreach ($values as $field => $v) {
            $header = $batch->mapping[$field] ?? null;
            if ($header) {
                $raw[$header] = $v;
            }
        }
        $mapped = [];
        foreach ($batch->mapping as $field => $header) {
            $mapped[$field] = $header ? ($raw[$header] ?? null) : null;
        }
        [$data, $errors] = $ds->normalize($mapped);
        $sid = $ds->storeIdOf($data);
        if ($sid && ! (new DataScope($user))->canAccessStore($sid)) {
            $errors[] = 'Anda tidak berwenang mengimpor data untuk toko ini';
        }
        $key = $errors ? null : $ds->businessKey($data);
        if ($key && $batch->rows()->where('id', '!=', $row->id)->where('business_key', $key)->whereIn('status', ['valid', 'committed'])->exists()) {
            $errors[] = 'Masih duplikat dengan baris lain di batch ini';
        }
        $old = $row->status;
        $row->update(['raw_data' => $raw, 'normalized_data' => $data, 'business_key' => $key, 'status' => $errors ? $old : 'valid', 'errors' => $errors ?: null, 'reviewed_by' => $user->id]);
        $this->recount($batch);
        if ($batch->status === 'committed' && ! $errors) {
            $batch->update(['status' => 'validated']); // perlu commit ulang untuk baris yang diperbaiki
        }
        Audit::log('import', 'row.fix', "Memperbaiki baris {$row->row_number} pada {$batch->code}", $row, ['values' => $values, 'errors' => $errors]);

        return $row;
    }

    public function skipRow(ImportRow $row, User $user): void
    {
        $row->update(['status' => 'skipped', 'reviewed_by' => $user->id]);
        $this->recount($row->batch);
        Audit::log('import', 'row.skip', "Mengabaikan baris {$row->row_number} pada {$row->batch->code}", $row);
    }

    private function recount(ImportBatch $batch): void
    {
        $c = $batch->rows()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $batch->update(['valid_rows' => ($c['valid'] ?? 0) + ($c['committed'] ?? 0), 'invalid_rows' => $c['invalid'] ?? 0, 'duplicate_rows' => $c['duplicate'] ?? 0]);
    }
}
