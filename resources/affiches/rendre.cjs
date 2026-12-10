const { chromium } = require('playwright');
(async () => {
  const [, , html, png, dsf] = process.argv;
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 794, height: 1123 }, deviceScaleFactor: parseFloat(dsf || '1') });
  await p.goto('file://' + html); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  await p.screenshot({ path: png });
  const zones = await p.evaluate(() => [...document.querySelectorAll('[id^=zone-]')].map(e => { const r = e.getBoundingClientRect(); const mm = v => +(v * 25.4 / 96).toFixed(2); return [e.id, mm(r.left), mm(r.top), mm(r.width), mm(r.height)]; }));
  console.log(JSON.stringify(zones));
  await b.close();
})();
