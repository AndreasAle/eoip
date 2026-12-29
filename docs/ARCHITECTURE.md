# EOIP — Enterprise Operations Intelligence Platform

Studi kasus: **PT Sentra Ritel Nusantara (fiktif)**, jaringan minimarket dengan 3 regional, 9 area, 45 toko.
Semua data adalah sintetis. Sistem ini tidak terhubung ke sistem internal perusahaan nyata mana pun.

## 1. Konteks bisnis

Setiap toko dan area mengirim rekap Excel (penjualan, stok, absensi, temuan audit, target) dengan format kolom
yang berbeda. Konsolidasi dilakukan manual di Area/Regional Office, sehingga laporan terlambat, angka berbeda antarfile,
dan proses bergantung pada orang tertentu.

EOIP **tidak menggantikan** POS, ERP, atau HRIS (Klausul A). EOIP adalah lapisan integrasi + analitik + otomatisasi:
data diambil dari sistem/berkas sumber, divalidasi, dinormalisasi ke satu skema, lalu dipakai untuk dashboard,
workflow, dan laporan.

## 2. Stack

| Lapisan | Teknologi |
| --- | --- |
| Backend | Laravel 12 (PHP 8.3) |
| Frontend | React 19 + TypeScript, Inertia.js 2, Tailwind CSS 4 |
| Grafik | Recharts |
| Database | SQLite (dev, default) / MySQL 8+ (cukup ganti `.env`) |
| Excel | phpoffice/phpspreadsheet |
| PDF | barryvdh/laravel-dompdf |
| Background | Laravel Queue (database driver) + Scheduler |
| Test | PHPUnit (Feature tests) |

## 3. Alur data

```mermaid
flowchart LR
  S[Sumber: XLSX / CSV / Manual / REST mock / DB adapter] --> R[Raw file + import_batches]
  R --> ST[Staging: import_rows raw_data]
  ST --> V[Validasi backend per dataset]
  V -->|invalid / duplikat| Q[Review queue: import_rows status=invalid/duplicate]
  V --> T[Transformasi + normalisasi]
  T --> O[(Operational DB: sales_daily, inventory_snapshots, attendances, audit_findings, sales_targets)]
  O --> A[Analytics service: agregasi KPI berbasis scope]
  O --> W[Workflow engine: trigger -> condition -> action -> log]
  A --> D[Dashboard & Report Center]
  W --> N[Notifications]
```

Lapisan dipisahkan tegas:

| Lapisan | Tempat |
| --- | --- |
| Raw source | `storage/app/private/imports/*` + `import_batches.file_hash` |
| Staging | `import_rows.raw_data` (JSON per baris, apa adanya) |
| Validated | `import_rows.normalized_data` + `status` (valid / invalid / duplicate / committed) |
| Operational | tabel bisnis dengan unique business key |
| Aggregated | dihitung on-the-fly oleh `App\Services\Analytics` dengan index; tidak ada angka di-hardcode |

### Idempoten

- Setiap dataset punya **business key** (mis. penjualan: `store_id + sales_date + category_id`).
- Commit memakai `upsert` pada business key di dalam DB transaction → impor ulang file yang sama **mengganti**, bukan menambah.
- `file_hash` (SHA-256) dicatat; impor file identik ditandai dan tetap aman.
- Duplikat **di dalam file** (business key sama) → baris kedua dst. masuk review (status `duplicate`).
- Setiap baris operasional menyimpan `import_batch_id` (lineage).

## 4. ERD

```mermaid
erDiagram
  regions ||--o{ areas : has
  areas ||--o{ stores : has
  stores ||--o{ employees : employs
  departments ||--o{ employees : groups
  product_categories ||--o{ products : has
  stores ||--o{ sales_daily : records
  product_categories ||--o{ sales_daily : by
  stores ||--o{ sales_targets : targets
  stores ||--o{ inventory_snapshots : stocks
  products ||--o{ inventory_snapshots : of
  employees ||--o{ attendances : logs
  stores ||--o{ audit_findings : has
  audit_findings ||--o{ corrective_actions : resolved_by
  data_sources ||--o{ import_batches : feeds
  mapping_templates ||--o{ import_batches : used_by
  import_batches ||--o{ import_rows : stages
  workflows ||--o{ workflow_runs : executes
  users ||--o{ app_notifications : receives
  generated_reports ||--o{ approvals : needs
  approvals ||--o{ approval_histories : logs
  users ||--o{ activity_logs : acts
```

Kolom kunci: semua entitas organisasi memiliki `code` unik (REG-01, AR-01-02, ST-0101, EMP-00001, PRD-001, CAT-01).

## 5. Role & permission matrix

Ruang lingkup data ditentukan di backend oleh `App\Support\DataScope` dari `users.role` + `region_id/area_id/store_id`.

| Role | Scope data | Dashboard | Import | Master data | Workflow | Laporan | Approval | Admin / audit |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Super Administrator | Seluruh | ✓ | ✓ | CRUD | kelola | ✓ | ✓ | ✓ |
| IT Administrator | Seluruh | ✓ | ✓ | CRUD | kelola | ✓ | – | ✓ |
| Director | Seluruh | ✓ | – | baca | lihat | ✓ | putuskan | audit baca |
| Regional Manager | Regionalnya | ✓ | – | baca | lihat | ✓ | putuskan | – |
| Area Manager | Areanya | ✓ | ✓ | baca | lihat | ✓ | putuskan | – |
| Management Trainee | Seluruh (baca) | ✓ | ✓ | baca | lihat | ✓ | ajukan | – |
| Finance Officer | Seluruh | ✓ | ✓ (sales, target) | baca | – | ✓ | ajukan | – |
| HR Officer | Seluruh | ✓ | ✓ (absensi) | karyawan | – | ✓ | ajukan | – |
| Operations Officer | Seluruh | ✓ | ✓ (stok, audit) | baca | lihat | ✓ | ajukan | – |
| Store Manager | Tokonya | ✓ | ✓ (tokonya) | – | – | ✓ | ajukan | – |
| Auditor | Seluruh (baca) | ✓ | – | baca | lihat | ✓ | – | audit baca |

Permission didefinisikan di `config/eoip.php` dan dicek oleh `Gate` + middleware `can:`.

## 6. Workflow engine

`Trigger → Condition → Action → Execution Log`.

- Trigger: `import.committed` (dengan dataset), `schedule.daily`, `schedule.monthly`, `manual`.
- Condition: JSON (mis. `{"dataset":"sales","threshold":80}`).
- Action terdaftar di `App\Workflows\Actions`: `recalculate_achievement_notify`, `low_stock_alert`,
  `mark_overdue_actions`, `generate_monthly_report`, `duplicate_review_notify`.
- Pencegahan eksekusi ganda: `workflow_runs.dedupe_key` unik (mis. `wf3:import:42`, `wf6:2026-11`).
- Error ditangkap per run (`status=failed`, `error`), bisa di-retry.

## 7. Tahapan

1. Fondasi, auth, role, struktur organisasi, master data, seeder.
2. Engine integrasi: upload, sheet, preview, mapping + template, validasi, duplikat, commit idempoten, riwayat, retry.
3. Modul operasi (penjualan, stok, SDM, kontrol operasional) + Executive Dashboard.
4. Workflow engine + notifikasi.
5. Report Center (XLSX/CSV/PDF), jadwal, approval, audit trail.
6. Penyempurnaan UI, review keamanan, automated tests, dokumentasi.

## 8. Risiko teknis

| Risiko | Mitigasi |
| --- | --- |
| File Excel besar | Baca per sheet, batasi 20.000 baris per impor (konfigurasi), insert batch |
| Format tanggal campur | Parser menerima serial Excel, `Y-m-d`, `d/m/Y`, `d-m-Y` |
| Angka KPI dobel | Upsert pada business key + uji otomatis |
| Kebocoran data antar cabang | Scope diterapkan di query backend, bukan di UI; diuji |
| Queue worker tidak jalan | Import & workflow berjalan sinkron di request bila `QUEUE_CONNECTION=sync`; default dev sinkron |
| Integrasi eksternal belum ada | REST connector ke mock API internal berlabel **Simulasi** |
