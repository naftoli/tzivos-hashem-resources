import assert from 'node:assert/strict';
import {
  chitasEntries,
  ChitasReader,
  entriesFor,
  formatDays,
  newYorkToday,
  nextDay,
  previousDay,
  type ChitasPost,
} from '../src/lib/chitas.ts';

/** Real titles and posting times from the news feed. */
const post = (posted: string, title: string): ChitasPost => ({ posted, title, content: `<p>${title}</p>` });
const FEED = [
  post('2026-12-24 19:30:00', '📕 Chitas for Shabbos, Tes-Zayin Teves – Shabbos Chazak'),
  post('2026-12-24 19:30:00', '📕 Chitas for Friday, Tes-Vov Teves'),
  post('2026-12-23 19:30:00', '📕 Chitas for Thursday, Yud-Daled Teves – Nittel Nacht'),
  post('2026-12-22 19:30:00', '📕 Chitas for Wednesday, Yud-Gimmel Teves'),
  post('2026-12-21 19:30:00', '📕 Chitas for Tuesday, Yud-Beis Teves'),
  post('2026-12-20 19:30:00', '📕 Chitas for Monday, Yud-Alef Teves'),
];
const daysOf = (posted: string, title: string) => chitasEntries([post(posted, title)])[0]?.days;
const titles = (entries: { title: string }[]) => entries.map((e) => e.title);

// Today is New York's day, not the visitor's or UTC's.
assert.equal(newYorkToday(new Date('2026-12-25T04:59:00Z')), '2026-12-24');
assert.equal(newYorkToday(new Date('2026-12-25T05:00:00Z')), '2026-12-25');
assert.equal(newYorkToday(new Date('2026-07-01T04:00:00Z')), '2026-07-01');

// The report: Shabbos is the newest post, but Thursday and Friday each get their own.
const entries = chitasEntries(FEED);
assert.deepEqual(titles(entriesFor(entries, '2026-12-24')), ['📕 Chitas for Thursday, Yud-Daled Teves – Nittel Nacht']);
assert.deepEqual(titles(entriesFor(entries, '2026-12-25')), ['📕 Chitas for Friday, Tes-Vov Teves']);
assert.deepEqual(titles(entriesFor(entries, '2026-12-26')), ['📕 Chitas for Shabbos, Tes-Zayin Teves – Shabbos Chazak']);
assert.equal(entries[0].days[0], '2026-12-26');
assert.equal(formatDays(entries[0].days, 'en-US'), 'Shabbos, December 26, 2026');
// Sunday's is not up yet: nothing, rather than Shabbos under Sunday's date.
assert.deepEqual(entriesFor(entries, '2026-12-27'), []);

// One day at a time, back and forward.
assert.equal(previousDay(entries, '2026-12-27'), '2026-12-26');
assert.equal(previousDay(entries, '2026-12-25'), '2026-12-24');
assert.equal(nextDay(entries, '2026-12-24'), '2026-12-25');
assert.equal(nextDay(entries, '2026-12-26'), null);
assert.equal(previousDay(entries, '2026-12-21'), null);

// Other news shares the feed and is never shown as Chitas.
assert.deepEqual(chitasEntries([
  post('2026-09-18 02:34:32', 'Chidon Launched In Bases Around The World!'),
  post('2019-01-08 16:36:33', 'Soldier Highlight: Chitas for Kids!'),
]), []);

// One post for Friday and Shabbos is one stop, whichever of its days is showing.
const joined = chitasEntries([
  post('2025-02-01 23:00:00', '📕 Chitas for Sunday, Daled Shevat'),
  post('2025-01-31 05:49:31', '📕 Chitas for Friday &amp; Shabbos Parshas Bo (Beis - Gimmel Shevat)'),
  post('2025-01-29 21:30:00', '📕 Chitas for Thursday, Alef Shevat - Rosh Chodesh'),
]);
assert.deepEqual(joined[1].days, ['2025-01-31', '2025-02-01']);
assert.equal(joined[1].title, '📕 Chitas for Friday & Shabbos Parshas Bo (Beis - Gimmel Shevat)');
assert.equal(formatDays(joined[1].days, 'en-US'), 'Friday, January 31, 2025 – Shabbos, February 1, 2025');
assert.equal(previousDay(joined, '2025-02-01'), '2025-01-30');
assert.equal(nextDay(joined, '2025-01-31'), '2025-02-02');

// Posted days early for Yom Tov, after midnight, and days late.
assert.deepEqual(daysOf('2026-04-01 12:56:00', '📕 Chitas for Shabbos, Yud-Zayin Nisan - Shabbos Chol Hamoed'), ['2026-04-04']);
assert.deepEqual(daysOf('2025-04-10 21:33:00', '📕 Chitas for Monday - Second Day of Pesach 🫓🍷'), ['2025-04-14']);
assert.deepEqual(daysOf('2026-12-13 01:17:33', '📕 Chitas for Sunday, Gimmel Teves'), ['2026-12-13']);
assert.deepEqual(daysOf('2025-09-25 12:47:41', '📕 Chitas for Tuesday, First Day of Rosh Hashana'), ['2025-09-23']);
assert.deepEqual(daysOf('2025-09-30 00:12:46', '📕 Chitas for Shabbos Parshas Vayeilech'), ['2025-09-27']);
assert.deepEqual(daysOf('2024-07-17 00:00:00', '📕 Chitas for Chag Hageulah - Yud-Beis Tammuz'), ['2024-07-18']);

// A wrong weekday in the title is put right by the Hebrew date, and the other way round.
assert.deepEqual(chitasEntries([
  post('2025-08-22 03:30:23', '📕 Chitas for Friday, Chof-Tes Av'),
  post('2025-08-21 23:48:06', '📕 Chitas for Friday, Chof-Ches Av'),
]).map((e) => e.days[0]), ['2025-08-23', '2025-08-22']);
assert.deepEqual(daysOf('2022-05-29 04:48:35', '📕 Chitas for Sunday, Chof-Vov Iyar'), ['2022-05-29']);

// A title with no day in it still shows on the day it went up for, but claims no date.
const [purim] = chitasEntries([post('2024-03-24 14:06:47', '📕 Chitas for PURIM!!!')]);
assert.deepEqual([purim.days, purim.dated], [['2024-03-24'], false]);
assert.deepEqual(daysOf('2024-03-23 21:00:00', '📕 Chitas for PURIM!!!'), ['2024-03-24']);

// Reading further back: a page at a time, over a stretch with no Chitas, to the end of the feed.
const DAY = 86_400_000;
const NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Shabbos'];
const daily = (from: string, count: number) => Array.from({ length: count }, (_, i) => {
  const day = new Date(Date.parse(from) - i * DAY);
  const eve = new Date(day.getTime() - DAY).toISOString().slice(0, 10);
  return post(`${eve} 19:30:00`, `Chitas for ${NAMES[day.getUTCDay()]}`);
});
const long = [...daily('2026-12-24', 20), ...daily('2026-10-01', 40)];
const asked: number[] = [];
const reader = new ChitasReader(async (page) => {
  asked.push(page);
  return long.slice((page - 1) * 10, page * 10);
});
await reader.refresh();
assert.deepEqual(asked, [1]);
assert.equal(await reader.previousDay('2026-12-24'), '2026-12-23');
assert.deepEqual(asked, [1]);
assert.equal(await reader.previousDay('2026-12-05'), '2026-10-01');
assert.equal(reader.covers('2026-09-20'), true);
assert.equal(reader.covers('2026-08-25'), false);
await reader.readBackTo('2026-08-25');
assert.deepEqual(titles(entriesFor(chitasEntries(reader.posts), '2026-08-25')), ['Chitas for Tuesday']);
assert.equal(await reader.previousDay('2026-08-23'), null);
assert.equal(new Set(asked).size, asked.length);

// Two reads at once ask for each page once and leave no hole.
const twice: number[] = [];
const both = new ChitasReader(async (page) => {
  twice.push(page);
  return long.slice((page - 1) * 10, page * 10);
});
await both.refresh();
await Promise.all([both.readBackTo('2026-09-20'), both.readBackTo('2026-08-25')]);
assert.equal(new Set(twice).size, twice.length);
assert.equal(both.posts.length, 60);

// A new post moves the rest down, so one comes twice. It is kept once.
long.unshift(...daily('2026-12-25', 1));
await reader.refresh();
assert.equal(reader.posts.length, 61);

console.log('chitas ok');
