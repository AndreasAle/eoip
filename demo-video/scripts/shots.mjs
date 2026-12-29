// Tangkapan layar EOIP asli untuk video pendek.
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
const OUT = '/Users/zxc/Documents/eoip/demo-video/short/shots';
const BASE = 'http://localhost:8011';
fs.mkdirSync(OUT, { recursive: true });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const browser = await puppeteer.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
    defaultViewport: { width: 1280, height: 900, deviceScaleFactor: 2 },
    args: ['--hide-scrollbars'],
});
const page = await browser.newPage();
await page.goto(BASE + '/login', { waitUntil: 'networkidle0' });
await page.type('#email', 'superadmin@eoip.test');
await page.type('#password', 'password');
await page.click('button[type=submit]'); await page.waitForFunction(() => location.pathname === '/dashboard'); await sleep(800);
const clean = () => page.addStyleTag({ content: 'header,[data-sonner-toaster]{display:none!important}' });
const go = async (p) => { await page.goto(BASE + p, { waitUntil: 'networkidle0' }); await sleep(2600); await clean(); await sleep(2500); };
// screenshot area konten utama (tanpa sidebar), dari y0 setinggi h
const shot = async (name, y0 = 60, h = 820) => {
    const main = await page.$('main') ;
    const b = main ? await main.boundingBox() : { x: 0, width: 1280 };
    await page.screenshot({ path: `${OUT}/${name}.png`, clip: { x: b.x, y: y0, width: Math.min(b.width, 1280 - b.x), height: h } });
    console.log('ok', name);
};
const clickText = async (text, sel = 'button, a, [role=tab]') => {
    await page.evaluate((t, s) => [...document.querySelectorAll(s)].find((e) => e.offsetParent && e.textContent.includes(t))?.click(), text, sel);
};

// close-up: cari elemen (sel) yang teksnya diawali `text`, potong area di sekitarnya (CSS px)
const zoom = async (name, sel, text, dx, dy, w, h = Math.round(w * 0.74)) => {
    const r = await page.evaluate((sel, text) => {
        const e = [...document.querySelectorAll(sel)].find((n) => n.offsetParent && n.textContent.replace(/\s+/g, ' ').trim().startsWith(text));
        if (!e) return null;
        e.scrollIntoView({ block: 'center' });
        const b = e.getBoundingClientRect();
        return { x: b.left + scrollX, y: b.top + scrollY };
    }, sel, text);
    if (!r) { console.log('MISS', name); return; }
    await sleep(400);
    await page.screenshot({ path: `${OUT}/${name}.png`, clip: { x: r.x + dx, y: r.y + dy, width: w, height: h } });
    console.log('ok', name);
};

await go('/imports');
const input = await page.waitForSelector('input[type=file]');
await input.uploadFile('/Users/zxc/Documents/eoip/public/samples/daily_sales.xlsx');
await sleep(500);
await clickText('Unggah & lanjut');
await page.waitForFunction(() => document.body.innerText.includes('Pratinjau data mentah'));
await sleep(800);
await clickText('Format B');
await sleep(1800); await clean();
await zoom('mapping', 'div,h2,h3,p', 'Mapping kolom', -14, -14, 470);

await go('/imports/3?tab=issues');
await zoom('errors', 'th', 'Keterangan', -16, -12, 560);

await go('/dashboard');
{ const rec = await page.screencast({ path: '/private/tmp/claude-501/s/591697838985/scratchpad/tmp.webm' }); await page.evaluate(() => window.dispatchEvent(new Event('resize'))); await sleep(3000); await zoom('dashboard', 'p,div,span', 'Total penjualan', -22, -22, 760, 300); await rec.stop(); }

await go('/workflow-runs');
await zoom('notif', 'th', 'Workflow', -12, -12, 600);

await go('/reports?type=monthly_management&preview=1');
await zoom('report', 'button', 'Pratinjau', -380, -50, 600);

await go('/admin/audit-logs');
await zoom('audit', 'td', 'generate', -12, -14, 600);
await browser.close();
