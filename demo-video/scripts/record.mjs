// Merekam demo EOIP: tiap adegan = 1 klip webm, panjang mengikuti narasi.
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const DIR = '/Users/zxc/Documents/eoip/demo-video';
const BASE = 'http://localhost:8011';
const scenes = JSON.parse(fs.readFileSync(`${DIR}/scenes.json`, 'utf8'));
const from = process.argv[2]; let started = !from; // opsional: mulai dari adegan ini
const dur = (id) => parseFloat(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', `${DIR}/audio/${id}.aiff`]).toString());
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
fs.mkdirSync(`${DIR}/clips`, { recursive: true });

const browser = await puppeteer.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
    defaultViewport: { width: 1920, height: 1080, deviceScaleFactor: 1 },
    args: ['--hide-scrollbars', '--force-color-profile=srgb'],
});
const page = await browser.newPage();

// --- overlay: zoom, caption, cursor ---
async function decorate(caption) {
    await page.evaluate((caption) => {
        document.documentElement.style.zoom = '1.25';
        let c = document.getElementById('__cap');
        if (!c) {
            const st = document.createElement('style');
            st.textContent = `#__cap{position:fixed;left:50%;bottom:34px;transform:translateX(-50%);zoom:.8;z-index:99999;background:rgba(15,26,46,.94);color:#fff;font:600 30px Inter,Arial,sans-serif;padding:18px 34px;border-radius:12px;box-shadow:0 12px 40px rgba(0,0,0,.28);white-space:nowrap;letter-spacing:-.01em}
            #__cap:before{content:'';display:inline-block;width:10px;height:10px;border-radius:50%;background:#3b82f6;margin-right:16px;vertical-align:middle}
            #__cur{position:fixed;z-index:100000;width:26px;height:26px;margin:-4px 0 0 -4px;pointer-events:none;transition:transform .12s}
            #__cur.down{transform:scale(.8)}`;
            document.head.appendChild(st);
            c = document.createElement('div'); c.id = '__cap'; document.body.appendChild(c);
            const cur = document.createElement('div'); cur.id = '__cur';
            cur.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24"><path d="M4 2l16 9-7 2-3 7z" fill="#111" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>';
            cur.style.left = (window.__cx ?? 900) + 'px'; cur.style.top = (window.__cy ?? 600) + 'px';
            document.body.appendChild(cur);
            document.addEventListener('mousemove', (e) => { cur.style.left = e.clientX + 'px'; cur.style.top = e.clientY + 'px'; window.__cx = e.clientX; window.__cy = e.clientY; }, true);
            document.addEventListener('mousedown', () => cur.classList.add('down'), true);
            document.addEventListener('mouseup', () => cur.classList.remove('down'), true);
        }
        c.textContent = caption;
        c.style.display = caption ? '' : 'none';
    }, caption);
}
let caption = '';
page.on('framenavigated', async (f) => { if (f === page.mainFrame()) { try { await page.waitForSelector('body'); await sleep(150); await decorate(caption); } catch {} } });

let mx = 960, my = 600;
async function moveTo(x, y, steps = 28) { await page.mouse.move(x, y, { steps }); mx = x; my = y; }
// cari elemen berdasarkan teks, pindahkan kursor ke tengahnya (koordinat sudah memperhitungkan zoom)
async function el(text, sel = 'button, a, [role=tab], label') {
    const h = await page.waitForFunction((text, sel) => [...document.querySelectorAll(sel)].find((e) => e.offsetParent !== null && e.textContent.replace(/\s+/g, ' ').trim().includes(text)), { timeout: 15000 }, text, sel);
    return h.asElement();
}
async function click(text, sel) {
    const e = await el(text, sel);
    await e.scrollIntoView();
    const b = await e.boundingBox();
    await moveTo(b.x + b.width / 2, b.y + b.height / 2);
    await sleep(250);
    await page.mouse.down(); await sleep(90); await page.mouse.up();
    // klik sesungguhnya via DOM supaya andal saat zoom
    await e.evaluate((n) => n.click());
}
async function scroll(px, ms = 1600) {
    const steps = 40;
    for (let i = 0; i < steps; i++) { await page.evaluate((d) => window.scrollBy(0, d), px / steps); await sleep(ms / steps); }
}
async function go(path) { await page.goto(BASE + path, { waitUntil: 'networkidle0' }); await sleep(400); }
async function upload(file) {
    const input = await page.waitForSelector('input[type=file]');
    await input.uploadFile(`/Users/zxc/Documents/eoip/public/samples/${file}`);
    await sleep(500);
}

// --- login (tidak direkam) ---
await page.goto(BASE + '/login', { waitUntil: 'networkidle0' });
await page.type('#email', 'superadmin@eoip.test');
await page.type('#password', 'password');
await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('button[type=submit]')]);

const actions = {
    s04: async () => { await sleep(1800); await moveTo(700, 420); await sleep(800); await scroll(520, 2600); await sleep(1500); await scroll(560, 2600); await sleep(1600); await scroll(-1080, 1800); },
    s05: async () => { await sleep(300); await click('REG-01'); await sleep(1700); await click('AR-01-01'); await sleep(1700); await moveTo(1700, 760); await sleep(900); },
    s06: async () => { await go('/imports'); await sleep(500); await moveTo(560, 330); await upload('daily_sales.xlsx'); await sleep(900); await click('Unggah & lanjut'); await page.waitForFunction(() => document.body.innerText.includes('Mapping kolom') && document.body.innerText.includes('Pratinjau data mentah')); await sleep(2200); await click('Format B'); await sleep(1500); await sleep(800); await moveTo(420, 560); },
    s07: async () => { await sleep(600); await click('Validasi data'); await page.waitForFunction(() => document.body.innerText.includes('siap di-commit')); await sleep(2200); await click('Commit ke database'); await sleep(1200); await click('Commit sekarang'); await page.waitForFunction(() => document.body.innerText.includes('Hasil commit')); await sleep(2200); await click('Lihat dashboard'); await sleep(1500); },
    s08: async () => { await go('/imports'); await upload('daily_sales_problematic.xlsx'); await click('Unggah & lanjut'); await page.waitForFunction(() => document.body.innerText.includes('Pratinjau data mentah')); await sleep(600); await click('Validasi data'); await page.waitForFunction(() => location.search.includes('tab=issues')); await sleep(3600); await click('Duplikat', '[role=tab]'); await sleep(1500); await sleep(1500); await moveTo(1500, 140); },
    s09: async () => { await go('/workflows'); await sleep(1200); await moveTo(900, 330); await sleep(1500); await scroll(380, 2000); await sleep(1200); await go('/workflow-runs'); await sleep(1200); await moveTo(1000, 420); },
    s10: async () => { await go('/inventory'); await sleep(1800); await scroll(420, 1800); await sleep(800); await go('/operations/findings?status=overdue'); await sleep(800); await moveTo(800, 600); },
    s11: async () => { await go('/reports?type=monthly_management&preview=1'); await sleep(1500); await scroll(300, 1200); await scroll(-300, 600); await click('PDF', 'button'); await page.waitForFunction(() => location.pathname.includes('history')); await sleep(1500); await click('Ajukan', 'button'); await sleep(900); await page.type('textarea', 'Laporan bulanan untuk review direksi', { delay: 28 }); await sleep(300); const btns = await page.$$('[role=dialog] button'); await btns[btns.length - 1].click(); },
    s12: async () => { await go('/admin/audit-logs'); await sleep(1200); await moveTo(900, 400); await sleep(900); await click('detail perubahan'); await sleep(2000); await scroll(250, 1400); },
};

for (const s of scenes) {
    if (s.id === from) started = true;
    if (!started) continue;
    const len = dur(s.id) + 0.9;
    const out = `${DIR}/clips/${s.id}.webm`;
    if (s.kind === 'card') {
        const q = new URLSearchParams({ eyebrow: s.eyebrow || '', title: s.title, sub: s.sub || '', brand: s.brand ? '1' : '' });
        caption = '';
        await page.goto(`file://${DIR}/card.html?${q}`, { waitUntil: 'networkidle0' });
        await page.evaluate(() => { document.getElementById('__cap')?.remove(); document.getElementById('__cur')?.remove(); document.documentElement.style.zoom = '1'; });
        await page.evaluate(() => document.getAnimations().forEach((a) => (a.currentTime = 0)));
        const rec = await page.screencast({ path: out });
        await sleep(len * 1000);
        await rec.stop();
    } else {
        caption = s.caption;
        if (s.id === 's04') await go('/dashboard');
        await decorate(caption);
        const rec = await page.screencast({ path: out });
        const t0 = Date.now();
        await actions[s.id]();
        await decorate(caption);
        const left = len * 1000 - (Date.now() - t0);
        if (left > 0) await sleep(left);
        await rec.stop();
        if (left < -1500) console.log(`! ${s.id} aksi lebih panjang dari narasi ${(-left / 1000).toFixed(1)}s`);
    }
    console.log('ok', s.id, len.toFixed(1));
}
await browser.close();
