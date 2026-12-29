import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
const D = '/Users/zxc/Documents/eoip/demo-video/short';
const scenes = JSON.parse(fs.readFileSync(`${D}/scenes.json`, 'utf8'));
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, defaultViewport: { width: 1080, height: 1920 }, args: ['--allow-file-access-from-files'] });
const p = await b.newPage();
fs.mkdirSync(`${D}/stills`, { recursive: true });
for (const s of scenes) {
  s.dur = 2.5;
  await p.goto(`file://${D}/card.html?id=${s.id}#${encodeURIComponent(JSON.stringify(s))}`, { waitUntil: 'networkidle0' });
  await new Promise((r) => setTimeout(r, 2200));
  await p.screenshot({ path: `${D}/stills/${s.id}.jpg`, type: 'jpeg', quality: 80 });
}
await b.close();
