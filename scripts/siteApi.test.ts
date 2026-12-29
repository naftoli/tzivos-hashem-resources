import assert from 'node:assert/strict';
import { languagePackFrom, languagesFrom, pageHtmlFrom, ralliesFrom, searchHitsFrom } from '../src/lib/siteApiParse.ts';

assert.equal(pageHtmlFrom({ html: '<h1>Home</h1>' }), '<h1>Home</h1>');
assert.equal(pageHtmlFrom({ html: '' }), null);
assert.equal(pageHtmlFrom({}), null);
assert.equal(pageHtmlFrom(null), null);

assert.deepEqual(languagesFrom({ languages: [{ id: 2, name: 'Yiddish', rtl: true }] }), [
  { id: 2, name: 'Yiddish', rtl: true },
]);
assert.deepEqual(languagesFrom({
  languages: [
    { id: 2, name: 'Yiddish', rtl: true, strings: { Campaign: 'קאמפיין' } },
    { id: 4, name: 'Hebrew', rtl: true, strings: {} },
    { id: 5, name: 'Spanish', rtl: false, strings: { Campaign: '  ' } },
  ],
}), [
  { id: 2, name: 'Yiddish', rtl: true },
]);
assert.equal(languagesFrom({ languages: 'Yiddish' }), null);
assert.equal(languagesFrom(null), null);

const pack = languagePackFrom(
  { id: 4, name: 'Hebrew', rtl: true, strings: { Campaign: 'מבצע' }, files: [{ id: 9, name: 'a.pdf', href: '/resources/siteApi.php?file=9' }] },
  4,
);
assert.equal(pack?.name, 'Hebrew');
assert.equal(pack?.strings.Campaign, 'מבצע');
assert.equal(pack?.files[0].href, '/resources/siteApi.php?file=9');
assert.equal(languagePackFrom({ name: 'Hebrew', strings: {} }, 3)?.id, 3);
assert.equal(languagePackFrom({ rtl: true }, 3), null);
assert.equal(languagePackFrom(null, 3), null);

const rallies = ralliesFrom({
  current_id: 2,
  progress: {
    scheduled_learned: 0,
    scheduled_total: 1,
    total_learned: 0,
    total: 1,
    learned: 0,
    missed: 1,
    not_scheduled: 0,
  },
  rallies: [{
    id: 2,
    title: 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג',
    date: 'ד\' תשרי',
    year: 'תשמ"ג',
    current: true,
    used: true,
    learnt: false,
    status: 'missed',
    pages: 9,
    links: [
      { label: 'אידיש', file: 'abc', embed: null, href: null, article: null },
      { label: 'English', file: null, embed: null, href: 'https://www.sie.org/a' },
      { label: 'Audio (1:00)', file: null, embed: 'http://evil.example/a', href: null },
    ],
  }],
});
assert.equal(rallies?.currentId, 2);
assert.equal(rallies?.rallies[0].links[0].file, 'abc');
assert.equal(rallies?.rallies[0].links[1].href, 'https://www.sie.org/a');
assert.equal(rallies?.rallies[0].links[2].embed, null);
// This admin answer predates "This week": it still calls the current rally missed.
assert.equal(rallies?.rallies[0].status, 'this_week');
assert.deepEqual(rallies?.progress, { scheduled_learned: 0, scheduled_total: 1, total_learned: 0, total: 1 });

const row = (id: number, current: boolean, used: boolean, learnt: boolean) => ({ id, title: `r${id}`, current, used, learnt, links: [] });
const open = [row(1, false, true, false), row(2, true, true, false), row(3, false, false, false)];
assert.deepEqual(ralliesFrom({ rallies: open })?.rallies.map((r) => r.status), ['missed', 'this_week', 'not_scheduled']);
assert.deepEqual(ralliesFrom({ rallies: open })?.progress, { scheduled_learned: 0, scheduled_total: 2, total_learned: 0, total: 3 });
const done = [open[0], row(2, true, true, true), open[2]];
assert.deepEqual(ralliesFrom({ rallies: done })?.rallies.map((r) => r.status), ['missed', 'learned', 'not_scheduled']);
assert.deepEqual(ralliesFrom({ rallies: done })?.progress, { scheduled_learned: 1, scheduled_total: 2, total_learned: 1, total: 3 });
const week = { start: '2027-01-03', name: "וָאֵרָא / Va'eira", dates: '3 – 9 Jan 2027' };
const weeks = ralliesFrom({ rallies: [
  { ...row(1, false, false, false), scheduled_week: week },
  { ...row(2, false, false, true), scheduled_week: week },
  { ...row(3, false, true, false), scheduled_week: week },
  { ...row(4, true, true, false), scheduled_week: week },
  { ...row(5, false, false, false), scheduled_week: null },
  { ...row(6, false, false, false), scheduled_week: { start: 'soon', name: 'Bo', dates: '' } },
] });
assert.deepEqual(weeks?.rallies.map((r) => r.status), ['upcoming', 'learned', 'missed', 'this_week', 'not_scheduled', 'not_scheduled']);
assert.deepEqual(weeks?.rallies.map((r) => r.week), [week, week, week, week, null, null]);
// Upcoming weeks do not count as scheduled weeks to learn.
assert.deepEqual(weeks?.progress, { scheduled_learned: 0, scheduled_total: 2, total_learned: 1, total: 6 });
assert.equal(ralliesFrom({ rallies: [{ id: 'nope' }] }), null);
assert.equal(ralliesFrom(null), null);

assert.deepEqual(searchHitsFrom({ results: [{ g: 'home', t: 'Home', k: 'Page' }] }), [{ g: 'home', t: 'Home', k: 'Page' }]);
assert.equal(searchHitsFrom({ results: null }), null);
assert.equal(searchHitsFrom('nope'), null);

console.log('siteApi ok');
