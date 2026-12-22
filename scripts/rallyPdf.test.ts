/**
 * Rally sicha PDFs are JBIG2 scans. Without the pdf.js decoder they paint as a
 * blank white page; with the decoder the sicha text is visible.
 */
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createCanvas } from '@napi-rs/canvas';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const pdfPath = resolve(root, 'admin/rally-files/1hLiHTS7YxwchlVzBgK4T_4IQCxWKs6CA.pdf');
const wasmDir = resolve(root, 'public/pdfjs');
const decoderFiles = [
  'jbig2.wasm',
  'jbig2_nowasm_fallback.js',
  'openjpeg.wasm',
  'openjpeg_nowasm_fallback.js',
  'qcms_bg.wasm',
];

assert.equal(existsSync(pdfPath), true, 'Week 15 Yiddish sicha PDF is in the repo');
const pdf = readFileSync(pdfPath);
assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
assert.ok(pdf.includes(Buffer.from('/JBIG2Decode')), 'the sicha PDF is a JBIG2 scan');

for (const name of decoderFiles) {
  assert.equal(existsSync(resolve(wasmDir, name)), true, `${name} is in public/pdfjs`);
}

async function renderFirstPage(wasmUrl: string | null): Promise<number> {
  const opts: { data: Uint8Array; disableWorker: boolean; wasmUrl?: string } = {
    data: new Uint8Array(pdf),
    disableWorker: true,
  };
  if (wasmUrl) opts.wasmUrl = wasmUrl;
  const task = getDocument(opts);
  const doc = await task.promise;
  const page = await doc.getPage(1);
  const viewport = page.getViewport({ scale: 1 });
  const canvas = createCanvas(Math.floor(viewport.width), Math.floor(viewport.height));
  const ctx = canvas.getContext('2d');
  await page.render({ canvasContext: ctx, viewport, canvas }).promise;
  const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
  let ink = 0;
  for (let i = 0; i < pixels.length; i += 4) {
    if (pixels[i] < 250 || pixels[i + 1] < 250 || pixels[i + 2] < 250) ink++;
  }
  await task.destroy();
  return ink;
}

const blank = await renderFirstPage(null);
assert.equal(blank, 0, 'without the JBIG2 decoder the sicha page is blank');

const drawn = await renderFirstPage(`${wasmDir}/`);
assert.ok(drawn > 1000, `with the decoder the sicha page has visible ink (${drawn} pixels)`);

const distBuild = resolve(root, 'dist/assets/build/pdfjs/jbig2.wasm');
const distPublic = resolve(root, 'dist/pdfjs/jbig2.wasm');
if (existsSync(resolve(root, 'dist/index.html'))) {
  assert.equal(existsSync(distBuild), true, 'the production build copies jbig2.wasm next to the hashed assets');
  assert.equal(existsSync(distPublic), true, 'the production build still copies public/pdfjs');
}

console.log('rally pdf ok');
