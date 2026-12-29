# EOIP — Enterprise Operations Intelligence Platform

Platform operasional untuk perusahaan retail **fiktif** *PT Sentra Ritel Nusantara*:
3 regional · 9 area · 45 toko · 300 karyawan sintetis · 6 departemen · data 12 bulan.

Fungsinya mengganti rekap Excel manual dengan satu alur:
**unggah/sinkron → mapping → validasi → review → commit → KPI & dashboard → workflow → notifikasi → laporan → approval → audit.**

> Semua data, nama, dan akun adalah sintetis. Aplikasi ini tidak terhubung ke sistem internal perusahaan mana pun.

Arsitektur lengkap (layer data, ERD, matriks izin, desain workflow, risiko) ada di [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Menjalankan

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # bila .env belum ada
php artisan migrate:fresh --seed                    # ~3 detik, membuat data demo
php artisan eoip:sample-files                       # file Excel contoh di public/samples
composer run dev                                    # server + vite
```

Buka http://localhost:8000 (atau port yang Anda pakai). Pendaftaran mandiri dinonaktifkan; akun dibuat oleh admin.

### Akun demo (kata sandi semua: `password`)

| Email | Role | Cakupan data |
|---|---|---|
| superadmin@eoip.test | Super Administrator | Semua |
| it@eoip.test | IT Administrator | Semua |
| director@eoip.test | Director | Semua (memutuskan approval) |
| regional@eoip.test | Regional Manager | Regional Jawa Barat |
| area@eoip.test | Area Manager | Area Bandung Raya (ST-101…105) |
| mt@eoip.test | Management Trainee | Semua (skenario impor utama) |
| finance@eoip.test | Finance Officer | Semua (baca + target) |
| hr@eoip.test | HR Officer | Semua (absensi + karyawan) |
| ops@eoip.test | Operations Officer | Semua (temuan, stok) |
| store@eoip.test | Store Manager | Hanya ST-101 |
| auditor@eoip.test | Auditor | Semua (baca + audit log) |

Area/Regional Manager lain: `ar0102@…` s.d. `ar0303@eoip.test`, `reg02@…`, `reg03@eoip.test`.

### Skenario demo end-to-end

1. Login sebagai **mt@eoip.test** → Import Center → unggah `daily_sales.xlsx` (atau seret file).
2. Worksheet "Format A" dipetakan otomatis dari template; pilih "Format B – Jatim" untuk melihat saran mapping pada kolom berbeda.
3. Validasi → semua valid → **Commit**. Dashboard, pencapaian, dan "Data s.d." langsung berubah.
4. WF-01 berjalan otomatis; toko < 80% target memicu notifikasi ke **Area Manager area masing-masing** (login `area@eoip.test` untuk melihat).
5. Unggah `daily_sales_problematic.xlsx` → 7 baris error (kode kosong, tanggal salah, teks di kolom angka, toko/kategori tidak terdaftar, nilai negatif) + 2 duplikat. Perbaiki/abaikan baris, unduh error log CSV, commit hanya baris valid.
6. Unggah file yang sama lagi → terdeteksi file identik; commit menghasilkan 0 baris baru (upsert).
7. Report Center → pratinjau → ekspor XLSX/CSV/PDF → Generated Reports → **Ajukan**.
8. Login **director@eoip.test** → Approvals → minta revisi (catatan wajib) / setujui.
9. Audit Logs (superadmin/auditor) menampilkan seluruh jejak: login, upload, validasi, commit, workflow, laporan, approval.

## Scheduler

```bash
php artisan eoip:run-daily     # sync REST terjadwal, workflow harian, laporan terjadwal, retensi staging
php artisan eoip:run-monthly   # workflow bulanan (laporan manajemen + pengajuan approval)
php artisan schedule:work      # menjalankan keduanya sesuai jadwal (06:00 / tgl 1 06:30)
```

Produksi: tambahkan cron `* * * * * php artisan schedule:run`. Queue saat ini `sync`; ubah `QUEUE_CONNECTION=database` dan jalankan `php artisan queue:work` bila impor besar perlu di-background.

## Database: SQLite saat ini, MySQL didukung

Lingkungan ini memakai **SQLite** (`database/database.sqlite`) karena MySQL Homebrew di mesin pengembangan gagal start ("Data Dictionary initialization failed" — data dir dibuat versi MySQL lain). Data MySQL tersebut **tidak disentuh**.

Kode tidak memakai fitur khusus SQLite. Untuk pindah ke MySQL/PostgreSQL:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=eoip
DB_USERNAME=...
DB_PASSWORD=...
```

lalu `php artisan migrate:fresh --seed`. (Belum diuji terhadap server MySQL berjalan.)

## Tes

```bash
php artisan test
```

35 tes / 180 assertion, termasuk: impor idempoten, deteksi file identik, mapping format kolom berbeda, validasi file bermasalah, scope toko/area (termasuk upaya akses toko lain via URL), dedupe workflow, notifikasi Area Manager, aturan approval (self-approval diblokir, catatan wajib, revisi → ajukan ulang), ekspor 3 format, scheduler harian idempoten, audit login gagal, user nonaktif tidak bisa login.

## Apa yang nyata, simulasi, dan belum

### Berfungsi penuh (data dari database, bukan hardcode)
- Login, logout, user nonaktif diblokir, RBAC 11 role dengan cakupan data (all/region/area/store) ditegakkan di server.
- Import Center: upload xlsx/xls/csv, multi-worksheet, deteksi header, saran mapping (template → alias → kemiripan), template mapping, staging, validasi per tipe, deteksi duplikat dalam file & file identik, perbaikan/abaikan baris, error log CSV, commit transaksional + upsert idempoten, batalkan, retry.
- 5 dataset: penjualan, target, stok, absensi, temuan audit.
- Dashboard eksekutif & operasional, Sales/Inventory/Workforce/Operational Control dengan filter tanggal + drill-down regional → area → toko.
- Temuan operasional: catat manual, corrective action dengan riwayat status.
- Master Data CRUD (regional, area, toko, departemen, karyawan, kategori, produk, target, definisi KPI) dengan unique & FK.
- Workflow engine (Trigger → Condition → Action → Log), 6 workflow, dedupe per event, retry, jalankan manual, buat/ubah workflow.
- Operational alerts (dedupe per kondisi), notifikasi in-app.
- Laporan 8 jenis, pratinjau, ekspor XLSX/CSV/PDF, template laporan, jadwal laporan, approval berjenjang dengan riwayat.
- Audit log append-only dengan detail perubahan; System Settings + monitoring kesehatan.

### Simulasi (dinyatakan jelas di UI)
- **SRC-API-POS**: konektor REST memanggil endpoint mock internal `/api/mock/pos/daily-sales` yang menghasilkan data sintetis; hasilnya melewati pipeline impor yang sama.
- **Estimasi jam kerja dihemat**: asumsi menit per baris/laporan/tindakan di `config/eoip.php`, bukan hasil pengukuran.

### Belum diimplementasikan / hanya adapter
- Kanal **email & WhatsApp**: adapter tanpa kredensial, status "belum dikonfigurasi". Hanya notifikasi in-app yang terkirim.
- Konektor **database eksternal (SRC-DB-HRIS)**: skeleton; "Uji koneksi" melaporkan belum dikonfigurasi.
- Antrian background untuk impor besar (saat ini sinkron, batas 20.000 baris).
- Halaman profil/pengaturan akun bawaan starter kit masih berbahasa Inggris.
- Belum diuji di MySQL/PostgreSQL berjalan, belum ada uji beban, belum ada SSO.
