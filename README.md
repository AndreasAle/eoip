<div align="center">

# EOIP: Enterprise Operations Intelligence Platform

### Excel masuk. Keputusan keluar.

Platform yang mengubah puluhan file Excel dari cabang menjadi dashboard real-time, peringatan otomatis, dan laporan siap approval, tanpa rekap manual.

![Laravel](https://img.shields.io/badge/Laravel_12-FF2D20?logo=laravel&logoColor=white)
![React](https://img.shields.io/badge/React_19-20232A?logo=react&logoColor=61DAFB)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?logo=typescript&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia_2-9553E9?logo=inertia&logoColor=white)
![Tailwind](https://img.shields.io/badge/Tailwind_4-06B6D4?logo=tailwindcss&logoColor=white)
![Tests](https://img.shields.io/badge/tests-35_passed-2ea44f)

![Executive Dashboard](docs/screenshots/dashboard.jpg)

🎬 **Video demo:** [walkthrough 2,5 menit (16:9)](demo-video/EOIP-demo.mp4) · [versi pendek 35 detik (9:16)](demo-video/short/EOIP-short.mp4)

</div>

> **Catatan:** EOIP dibangun untuk perusahaan retail **fiktif**, *PT Sentra Ritel Nusantara*, dengan 3 regional, 9 area, 45 toko, dan 300 karyawan sintetis. Semua nama, angka, dan akun adalah data sintetis. Aplikasi ini tidak terhubung ke sistem perusahaan mana pun.

---

## 🧩 Masalah yang diselesaikan

Di banyak bisnis multi-cabang, setiap pagi dimulai dengan hal yang sama:

- 📥 **Puluhan file Excel** dari tiap cabang, **dengan format kolom berbeda-beda** (`Kode Toko`, `Store ID`, `KD_TK`, ...)
- 💥 **Rumus rusak, data dobel, angka diketik sebagai teks**, dan semua itu baru ketahuan setelah laporan jadi
- ⏰ **Laporan telat**, jadi keputusan ikut telat
- 🤷 **Tidak ada jejak**: siapa mengubah apa, dan kapan?

EOIP menggantinya dengan satu alur yang terkontrol:

```
Unggah / sinkron → Mapping otomatis → Validasi → Review → Commit
        → KPI & Dashboard → Workflow → Notifikasi → Laporan → Approval → Audit
```

## ✨ Fitur unggulan

| | Fitur | Yang terjadi di balik layar |
|---|---|---|
| 📤 | **Import cerdas** | Mendukung xlsx/xls/csv dan multi-worksheet. Kolom dipetakan otomatis (template → alias → kemiripan nama), lalu tersimpan sebagai template. |
| 🛡️ | **Data ngaco ditahan** | Data masuk staging dulu, divalidasi per tipe, dan duplikat terdeteksi (dalam satu file maupun file identik). Baris bermasalah bisa diperbaiki atau diabaikan, lalu error log diunduh sebagai CSV. |
| ♻️ | **Commit idempoten** | Commit berjalan dalam transaksi dengan upsert berdasarkan *business key*, jadi unggah ulang file yang sama tidak menggandakan data. |
| 📊 | **Dashboard live** | Dashboard eksekutif dan operasional dengan drill-down **perusahaan → regional → area → toko**, filter periode, dan perbandingan dengan periode sebelumnya. |
| ⚙️ | **Workflow engine** | Pola Trigger → Condition → Action → Log, dengan 6 workflow bawaan, dedupe per event, retry, dan eksekusi manual maupun terjadwal. |
| 🔔 | **Peringatan otomatis** | Toko di bawah 80% target langsung memberi tahu Area Manager yang bertanggung jawab. Temuan audit yang lewat tenggat ditandai *overdue*. |
| 📄 | **Laporan sekali klik** | 8 jenis laporan, ekspor XLSX/CSV/PDF, jadwal laporan, dan approval berjenjang dengan riwayat revisi. |
| 🔐 | **RBAC berbasis cakupan** | 11 peran dengan cakupan data (semua / regional / area / toko) yang **ditegakkan di server**, bukan sekadar menyembunyikan tombol. |
| 🧾 | **Audit log permanen** | Log *append-only*: siapa, kapan, apa yang berubah (sebelum dan sesudah). Tidak bisa diedit atau dihapus. |

<table>
<tr>
<td width="50%"><img src="docs/screenshots/mapping.png" alt="Mapping kolom otomatis"><br><sub><b>Mapping otomatis:</b> kolom “Store ID” dikenali sebagai kode toko (cocok 100%)</sub></td>
<td width="50%"><img src="docs/screenshots/errors.png" alt="Validasi data"><br><sub><b>Validasi:</b> setiap baris bermasalah ditahan, lengkap dengan alasannya</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/notif.png" alt="Riwayat workflow"><br><sub><b>Workflow:</b> setelah commit, toko di bawah target langsung dihitung dan manajer dinotifikasi</sub></td>
<td><img src="docs/screenshots/report.png" alt="Report Center"><br><sub><b>Laporan:</b> pratinjau lalu ekspor XLSX / CSV / PDF dalam sekali klik</sub></td>
</tr>
</table>

![Import Center](docs/screenshots/import.jpg)

## 🏗️ Arsitektur

```mermaid
flowchart LR
    A[Excel / CSV<br/>cabang] --> B[Staging<br/>import_rows]
    R[REST API<br/>POS mock] --> B
    B --> C{Validasi &<br/>dedupe}
    C -- valid --> D[(Tabel operasional<br/>upsert idempoten)]
    C -- error --> E[Review & perbaikan]
    E --> C
    D --> F[KPI & Dashboard]
    D --> G[Workflow Engine]
    G --> H[Notifikasi & Alert]
    D --> I[Report Service]
    I --> J[Approval]
    B & D & G & I & J --> K[(Audit log<br/>append-only)]
```

Detail lengkap (layer data, ERD, matriks izin, desain workflow, dan risiko) ada di [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

**Stack:** Laravel 12 · PHP 8.3 · Inertia 2 · React 19 + TypeScript · Tailwind 4 · Recharts · PhpSpreadsheet · DomPDF · SQLite (kompatibel MySQL/PostgreSQL)

## 🚀 Coba sendiri

```bash
git clone https://github.com/AndreasAle/eoip.git && cd eoip
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed     # ±3 detik, membuat data demo 12 bulan
php artisan eoip:sample-files        # file Excel contoh di public/samples
composer run dev                     # server + vite
```

Buka http://localhost:8000. Kata sandi semua akun demo adalah **`password`**.

| Akun | Peran | Cakupan data |
|---|---|---|
| `superadmin@eoip.test` | Super Administrator | Semua |
| `director@eoip.test` | Director | Semua, memutuskan approval |
| `regional@eoip.test` | Regional Manager | Regional Jawa Barat |
| `area@eoip.test` | Area Manager | Area Bandung Raya (ST-101…105) |
| `mt@eoip.test` | Management Trainee | Semua (skenario impor) |
| `store@eoip.test` | Store Manager | Hanya ST-101 |
| `auditor@eoip.test` | Auditor | Baca + audit log |

<details>
<summary>Akun lainnya</summary>

`it@` (IT Administrator), `finance@` (Finance Officer), `hr@` (HR Officer), `ops@` (Operations Officer), semuanya di domain `@eoip.test`. Area/Regional Manager lain: `ar0102@…` s.d. `ar0303@eoip.test`, `reg02@…`, `reg03@eoip.test`.
</details>

### Skenario demo 5 menit

1. Login sebagai **`mt@eoip.test`**, buka **Import Center**, lalu unggah `daily_sales.xlsx`.
2. Pilih worksheet **“Format B – Jatim”**: nama kolomnya berbeda, tetapi tetap dipetakan otomatis.
3. **Validasi**, lalu **Commit**. Dashboard dan pencapaian langsung berubah.
4. WF-01 berjalan sendiri: login **`area@eoip.test`** untuk melihat notifikasi toko di bawah target.
5. Unggah `daily_sales_problematic.xlsx`: 7 baris error dan 2 duplikat ditahan. Perbaiki atau abaikan, lalu commit hanya yang valid.
6. Unggah file yang sama lagi: sistem mendeteksi file identik dan commit menghasilkan **0 baris baru**.
7. **Report Center**: ekspor PDF lalu **Ajukan**. Login **`director@eoip.test`** untuk menyetujui atau meminta revisi.
8. **Audit Logs**: seluruh jejak dari login sampai approval tercatat.

### Otomatisasi terjadwal

```bash
php artisan eoip:run-daily     # sync REST, workflow harian, laporan terjadwal, retensi staging
php artisan eoip:run-monthly   # laporan manajemen bulanan + pengajuan approval
php artisan schedule:work      # menjalankan keduanya sesuai jadwal
```

## ✅ Kualitas

```bash
php artisan test   # 35 tes · 180 assertion
```

Tes mencakup impor idempoten, deteksi file identik, mapping format berbeda, validasi file bermasalah, **isolasi data antar toko/area** (termasuk percobaan akses toko lain lewat URL), dedupe workflow, notifikasi ke manajer yang tepat, aturan approval (self-approval diblokir, revisi wajib bercatatan), ekspor 3 format, scheduler idempoten, dan audit login gagal.

## 🧭 Transparansi: nyata vs simulasi

Semua fitur di atas **berfungsi sungguhan** dengan data dari database, tanpa angka hardcode. Bagian yang masih simulasi atau belum dikerjakan:

| Status | Bagian |
|---|---|
| 🟡 Simulasi | Konektor REST **SRC-API-POS** memanggil endpoint mock internal yang menghasilkan data sintetis (tetapi tetap melewati pipeline impor yang sama). |
| 🟡 Simulasi | Estimasi “jam kerja dihemat” memakai asumsi menit per tindakan di `config/eoip.php`, bukan hasil pengukuran. |
| ⚪ Adapter | Kanal **email & WhatsApp** belum dikonfigurasi; hanya notifikasi in-app yang benar-benar terkirim. |
| ⚪ Adapter | Konektor database eksternal (HRIS) masih skeleton. |
| ⚪ Belum | Antrian background untuk impor besar (saat ini sinkron, maksimal 20.000 baris), uji beban, SSO, dan pengujian di MySQL/PostgreSQL yang berjalan. |

> Dikembangkan di SQLite karena MySQL lokal di mesin pengembangan tidak bisa start. Kode tidak memakai fitur khusus SQLite; untuk pindah, cukup ubah `DB_CONNECTION` di `.env` lalu `migrate:fresh --seed`.

## 🎬 Video demo

| Walkthrough (16:9) | Short (9:16) |
|---|---|
| [EOIP-demo.mp4](demo-video/EOIP-demo.mp4): tur lengkap 2,5 menit dengan narasi | [EOIP-short.mp4](demo-video/short/EOIP-short.mp4): 35 detik, format Reels/TikTok |

Kedua video direkam otomatis dari aplikasi yang berjalan (Puppeteer + ffmpeg). Skripnya ada di [`demo-video/`](demo-video/README.md).

---

<div align="center">
<sub>Dibangun dengan Laravel + React · Semua data fiktif · Untuk portofolio & demonstrasi</sub>
</div>
