import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
const D = '/Users/zxc/Documents/eoip/demo-video/short';
const scenes = JSON.parse(fs.readFileSync(`${D}/scenes.json`, 'utf8'));
const dur = (id) => parseFloat(execFileSync('ffprobe', ['-v','error','-show_entries','format=duration','-of','csv=p=0',`${D}/audio/${id}.aiff`]).toString());
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
fs.mkdirSync(`${D}/clips`, { recursive: true });
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, defaultViewport: { width: 1080, height: 1920 }, args: ['--allow-file-access-from-files'] });
const p = await b.newPage();
for (const s of scenes) {
  s.dur = dur(s.id) + (s.kind === 'cta' ? 1.6 : 0.35);
  await p.goto('about:blank');
  await p.goto(`file://${D}/card.html?id=${s.id}#${encodeURIComponent(JSON.stringify(s))}`, { waitUntil: 'networkidle0' });
  await p.evaluate(() => document.getAnimations().forEach((a) => { a.currentTime = 0; }));
  const rec = await p.screencast({ path: `${D}/clips/${s.id}.webm` });
  await sleep(s.dur * 1000 + 400);
  await rec.stop();
  fs.writeFileSync(`${D}/clips/${s.id}.len`, String(s.dur));
  console.log('ok', s.id, s.dur.toFixed(2));
}
await b.close();
