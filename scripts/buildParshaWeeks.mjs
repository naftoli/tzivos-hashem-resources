// Writes admin/database/data/parshaWeeks.json: the Sunday of each week => [English name, Hebrew name].
// The names are the ones the site shows for that week. Run it again after changing DATETBL.json.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const days = JSON.parse(read('src/data/static/DATETBL.json'));
const yomTov = JSON.parse(read('src/data/static/DATEYT.json'));

// The Yom Tov names live in hebrewWeek.ts, and every Parsha's Hebrew name is on the Date › Parsha page.
const yomTovHebrew = Object.fromEntries(
  [...read('src/lib/hebrewWeek.ts').matchAll(/^ {2}(?:'([^']+)'|(\w+)): '([^']+)',$/gm)].map((m) => [m[1] ?? m[2], m[3]]),
);
const pageHebrew = Object.fromEntries(
  [...JSON.parse(read('src/data/pages/date.json')).dParsha.matchAll(/data-go="(dp\w+)"><b>([^<]+)<\/b>/g)].map((m) => [m[1], m[2]]),
);

const weeks = {};
for (const [date, day] of Object.entries(days).sort()) {
  const at = new Date(`${date}T00:00:00Z`);
  if (at.getUTCDay() !== 6) continue;
  at.setUTCDate(at.getUTCDate() - 6);
  const holiday = yomTov[date]?.nm;
  const english = day.pe || holiday;
  // DATETBL has no Hebrew for names like Va'eira, and points them at the Parsha list instead of their page
  const page = day.sl && day.sl !== 'dParsha' ? day.sl : `dp${day.pe.replace(/\W/g, '')}`;
  const hebrew = day.pe ? day.ph || pageHebrew[page] : yomTovHebrew[holiday];
  if (!english || !hebrew) throw new Error(`No name for the week of ${date}`);
  weeks[at.toISOString().slice(0, 10)] = [english, hebrew];
}

const rows = Object.entries(weeks).map(([week, names]) => `  ${JSON.stringify(week)}: ${JSON.stringify(names)}`);
fs.writeFileSync(path.join(root, 'admin/database/data/parshaWeeks.json'), `{\n${rows.join(',\n')}\n}\n`);
console.log(`${rows.length} weeks`);
