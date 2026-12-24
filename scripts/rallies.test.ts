import assert from 'node:assert/strict';
import { canMarkRalliesLearnt, groupRallies, hebrewYearNumber, learnsRallies, rallyLinkParts, rallyYomTov } from '../src/lib/rallies.ts';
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

console.log('rallies ok');
