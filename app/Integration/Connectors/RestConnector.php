<?php

namespace App\Integration\Connectors;

use App\Integration\ImportService;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Connector REST yang dapat dikonfigurasi (endpoint, method, header, path data).
 * Endpoint relatif (diawali "/") diarahkan ke aplikasi ini sendiri — dipakai untuk
 * mock API berlabel SIMULASI. Hasil fetch masuk ke pipeline impor yang sama
 * (staging -> validasi -> commit idempoten), tidak menulis langsung ke tabel.
 */
class RestConnector
{
    public function __construct(private ImportService $imports) {}

    public function fetch(DataSource $source, array $query = []): array
    {
        $cfg = $source->config ?? [];
        $endpoint = $cfg['endpoint'] ?? throw new \DomainException('Endpoint belum dikonfigurasi');
        if (str_starts_with($endpoint, '/')) {
            // endpoint internal (mock): jalankan route langsung tanpa sub-request HTTP
            $req = Request::create($endpoint, $cfg['method'] ?? 'GET', $query, server: ['HTTP_ACCEPT' => 'application/json']);
            $route = app('router')->getRoutes()->match($req);
            $route->bind($req);
            $previous = app('request');
            app()->instance('request', $req);
            try {
                $response = \Illuminate\Routing\Router::toResponse($req, $route->run());
            } finally {
                app()->instance('request', $previous);
            }
            if ($response->getStatusCode() >= 400) {
                throw new \RuntimeException("Endpoint mengembalikan HTTP {$response->getStatusCode()}");
            }
            $json = json_decode($response->getContent(), true);
        } else {
            $res = Http::timeout(30)->withHeaders($cfg['headers'] ?? [])->acceptJson()->send($cfg['method'] ?? 'GET', $endpoint, ['query' => $query]);
            $res->throw();
            $json = $res->json();
        }
        $rows = data_get($json, $cfg['data_path'] ?? 'data', []);
        if (! is_array($rows)) {
            throw new \RuntimeException('Respons tidak berisi daftar data pada path '.($cfg['data_path'] ?? 'data'));
        }

        return $rows;
    }

    public function sync(DataSource $source, User $user, ?string $date = null): ImportBatch
    {
        $date ??= now()->subDay()->toDateString();
        try {
            $rows = $this->fetch($source, ['date' => $date]);
        } catch (\Throwable $e) {
            $source->update(['last_run_at' => now(), 'last_status' => 'failed']);
            Audit::log('import', 'sync.failed', "Sinkronisasi {$source->code} gagal: ".$e->getMessage(), $source, null, $user->id);
            \App\Support\Notifier::roles(['it_admin'], 'sync_failed', 'critical', "Sinkronisasi {$source->name} gagal", $e->getMessage(), '/data-sources', "sync:{$source->id}:{$date}");
            throw new \DomainException('Sinkronisasi gagal: '.$e->getMessage(), 0, $e);
        }
        // simpan respons sebagai raw file CSV, lalu lewati pipeline standar
        $headers = $rows ? array_keys($rows[0]) : ['store_code', 'sales_date', 'category_code', 'sales_amount', 'transactions'];
        $path = 'imports/api-'.$source->code.'-'.$date.'-'.now()->format('His').'.csv';
        $fh = fopen(Storage::disk('local')->path($path), 'w');
        fputcsv($fh, $headers);
        foreach ($rows as $r) {
            fputcsv($fh, array_map(fn ($h) => $r[$h] ?? null, $headers));
        }
        fclose($fh);
        $file = new \Illuminate\Http\UploadedFile(Storage::disk('local')->path($path), basename($path), 'text/csv', null, true);
        $batch = $this->imports->upload($file, $source->dataset, $source->id, $user);
        Storage::disk('local')->delete($path);
        $batch->update(['source_type' => 'rest_api']);
        $mapping = array_combine(array_keys(\App\Integration\Datasets\Dataset::make($source->dataset)->fields()), array_map(fn ($k) => in_array($k, $headers, true) ? $k : null, array_keys(\App\Integration\Datasets\Dataset::make($source->dataset)->fields())));
        $batch = $this->imports->validate($batch, array_filter($mapping), $user);

        return $this->imports->commit($batch, $user);
    }
}
