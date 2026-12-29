# Video demo EOIP

- `EOIP-demo.mp4`: walkthrough 16:9, ±2,5 menit
- `short/EOIP-short.mp4`: versi pendek vertikal 9:16, 35 detik

Semua rekaman memakai database demo terpisah (`database/demo-video.sqlite`), perusahaan & data fiktif.

## Membuat ulang
1. `cd demo-video/scripts && npm install` (puppeteer-core, memakai Google Chrome terpasang)
2. Jalankan server demo dari folder `public/` dengan `DB_DATABASE` menunjuk ke database demo, port 8011
3. Narasi: `say -v Damayanti` dari teks `say` di `scenes.json`
4. `node record.mjs` (16:9) atau `node shots.mjs && node render.mjs` (9:16), lalu gabung dengan ffmpeg

Catatan: path di skrip masih absolut ke mesin pembuat; sesuaikan bila dijalankan di tempat lain.
