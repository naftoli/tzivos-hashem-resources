// Derives the small, always-bundled page metadata (id -> branch, and the
// altcrumb branch for the ~121 date "issue" pages reachable from Campaign) from
// the extracted page bundles. Run this whenever the page bundles change:
//   node scripts/genPageMeta.mjs
// The HTML bodies themselves are loaded on demand (see src/data/pageBodies.ts);
// this file is what stays in the initial chunk so routing resolves synchronously.
// Also writes sichaFeatures.json: which feature pages each sicha is on, for the links on the sicha's library page.
import { readFileSync, writeFileSync } from 'fs';
import { fileURLToPath } from 'url';
import { dirname, resolve } from 'path';

const here = dirname(fileURLToPath(import.meta.url));
const pagesDir = resolve(here, '../src/data/pages');
const BRANCHES = ['home', 'date', 'campaign', 'rally', 'promotions', 'chitas'];
const ALTCRUMB_RE = /<template class="altcrumb" data-branch="([^"]+)"/;

const readData = (file) => JSON.parse(readFileSync(resolve(here, '../src/data', file), 'utf8'));
const mappedPages = readData('featureSichos.json').pages;

/** `DRRTK vol. 4, p. 32-34.pdf` and `DRRTK vol 4 - p 32-34.pdf` are the same PDF. */
function sichaKey(name) {
  const m = /(DRRTK|TRSTC)\D*(\d+)\D+([\d-]+)/i.exec(name);
  return m ? `${m[1].toUpperCase()} ${m[2]} ${m[3]}` : '';
}

const sichaByKey = new Map();
for (const sicha of readData('sichosCatalog.json').sichos) {
  for (const file of [sicha.yFile, sicha.eFile]) if (file) sichaByKey.set(sichaKey(file), sicha.pageId);
}

const issueOf = new Map(readData('static/SIDX.json').map((e) => [e.g, /Hachayol #\d+/.exec(e.k ?? '')?.[0]]));

/** The sichos sheet decides which sichos a page has. A page it does not list keeps the ones it links itself. */
function sichosOnPage(id, html) {
  if (mappedPages[id]) return mappedPages[id].filter((p) => !p.missing).map((p) => p.pageId);
  const links = [...html.matchAll(/href="[^"]*sichos\/([^"]+)"/g)];
  return links.map((m) => sichaByKey.get(sichaKey(decodeURIComponent(m[1])))).filter(Boolean);
}

function textOf(html, pattern) {
  return (pattern.exec(html)?.[1] ?? '')
    .replace(/<[^>]+>/g, '')
    .replace(/&quot;/g, '"')
    .replace(/&#0?39;/g, "'")
    .replace(/&amp;/g, '&')
    .trim();
}

const sichaFeatures = {};
const branch = {};
const altCrumb = {};
for (const b of BRANCHES) {
  const bundle = JSON.parse(readFileSync(resolve(pagesDir, `${b}.json`), 'utf8'));
  for (const [id, html] of Object.entries(bundle)) {
    branch[id] = b;
    const m = ALTCRUMB_RE.exec(html);
    if (m) altCrumb[id] = m[1];
    // The Hiskashrus copy of a Yom Tov issue. The sicha already lists the original.
    if (/^hkyt\d/.test(id)) continue;
    for (const sicha of new Set(sichosOnPage(id, html))) {
      (sichaFeatures[sicha] ??= []).push({
        id,
        title: textOf(html, /<h1[^>]*>([\s\S]*?)<\/h1>/),
        context: [textOf(html, /class="ribbon[^"]*">([\s\S]*?)<\/span>/), textOf(html, /class="chip">([\s\S]*?)<\/span>/), issueOf.get(id)]
          .filter(Boolean)
          .join(' · '),
      });
    }
  }
}

const out = resolve(here, '../src/data/static/pageMeta.json');
writeFileSync(out, JSON.stringify({ branch, altCrumb }));
console.error(
  `pageMeta.json: ${Object.keys(branch).length} pages, ${Object.keys(altCrumb).length} altcrumbs, ` +
    `${(readFileSync(out).length / 1024).toFixed(1)} KB`,
);
writeFileSync(resolve(here, '../src/data/static/sichaFeatures.json'), JSON.stringify(sichaFeatures));
