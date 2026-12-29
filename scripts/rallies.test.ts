import assert from 'node:assert/strict';
import { canMarkRalliesLearnt, groupRallies, hebrewYearNumber, learnsRallies, rallyLinkParts, rallyYomTov, scheduledRallies } from '../src/lib/rallies.ts';
import type { RallyItem } from '../src/lib/siteApiParse.ts';

for (const role of [
  'Teacher',
  ' principal ',
  'Headquarters',
  '  HQ  ',
  'HQ admin',
  'HQ staff',
  'hq_admin',
  'hq-staff',
  undefined,
  '',
  'Base Commander',
  'Base commanders',
  'Director',
  'Multiple Positions',
  'News site',
  'News Site',
  'Field Marshal',
  'Parent',
  'Student',
]) {
  assert.equal(learnsRallies(role), true, String(role));
}

assert.equal(canMarkRalliesLearnt(true), true);
assert.equal(canMarkRalliesLearnt(false), false);

assert.deepEqual(rallyLinkParts('אידיש'), { kind: 'text', name: 'אידיש', detail: '' });
assert.deepEqual(rallyLinkParts('לה"ק'), { kind: 'text', name: 'לה"ק', detail: '' });
assert.deepEqual(rallyLinkParts('Audio (1:29:32)'), { kind: 'audio', name: 'Audio', detail: '1:29:32' });
assert.deepEqual(rallyLinkParts('Video (56:00) [subtitled]'), { kind: 'video', name: 'Video', detail: '56:00 · subtitled' });
assert.deepEqual(rallyLinkParts('Video'), { kind: 'video', name: 'Video', detail: '' });

const years = ['תשי"ב', 'תש"כ', 'תש"מ', 'תשמ"א', 'תשד"מ', 'תשמ"ה', 'תש"נ', 'תנש"א', 'תשנ"ב'];
assert.deepEqual(years.map(hebrewYearNumber), [712, 720, 740, 741, 744, 745, 750, 751, 752]);

assert.equal(rallyYomTov('יום ד\' דחה"ס, ב\' דחוה"מ, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג'), 'Sukkos');
assert.equal(rallyYomTov('בדר"ח טבת, אור לנר ח\' דחנוכה, אחרי מנחה, שיחה לצבאות ה\' תשמ"ב'), 'Chanukah');
assert.equal(rallyYomTov('ליל ט"ו בשבט, שיחה לתלמידי אחי תמימים - ניו-הייווען תשי"ב'), 'Tu B’Shvat');
assert.equal(rallyYomTov('פורים קטן, אחרי מנחה, שיחה לצבאות ה\' תשמ"א'), 'Purim Katan');
assert.equal(rallyYomTov('ח"י ניסן, ב\' דחוהמ"פ, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג'), 'Pesach');
assert.equal(rallyYomTov('יום ג\' דחוה"מ פסח, י"ט ניסן, אחרי מנחה, שיחה לצבאות ה\' תשמ"ט'), 'Pesach');
assert.equal(rallyYomTov('ל"ג בעומר שיחה בעת הפאראד תשט"ז'), 'Lag B’Omer');
assert.equal(rallyYomTov('י"ז שבט, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג'), 'Other rallies');

const item = (id: number, title: string, year: string) => ({ id, title, year }) as RallyItem;
const list = [
  item(1, 'ד\' תשרי', 'תשמ"ג'),
  item(2, 'יום ד\' דחה"ס', 'תשד"מ'),
  item(3, 'אור לנר ה\' דחנוכה', 'תשמ"א'),
  item(4, 'יום ה\' דחה"ס', 'תשמ"ג'),
  item(5, 'ב\' אלול', ''),
];
const grouped = (sort: 'date' | 'year' | 'yom_tov') => groupRallies(list, sort).map((g) => [g.heading, ...g.rallies.map((r) => r.id)]);
assert.deepEqual(grouped('date'), [['', 1, 2, 3, 4, 5]]);
assert.deepEqual(grouped('year'), [['תשמ"א', 3], ['תשמ"ג', 1, 4], ['תשד"מ', 2], ['Other rallies', 5]]);
assert.deepEqual(grouped('yom_tov'), [['Sukkos', 2, 4], ['Chanukah', 3], ['Other rallies', 1, 5]]);
assert.deepEqual(groupRallies([], 'year'), []);

const planned = (id: number, start: string | null, used: boolean, extra: Partial<RallyItem> = {}) =>
  ({ ...item(id, id % 2 ? 'חנוכה' : 'פורים', id > 3 ? 'תשמ"ג' : 'תשמ"א'), used, current: false, learnt: false, week: start && { start, name: '', dates: '' }, ...extra }) as RallyItem;
const plan = [
  planned(1, '2027-01-24', false),
  planned(2, null, false),
  planned(3, '2026-12-13', true),
  planned(4, null, true),
  planned(5, '2027-01-03', false, { learnt: true }),
  planned(6, '2026-12-27', true, { current: true }),
  planned(7, '2026-12-20', true),
  planned(8, null, false, { learnt: true }),
];
assert.deepEqual(scheduledRallies(plan).map((r) => r.id), [6, 5, 1, 7, 3, 4]);
assert.deepEqual(plan.map((r) => r.id), [1, 2, 3, 4, 5, 6, 7, 8]);
assert.deepEqual(groupRallies(scheduledRallies(plan), 'date').map((g) => g.rallies.map((r) => r.id)), [[6, 5, 1, 7, 3, 4]]);
assert.deepEqual(groupRallies(scheduledRallies(plan), 'year').map((g) => g.rallies.map((r) => r.id)), [[1, 3], [6, 5, 7, 4]]);
assert.deepEqual(groupRallies(scheduledRallies(plan), 'yom_tov').map((g) => [g.heading, ...g.rallies.map((r) => r.id)]), [['Purim', 6, 4], ['Chanukah', 5, 1, 7, 3]]);

console.log('rallies ok');
