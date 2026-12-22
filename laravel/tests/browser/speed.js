/*
 * Measures how smooth a page scrolls in a normal Chrome window: time per frame, dropped frames, and where the time goes.
 *   node tests/browser/speed.js <chrome> <site address> <file with a preview token> <paths,comma> [headless]
 * Needs Node 22 or newer. It uses its own empty Chrome profile and removes it at the end.
 */
'use strict';
const { spawn } = require('child_process'), fs = require('fs'), os = require('os'), path = require('path');
const nap = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const [,, chrome, base, tok, paths, mode] = process.argv, dir = fs.mkdtempSync(path.join(os.tmpdir(), 'rd-speed-'));
  const p = spawn(chrome, ['--remote-debugging-port=0', '--user-data-dir=' + dir, '--no-first-run', '--no-default-browser-check', '--start-maximized', ...(mode ? ['--headless=new', '--no-sandbox', '--window-size=1280,700'] : []), 'about:blank'], { stdio: 'ignore' });
  let port; for (let i = 0; i < 100 && !port; i++) { await nap(200); try { port = fs.readFileSync(path.join(dir, 'DevToolsActivePort'), 'utf8').split('\n')[0]; } catch {} }
  const dial = async url => { const ws = new WebSocket(url); await new Promise(r => ws.onopen = r); let id = 0; const w = new Map(), on = {}; ws.onmessage = m => { const d = JSON.parse(m.data); if (d.id) { w.get(d.id)(d); w.delete(d.id); } else on[d.method]?.(d.params); }; return { on, send: (method, params = {}) => new Promise(r => { w.set(++id, d => r(d.result || d)); ws.send(JSON.stringify({ id, method, params })); }) }; };
  const B = await dial((await (await fetch(`http://127.0.0.1:${port}/json/version`)).json()).webSocketDebuggerUrl);
  const g = (await B.send('SystemInfo.getInfo')).gpu; console.log('GPU', g?.devices?.map(d => d.deviceString).join(' + '), JSON.stringify(g?.featureStatus && { canvas: g.featureStatus['2d_canvas'], compositing: g.featureStatus.gpu_compositing, raster: g.featureStatus.rasterization }));
  const T = await dial((await (await fetch(`http://127.0.0.1:${port}/json`)).json()).find(x => x.type === 'page').webSocketDebuggerUrl);
  const run = async e => (await T.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true })).result?.value;
  await T.send('Page.enable');
  const go = async u => { const load = new Promise(r => T.on['Page.loadEventFired'] = r); const s = Date.now(); await T.send('Page.navigate', { url: base + u }); await load; return Date.now() - s; };
  await go('/preview/' + fs.readFileSync(tok, 'utf8').trim());
  console.log('window', await run(`innerWidth+'x'+innerHeight+' dpr '+devicePixelRatio`));
  for (const u of paths.split(',')) {
    const load = await go(u); await nap(3200);
    const nav = await run(`new Promise(r=>{const n=performance.getEntriesByType('navigation')[0],f=performance.getEntriesByName('first-contentful-paint')[0];new PerformanceObserver(l=>r({server:Math.round(n.responseStart),firstPaint:Math.round(f?.startTime||0),biggestPaint:Math.round(l.getEntries().at(-1).startTime)})).observe({type:'largest-contentful-paint',buffered:true});setTimeout(()=>r({server:Math.round(n.responseStart),firstPaint:Math.round(f?.startTime||0)}),500)})`);
    const ev = []; T.on['Tracing.dataCollected'] = d => ev.push(...d.value);
    await T.send('Tracing.start', { transferMode: 'ReportEvents', traceConfig: { includedCategories: ['devtools.timeline', 'disabled-by-default-devtools.timeline', 'disabled-by-default-devtools.timeline.frame', 'devtools.timeline.frame', 'gpu', 'toplevel'], excludedCategories: ['*'] } });
    await run(`window.__f=[];window.__go=true;(function f(l){requestAnimationFrame(n=>{__f.push([n-l,scrollY]);if(__go)f(n)})})(performance.now());1`);
    const h = await run('document.documentElement.scrollHeight-innerHeight'), W = await run('innerWidth'), H = await run('innerHeight');
    for (let y = 0; y < Math.min(h, 6500); y += 100) { T.send('Input.dispatchMouseEvent', { type: 'mouseWheel', x: W / 2, y: H / 2, deltaX: 0, deltaY: 100 }); await nap(80); }
    await nap(700); const f = (await run('__go=false;__f')).slice(2);
    const end = new Promise(r => T.on['Tracing.tracingComplete'] = r); await T.send('Tracing.end'); await end;
    const s = f.map(x => x[0]).sort((a, b) => a - b), q = k => +s[Math.floor(s.length * k)].toFixed(1), n = k => ev.filter(e => e.name === k).length;
    console.log('\n' + u, JSON.stringify({ load, ...nav, seconds: +(s.reduce((a, b) => a + b, 0) / 1000).toFixed(1), median: q(.5), p95: q(.95), worst: +s.at(-1).toFixed(0), over33: s.filter(x => x > 34).length, frames: s.length, drawn: n('DrawFrame'), dropped: n('DroppedFrame') }));
    const bins = {}; f.forEach(([t, y]) => (bins[Math.floor(y / 600) * 600] ||= []).push(t)); console.log('  frame ms by scroll position (median/worst):', Object.entries(bins).map(([k, v]) => { v.sort((a, b) => a - b); return k + ':' + v[v.length >> 1].toFixed(0) + '/' + v.at(-1).toFixed(0); }).join(' '));
    const sum = {}; ev.filter(e => e.ph === 'X' && e.dur).forEach(e => { const o = sum[e.name] ||= [0, 0, 0]; o[0] += e.dur / 1000; o[1]++; o[2] = Math.max(o[2], e.dur / 1000); });
    console.log('  work (total ms, count, longest):', ['FunctionCall', 'UpdateLayoutTree', 'Layout', 'PrePaint', 'Paint', 'Layerize', 'Commit', 'RasterTask', 'ImageDecodeTask', 'Decode Image', 'GPUTask', 'RunTask', 'ThreadControllerImpl::RunTask'].filter(k => sum[k]).map(k => `${k} ${sum[k][0].toFixed(0)},${sum[k][1]},${sum[k][2].toFixed(0)}`).join(' | '));
  }
  p.kill(); await nap(800); try { fs.rmSync(dir, { recursive: true, force: true }); } catch {} process.exit();
})();
