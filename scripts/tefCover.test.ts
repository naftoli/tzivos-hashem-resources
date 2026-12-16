/**
 * Biur Tefillah covers: the page has a Covers item, the grade cards are unchanged,
 * and each cover is the first page of that grade's PDF.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';
import { biurCoversHtml, coverPdfFromBook, gradePdfPath, TEF_GRADES } from '../src/lib/tefCover.ts';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const campaign = JSON.parse(readFileSync(resolve(root, 'src/data/pages/campaign.json'), 'utf8')) as {
  cBiurTefillah: string;
};
const html = campaign.cBiurTefillah;
const tef = JSON.parse(readFileSync(resolve(root, 'src/data/static/TEFPDF.json'), 'utf8')) as Record<string, string>;
const covers = biurCoversHtml();

assert.equal(html.split(covers).length - 1, 1, 'the page has the Covers item once');
assert.ok(html.indexOf('class="btgrid"') < html.indexOf(covers), 'Covers sits after the grade cards');
assert.ok(
  html.indexOf(covers) < html.indexOf('PDF links open once the files are hosted alongside the site.'),
  'the existing PDF note stays after Covers',
);
assert.equal(html.split('data-tefview=').length - 1, 8);
assert.equal(html.split('data-tefpdf=').length - 1, 8);
assert.equal(html.split('>View Pages</button>').length - 1, 8);
assert.equal(html.split('>Open PDF</button>').length - 1, 8);
assert.equal(Object.keys(tef).length, TEF_GRADES.length);

for (const g of TEF_GRADES) {
  const card =
    `<div class="btcard"><img class="btcover" data-img="tef_${g.slug}" alt="${g.label} cover" loading="lazy">` +
    `<div class="bt-in"><div class="bt-g">${g.label}</div><div class="bt-acts">` +
    `<button class="bt-btn" data-tefview="${g.slug}">View Pages</button>` +
    `<button class="bt-btn bt-pdf" data-tefpdf="${g.slug}">Open PDF</button></div></div></div>`;
  assert.ok(html.includes(card), `${g.label} card is unchanged`);
  assert.equal(tef[g.slug], gradePdfPath(g.slug), `${g.slug} still opens the grade PDF`);
  assert.ok(covers.includes(`<option value="${g.slug}">${g.label}</option>`));

  const book = readFileSync(resolve(root, 'public', gradePdfPath(g.slug)));
  const bookDoc = await getDocument({ data: new Uint8Array(book), disableWorker: true }).promise;
  assert.ok(bookDoc.numPages > 1, `${g.slug} book has more than the cover`);
  const cover = await coverPdfFromBook(book);
  assert.ok(cover.subarray(0, 5).every((b, i) => b === '%PDF-'.charCodeAt(i)), `${g.slug} cover is a PDF`);
  const coverDoc = await getDocument({ data: new Uint8Array(cover), disableWorker: true }).promise;
  assert.equal(coverDoc.numPages, 1, `${g.slug} cover is only the first page`);
  const text = (await (await coverDoc.getPage(1)).getTextContent()).items
    .map((item) => ('str' in item ? item.str : ''))
    .join(' ')
    .replace(/\s+/g, '');
  assert.ok(text.includes(g.label.replace(/\s+/g, '')), `${g.slug} cover is that grade's page, not a new design`);
  assert.ok(text.includes('WEISSEDITION') || text.includes('ביאור'), `${g.slug} cover text comes from the book`);
}

console.log('tef covers ok');
