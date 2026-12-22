import assert from 'node:assert/strict';
import { isPdfjsWasm, pdfDownloadName, pdfjsWasmCandidates, pdfViewerTopHtml } from '../src/lib/pdfViewer.ts';

const plain = pdfViewerTopHtml(false);
assert.equal(plain.includes('pdfv-x'), true);
assert.equal(plain.includes('>Close<'), true);
assert.equal(plain.includes('pdfv-dl'), false);
assert.equal(plain.includes('pdfv-wa'), false);
assert.equal(plain.includes('Share with WhatsApp'), false);

const rally = pdfViewerTopHtml(true);
assert.equal(rally.includes('pdfv-dl'), true);
assert.equal(rally.includes('pdfv-wa'), true);
assert.equal(rally.includes('pdfv-x'), true);
assert.equal(rally.includes('&#11015;'), true);
assert.equal(rally.includes('M17.5 14.4'), true);

assert.equal(pdfDownloadName(''), 'sicha.pdf');
assert.equal(pdfDownloadName('   '), 'sicha.pdf');
assert.equal(pdfDownloadName('Week 17'), 'Week 17.pdf');
assert.equal(pdfDownloadName('Week 17.pdf'), 'Week 17.pdf');
assert.equal(pdfDownloadName('A/B:C', 'English'), 'A B C — English.pdf');
assert.equal(pdfDownloadName('שיחה לצבאות ה׳', 'אידיש'), 'שיחה לצבאות ה׳ — אידיש.pdf');

assert.deepEqual(pdfjsWasmCandidates('/resources/site/dist/'), [
  '/resources/site/dist/assets/build/pdfjs/',
  '/resources/site/dist/pdfjs/',
]);
assert.deepEqual(pdfjsWasmCandidates('/'), ['/assets/build/pdfjs/', '/pdfjs/']);
assert.equal(isPdfjsWasm(new Uint8Array([0x00, 0x61, 0x73, 0x6d, 0x01])), true);
assert.equal(isPdfjsWasm(new TextEncoder().encode('<!doctype html>')), false);

console.log('pdf viewer ok');
