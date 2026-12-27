import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { mock } from 'node:test';
import { parseHTML } from 'linkedom';
import { createServer } from 'vite';

const root = resolve(import.meta.dirname, '..');
const read = (path: string) => JSON.parse(readFileSync(resolve(root, path), 'utf8'));

const days = read('src/data/static/DATETBL.json') as Record<string, { pe: string; ph: string; sl: string }>;
const yomTov = read('src/data/static/DATEYT.json') as Record<string, { nm: string; sl: string }>;
const hebrewDays = read('src/data/static/DATEHD.json') as Record<string, string>;
const pages = read('src/data/pages/date.json') as Record<string, string>;
const adminWeeks = read('admin/database/data/parshaWeeks.json') as Record<string, [string, string]>;

/** English name => [Hebrew name, the Parsha's page]. Written out here so a wrong name in the calendar cannot pass. */
const PARSHAS: Record<string, [string, string]> = {
  Bereishis: ['בְּרֵאשִׁית', 'dpBereishis'],
  Noach: ['נֹחַ', 'dpNoach'],
  'Lech Lecha': ['לֶךְ לְךָ', 'dpLechLecha'],
  Vayeira: ['וַיֵּרָא', 'dpVayeira'],
  'Chayei Sarah': ['חַיֵּי שָׂרָה', 'dpChayeiSara'],
  Toldos: ['תּוֹלְדוֹת', 'dpToldos'],
  Vayeitzei: ['וַיֵּצֵא', 'dpVayeitzei'],
  Vayishlach: ['וַיִּשְׁלַח', 'dpVayishlach'],
  Vayeishev: ['וַיֵּשֶׁב', 'dpVayeishev'],
  Mikeitz: ['מִקֵּץ', 'dpMikeitz'],
  Vayigash: ['וַיִּגַּשׁ', 'dpVayigash'],
  Vayechi: ['וַיְחִי', 'dpVayechi'],
  Shemos: ['שְׁמוֹת', 'dpShemos'],
  "Va'eira": ['וָאֵרָא', 'dpVaeira'],
  Bo: ['בֹּא', 'dpBo'],
  Beshalach: ['בְּשַׁלַּח', 'dpBeshalach'],
  Yisro: ['יִתְרוֹ', 'dpYisro'],
  Mishpatim: ['מִשְׁפָּטִים', 'dpMishpatim'],
  Terumah: ['תְּרוּמָה', 'dpTerumah'],
  Tetzaveh: ['תְּצַוֶּה', 'dpTetzaveh'],
  'Ki Sisa': ['כִּי תִשָּׂא', 'dpKiSisa'],
  Vayakhel: ['וַיַּקְהֵל', 'dpVayakhel'],
  Pekudei: ['פְקוּדֵי', 'dpPekudei'],
  'Vayakhel–Pekudei': ['וַיַּקְהֵל־פְקוּדֵי', 'dpVayakhel'],
  Vayikra: ['וַיִּקְרָא', 'dpVayikra'],
  Tzav: ['צַו', 'dpTzav'],
  Shemini: ['שְׁמִינִי', 'dpShemini'],
  Tazria: ['תַזְרִיעַ', 'dpTazria'],
  Metzora: ['מְצֹרָע', 'dpMetzora'],
  'Tazria–Metzora': ['תַזְרִיעַ־מְצֹרָע', 'dpTazria'],
  'Acharei Mos': ['אַחֲרֵי מוֹת', 'dpAchareiMos'],
  Kedoshim: ['קְדוֹשִׁים', 'dpKedoshim'],
  'Acharei Mos–Kedoshim': ['אַחֲרֵי מוֹת־קְדוֹשִׁים', 'dpAchareiMos'],
  Emor: ['אֱמוֹר', 'dpEmor'],
  Behar: ['בְּהַר', 'dpBehar'],
  Bechukosai: ['בְּחֻקֹּתַי', 'dpBechukosai'],
  'Behar–Bechukosai': ['בְּהַר־בְּחֻקֹּתַי', 'dpBehar'],
  Bamidbar: ['בְּמִדְבַּר', 'dpBamidbar'],
  Nasso: ['נָשֹׂא', 'dpNasso'],
  "Beha'aloscha": ['בְּהַעֲלֹתְךָ', 'dpBehaaloscha'],
  Shelach: ['שְׁלַח', 'dpShelach'],
  Korach: ['קֹרַח', 'dpKorach'],
  Chukas: ['חֻקַּת', 'dpChukasBalak'],
  Balak: ['בָּלָק', 'dpChukasBalak'],
  'Chukas–Balak': ['חֻקַּת־בָּלָק', 'dpChukasBalak'],
  Pinchas: ['פִּינְחָס', 'dpPinchas'],
  'Mattos–Masei': ['מַטּוֹת־מַסְעֵי', 'dpMatosMasei'],
  Devarim: ['דְּבָרִים', 'dpDevarim'],
  "Va'eschanan": ['וָאֶתְחַנַּן', 'dpVaeschanan'],
  Eikev: ['עֵקֶב', 'dpEikev'],
  "Re'eh": ['רְאֵה', 'dpReeh'],
  Shoftim: ['שׁוֹפְטִים', 'dpShoftim'],
  'Ki Seitzei': ['כִּי תֵצֵא', 'dpKiSeitzei'],
  'Ki Savo': ['כִּי תָבוֹא', 'dpKiSavo'],
  'Nitzavim–Vayeilech': ['נִצָּבִים־וַיֵּלֶךְ', 'dpNitzavimVayeilech'],
  Haazinu: ['הַאֲזִינוּ', 'dpHaazinu'],
};

const YOM_TOV: Record<string, string> = {
  'Rosh Hashanah': 'רֹאשׁ הַשָּׁנָה',
  'Yom Kippur': 'יוֹם כִּפּוּר',
  Sukkos: 'סֻכּוֹת',
  'Shemini Atzeres & Simchas Torah': 'שְׁמִינִי עֲצֶרֶת',
  Chanukah: 'חֲנֻכָּה',
  'Tu B’Shvat': 'ט״ו בִּשְׁבָט',
  Purim: 'פּוּרִים',
  Pesach: 'פֶּסַח',
  'Pesach Sheni': 'פֶּסַח שֵׁנִי',
  'Lag B’Omer': 'ל״ג בָּעוֹמֶר',
  Shavuos: 'שָׁבוּעוֹת',
  '15 Av': 'ט״ו בְּאָב',
};

const utc = (date: string) => new Date(`${date}T00:00:00Z`);
const plus = (date: string, n: number) => new Date(utc(date).getTime() + n * 86_400_000).toISOString().slice(0, 10);

// Every day in the calendar, and every week the admin has
const used = new Set<string>();
for (const [date, { pe, ph, sl }] of Object.entries(days)) {
  const shabbos = plus(date, 6 - utc(date).getUTCDay());
  if (days[shabbos]) assert.equal(pe, days[shabbos].pe, `${date} has the Parsha of its Shabbos`);
  if (!pe) {
    assert.deepEqual([ph, sl], ['', ''], `${date} is in a Yom Tov week`);
    if (date === shabbos) assert.ok(YOM_TOV[yomTov[date]?.nm], `Shabbos ${date} is a Yom Tov`);
    continue;
  }
  assert.ok(PARSHAS[pe], `${date}: ${pe} is a known Parsha`);
  assert.deepEqual([ph, sl], PARSHAS[pe], `${date}: ${pe}`);
  used.add(pe);
}
assert.deepEqual(Object.keys(PARSHAS).filter((name) => !used.has(name)), []);
for (const { nm, sl } of Object.values(yomTov)) assert.ok(YOM_TOV[nm] && pages[sl], `${nm} has a Hebrew name and a page`);

const shabbosos = Object.keys(days).filter((date) => utc(date).getUTCDay() === 6);
assert.deepEqual(
  adminWeeks,
  Object.fromEntries(
    shabbosos.map((date) => {
      const name = days[date].pe || yomTov[date].nm;
      return [plus(date, -6), [name, PARSHAS[name]?.[0] ?? YOM_TOV[name]]];
    }),
  ),
  'run node scripts/buildParshaWeeks.mjs',
);

// The Parsha list and the pages it opens
const listed = [...pages.dParsha.matchAll(/data-go="(dp\w+)"><b>([^<]+)<\/b>/g)].map((m) => [m[1], m[2]]);
for (const [name, [hebrew, page]] of Object.entries(PARSHAS)) {
  assert.ok(pages[page], `${name} opens a page`);
  const onList = listed.find(([id]) => id === page)?.[1] ?? '';
  assert.ok(onList === hebrew || onList.split('־').includes(hebrew) || hebrew.split('־').includes(onList), `${name} on the Parsha list`);
}

// Full Year and the month pages: each day opens its Parsha, and each Shabbos has its name
let cells = 0;
for (const [id, html] of Object.entries(pages)) {
  if (!html.includes('data-hd=')) continue;
  const { document } = parseHTML(html);
  for (const cell of document.querySelectorAll('.cal [data-hd]')) {
    const [day, month] = cell.querySelector('.gg')!.textContent!.split(' ');
    const date = Object.keys(hebrewDays).find((key) => {
      const at = utc(key);
      return hebrewDays[key] === cell.getAttribute('data-hd') && at.getUTCDate() === Number(day)
        && at.toLocaleString('en-US', { month: 'long', timeZone: 'UTC' }) === month;
    });
    assert.ok(date, `${id}: ${day} ${month} is in the calendar`);
    const { ph, sl } = days[date];
    const names = [...cell.querySelectorAll('.dpar')].map((el) => el.textContent);
    assert.equal(cell.getAttribute('data-go') ?? '', sl, `${id}: ${date}`);
    assert.equal(cell.tagName, sl ? 'BUTTON' : 'DIV', `${id}: ${date}`);
    assert.deepEqual(names, ph && utc(date).getUTCDay() === 6 ? [ph] : [], `${id}: ${date}`);
    cells += 1;
  }
}
assert.ok(cells > 900);

// The homepage, opened on every day of the calendar
const vite = await createServer({
  root,
  configFile: false,
  logLevel: 'error',
  appType: 'custom',
  server: { middlewareMode: true, hmr: false, ws: false, watch: null },
  optimizeDeps: { noDiscovery: true },
  resolve: { alias: { '@': resolve(root, 'src') } },
});
try {
  const { applyWeekState } = (await vite.ssrLoadModule('/src/lib/applyWeekState.ts')) as typeof import('../src/lib/applyWeekState.ts');
  const home = read('src/data/pages/home.json').home as string;

  const heroOn = (date: string) => {
    const [y, m, d] = date.split('-').map(Number);
    mock.timers.enable({ apis: ['Date'], now: new Date(y, m - 1, d, 12) });
    try {
      const { document } = parseHTML(home);
      applyWeekState(document);
      const at = (id: string) => document.getElementById(id)!;
      return { hebrew: at('wkHeb').textContent, english: at('wkParsha').textContent, go: at('wkBtn').getAttribute('data-go') };
    } finally {
      mock.timers.reset();
    }
  };

  assert.deepEqual(heroOn('2027-01-03'), { hebrew: 'פָּרָשַׁת וָאֵרָא', english: "Parshas Va'eira", go: 'dpVaeira' });
  assert.deepEqual(heroOn('2027-06-20'), { hebrew: 'פָּרָשַׁת בְּהַעֲלֹתְךָ', english: "Parshas Beha'aloscha", go: 'dpBehaaloscha' });

  for (const date of Object.keys(days)) {
    const soon = Array.from({ length: 8 }, (_, n) => yomTov[plus(date, n)]).find(Boolean);
    const { pe } = days[date];
    if (soon) {
      assert.deepEqual(heroOn(date), { hebrew: YOM_TOV[soon.nm], english: soon.nm, go: soon.sl }, date);
    } else if (pe) {
      assert.deepEqual(heroOn(date), { hebrew: `פָּרָשַׁת ${PARSHAS[pe][0]}`, english: `Parshas ${pe}`, go: PARSHAS[pe][1] }, date);
    }
  }

  // After the calendar ends there is no name to show, and the old week in home.json must not appear
  for (const date of ['2028-10-01', '2029-01-07']) {
    assert.deepEqual(heroOn(date), { hebrew: '', english: 'This week', go: 'dParsha' }, date);
  }
} finally {
  await vite.close();
}

console.log('parsha names ok');
