<?php

namespace App\Integration\Connectors;

use App\Models\DataSource;
use Illuminate\Support\Facades\DB;

/**
 * Kerangka adapter database eksternal. Untuk mengaktifkan: isi config sumber data
 * (driver, host, port, database, username, password via .env, table, column map),
 * lalu tim IT menambahkan koneksi di config/database.php. Belum dikonfigurasi di demo.
 */
class DatabaseAdapter
{
    public function test(DataSource $source): array
    {
        $cfg = $source->config ?? [];
        if (empty($cfg['host']) || empty($cfg['connection'])) {
            return ['ok' => false, 'message' => 'Adapter belum dikonfigurasi (host/connection kosong). Tidak ada koneksi yang dicoba.'];
        }
        try {
            DB::connection($cfg['connection'])->getPdo();

            return ['ok' => true, 'message' => 'Koneksi berhasil'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
