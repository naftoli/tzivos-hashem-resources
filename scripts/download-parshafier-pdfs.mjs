/**
 * Puts the 78 Parshafier Print PDFs into the server's hisk/ folder, under the
 * names the site links to. The PDFs are not in git; the names, sizes and Dropbox
 * links are in parshafier-pdfs.json, from the team's spreadsheet.
 *
 *   node scripts/download-parshafier-pdfs.mjs <hisk folder>
 *   node scripts/download-parshafier-pdfs.mjs <hisk folder> --check     only report, download nothing
 *   node scripts/download-parshafier-pdfs.mjs <hisk folder> --replace   also replace files of another size
 *
 * Needs Node 18 or newer and nothing else. It can be repeated: a file that is
 * already there is skipped, and one of another size is left alone and listed.
 */
import { existsSync } from 'node:fs';
import { mkdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const TRIES = 3;
const flags = process.argv.slice(2).filter((arg) => arg.startsWith('--'));
const [folder, ...extra] = process.argv.slice(2).filter((arg) => !arg.startsWith('--'));
const unknown = flags.filter((flag) => !['--check', '--replace'].includes(flag));
if (!folder || extra.length || unknown.length) {
  console.error('Usage: node download-parshafier-pdfs.mjs <hisk folder> [--check] [--replace]');
  process.exit(2);
}
const check = flags.includes('--check');
const replace = flags.includes('--replace');

const manifest = JSON.parse(await readFile(fileURLToPath(new URL('./parshafier-pdfs.json', import.meta.url)), 'utf8'));
const target = resolve(folder);

async function download({ file, url, bytes }) {
  const link = new URL(url);
  link.searchParams.set('dl', '1');
  const response = await fetch(link, { redirect: 'follow' });
  if (!response.ok) throw new Error(`Dropbox answered ${response.status}`);
  const data = Buffer.from(await response.arrayBuffer());
  if (data.subarray(0, 5).toString('latin1') !== '%PDF-') throw new Error('Dropbox did not send a PDF');
  if (data.length !== bytes) throw new Error(`got ${data.length} bytes, expected ${bytes}`);
  const part = join(target, `${file}.part`);
  try {
    await writeFile(part, data);
    await rename(part, join(target, file));
  } catch (error) {
    await rm(part, { force: true });
    throw error;
  }
}

if (!check) await mkdir(target, { recursive: true });

const missing = [];
const different = [];
const failed = [];
let there = 0;
let saved = 0;

for (const item of manifest) {
  const path = join(target, item.file);
  if (existsSync(path)) {
    const { size } = await stat(path);
    if (size === item.bytes) {
      there += 1;
      continue;
    }
    if (check || !replace) {
      different.push(`${item.file} (${size} bytes, expected ${item.bytes})`);
      continue;
    }
  } else if (check) {
    missing.push(item.file);
    continue;
  }
  for (let attempt = 1; ; attempt += 1) {
    try {
      await download(item);
      saved += 1;
      console.log(`saved ${item.file}`);
      break;
    } catch (error) {
      if (attempt === TRIES) {
        failed.push(`${item.file}: ${error.message}`);
        break;
      }
      await new Promise((done) => setTimeout(done, attempt * 2000));
    }
  }
}

const list = (title, lines) => lines.length && console.log(`${title}\n${lines.map((line) => `  ${line}`).join('\n')}`);
list('Missing:', missing);
list('Another size, left as they are (use --replace to replace them):', different);
list('Failed (run it again):', failed);
console.log(`${target}: ${there} already there, ${saved} saved, ${missing.length + different.length + failed.length} to look at, ${manifest.length} in all.`);
if (missing.length || different.length || failed.length) process.exit(1);
