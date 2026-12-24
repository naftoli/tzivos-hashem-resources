/**
 * Makes `public/rally-english/<article>.pdf` from the stored English rally articles
 * (`admin/database/data/rally-articles/`). Only the layout is added here: the rally's
 * Hebrew title above the article, and page numbers. The words are the article's own.
 *
 * Run it again after adding or correcting an article:
 *   node scripts/buildRallyEnglishPdfs.mjs            every article
 *   node scripts/buildRallyEnglishPdfs.mjs sie-123    only that one
 *
 * Needs Google Chrome (or CHROME=/path/to/chrome) and the Noto Serif and Noto Serif Hebrew fonts.
 * `npm test` checks that every article has a PDF with the same words.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const data = join(root, 'admin/database/data');
const out = join(root, 'public/rally-english');
const chrome = process.env.CHROME || 'google-chrome';

const readJson = (file) => JSON.parse(readFileSync(join(data, file), 'utf8'));
const escapeHtml = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

const css = `
@page { size: letter; margin: 0.95in 1in 0.9in;
  @bottom-center { content: counter(page) " / " counter(pages); font: 9pt "Noto Serif", serif; color: #666; } }
html { font: 11.5pt/1.6 "Noto Serif", "Noto Serif Hebrew", serif; font-variant-ligatures: none; color: #1a1a1a; }
body { margin: 0; }
header { text-align: center; border-bottom: 1px solid #b9b9b9; padding-bottom: 16pt; margin-bottom: 18pt; }
header .rally { font: 700 14pt/1.5 "Noto Serif Hebrew", "Noto Serif", serif; color: #444; margin: 0 0 8pt; text-wrap: balance; }
header h2 { font-size: 18pt; line-height: 1.35; margin: 0; text-wrap: balance; }
h3 { font-size: 13pt; text-align: center; margin: 18pt 0 8pt; break-after: avoid; }
p { margin: 0 0 9pt; orphans: 3; widows: 3; }
blockquote { margin: 0 0 9pt 24pt; }
sup { font-size: 0.68em; line-height: 0; }
.break { text-align: center; break-after: avoid; }
.part { break-after: avoid; }
.note { font-size: 9.5pt; line-height: 1.5; margin-bottom: 5pt; }
p:not(.note) + .note { margin-top: 20pt; padding-top: 10pt; border-top: 1px solid #b9b9b9; }
.credit { break-before: avoid; margin-top: 20pt; padding-top: 8pt; border-top: 1px solid #b9b9b9; font-size: 9.5pt; color: #555; }
`;

function pageHtml(article, rallyTitle) {
  const heading = article.match(/^\s*(<h2>[\s\S]*?<\/h2>)/);
  if (!heading) throw new Error(`"${rallyTitle}": the article does not start with its title`);
  const body = article
    .slice(heading[0].length)
    .replace(/<p>(\s*\*[\s*]*)<\/p>/g, '<p class="break">$1</p>')
    .replace(/<p>(?=<(b|strong)>[^<]*<\/\1>\s*<\/p>)/g, '<p class="part">')
    .replace(/<p>(?=<sup>)/g, '<p class="note">')
    // Keeps a number or bracket after a Hebrew word on the correct side of it
    .replace(/[\u0590-\u05ff]+(?:[\s"'“”]+[\u0590-\u05ff]+)*/g, '<bdi>$&</bdi>')
    .replace(/<p>(?=A free translation from a talk[^<]*<\/p>\s*$)/, '<p class="credit">');
  const title = heading[1].replace(/<br\s*\/?>/g, ' — ').replace(/<[^>]+>/g, '');
  return `<!doctype html><html lang="en"><head><meta charset="utf-8"><title>${title}</title><style>${css}</style></head>
<body><header><p class="rally" dir="rtl" lang="he">${escapeHtml(rallyTitle)}</p>${heading[1]}</header>${body}</body></html>`;
}

const rallies = readJson('rallies.json').flatMap((week) => week.sichos);
const only = process.argv.slice(2);
const work = mkdtempSync(join(tmpdir(), 'rally-english-'));
mkdirSync(out, { recursive: true });
let made = 0;
try {
  for (const [href, key] of Object.entries(readJson('rally-articles.json'))) {
    if (key.startsWith('file:') || (only.length > 0 && !only.includes(key))) continue;
    const rally = rallies.find((one) => one.links.some((link) => link.href === href));
    if (!rally) throw new Error(`${key} is not linked from a rally`);
    const page = join(work, `${key}.html`);
    writeFileSync(page, pageHtml(readFileSync(join(data, 'rally-articles', `${key}.html`), 'utf8'), rally.title));
    execFileSync(
      chrome,
      [
        '--headless',
        '--disable-gpu',
        '--no-sandbox',
        `--user-data-dir=${join(work, 'profile')}`,
        '--no-pdf-header-footer',
        `--print-to-pdf=${join(out, `${key}.pdf`)}`,
        pathToFileURL(page).href,
      ],
      { stdio: 'pipe' },
    );
    made++;
  }
} finally {
  rmSync(work, { recursive: true, force: true, maxRetries: 5 });
}
console.log(`${made} English rally PDFs in public/rally-english`);
