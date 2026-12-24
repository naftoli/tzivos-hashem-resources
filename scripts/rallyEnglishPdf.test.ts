/** Every stored English rally article has a PDF in public/rally-english with the same words. */
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseHTML } from 'linkedom';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';
import { rallyEnglishPdfHref } from '../src/lib/sichosPdf.ts';

const built = { dev: false, baseUrl: '/resources/site/dist/' };
assert.equal(rallyEnglishPdfHref('sie-2518358', { dev: true }), '/rally-english/sie-2518358.pdf');
assert.equal(
  rallyEnglishPdfHref('sie-2518358', { ...built, hostname: 'localhost' }),
  '/resources/site/dist/rally-english/sie-2518358.pdf',
);
for (const hostname of ['mashpia.com', 'tzivoshashem.com']) {
  assert.equal(
    rallyEnglishPdfHref('sie-2518358', { ...built, hostname }),
    '/resources/site/public/rally-english/sie-2518358.pdf',
  );
}

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const data = resolve(root, 'admin/database/data');
const pdfs = resolve(root, 'public/rally-english');
const map = JSON.parse(readFileSync(resolve(data, 'rally-articles.json'), 'utf8')) as Record<string, string>;
const keys = Object.values(map).filter((key) => !key.startsWith('file:'));

assert.deepEqual(readdirSync(pdfs).sort(), keys.map((key) => `${key}.pdf`).sort(), 'one PDF for each article');

/** Page numbers sit in the bottom margin, below this many points. */
const FOOTER = 60;
// Hebrew words, and the quotes and brackets beside them, come out of a PDF in drawing order. They are left out here.
const letters = (text: string) => text.replace(/[\s\u0590-\u05ff"'“”‘’()[\],.]+/g, '');

for (const key of keys) {
  const { document } = parseHTML(`<main>${readFileSync(resolve(data, 'rally-articles', `${key}.html`), 'utf8')}</main>`);
  // The browser prints these numbers. They are not in the article's text.
  document.querySelectorAll('ol').forEach((list) => {
    Array.from(list.children).forEach((item, i) => item.prepend(`${i + 1}.`));
  });
  const words = letters(document.querySelector('main')!.textContent ?? '');
  assert.ok(words.length > 1000, `${key} has its article`);

  const task = getDocument({ data: new Uint8Array(readFileSync(resolve(pdfs, `${key}.pdf`))), verbosity: 0 });
  const doc = await task.promise;
  let text = '';
  for (let n = 1; n <= doc.numPages; n++) {
    const { items } = await (await doc.getPage(n)).getTextContent();
    for (const item of items) if ('str' in item && item.transform[5] > FOOTER) text += item.str;
  }
  await task.destroy();
  assert.ok(letters(text).endsWith(words), `${key}.pdf has the article's exact words. Run scripts/buildRallyEnglishPdfs.mjs`);
}

console.log(`rally english pdfs ok (${keys.length})`);
