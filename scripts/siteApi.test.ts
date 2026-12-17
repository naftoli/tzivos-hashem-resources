import assert from 'node:assert/strict';
import { languagePackFrom, languagesFrom, pageHtmlFrom, searchHitsFrom } from '../src/lib/siteApiParse.ts';

assert.equal(pageHtmlFrom({ html: '<h1>Home</h1>' }), '<h1>Home</h1>');
assert.equal(pageHtmlFrom({ html: '' }), null);
assert.equal(pageHtmlFrom({}), null);
assert.equal(pageHtmlFrom(null), null);

assert.deepEqual(languagesFrom({ languages: [{ id: 2, name: 'Yiddish', rtl: true }] }), [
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

assert.deepEqual(searchHitsFrom({ results: [{ g: 'home', t: 'Home', k: 'Page' }] }), [{ g: 'home', t: 'Home', k: 'Page' }]);
assert.equal(searchHitsFrom({ results: null }), null);
assert.equal(searchHitsFrom('nope'), null);

console.log('siteApi ok');
