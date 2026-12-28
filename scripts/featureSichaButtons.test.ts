import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { parseHTML } from 'linkedom';
import { addSichaOverviews, applyFeatureSichaButtons } from '../src/lib/featureSichaButtons.ts';
import { FEATURE_SICHOS, featureSichosFor } from '../src/lib/featureSichosMap.ts';
import { featureFromPage, featuresOfSicha, laterFeatureIds } from '../src/lib/sichaFeatures.ts';
import { overviewForFile, sichaById, SICHOS_CATALOG } from '../src/lib/sichos.ts';
import { isChildrenSichaFile, sichosFileNameFromHref } from '../src/lib/sichosPdf.ts';

const pages: Record<string, string> = {};
for (const slug of ['date', 'campaign']) {
  Object.assign(pages, JSON.parse(readFileSync(resolve(`src/data/pages/${slug}.json`), 'utf8')));
}

/** Hiskashrus has its own copy of some Yom Tov issues (`hkyt…`), with the same sichos. */
const isCopy = (id: string) => /^hkyt\d/.test(id);

function show(pageId: string, html = pages[pageId]): HTMLElement {
  const { document } = parseHTML(`<html><body><div id="root">${html}</div></body></html>`);
  const root = document.getElementById('root') as unknown as HTMLElement;
  applyFeatureSichaButtons(root, pageId);
  return root;
}

const links = (root: HTMLElement) =>
  Array.from(root.querySelectorAll('a[href*="sichos/"]')).map((a) => ({
    file: sichosFileNameFromHref(a.getAttribute('href') ?? ''),
    text: (a.textContent ?? '').trim(),
    href: a.getAttribute('href') ?? '',
  }));

// PDFs of other seforim that pages link and that are on the server but not in git.
// `php artisan sichos:check` on the server checks them there.
const SERVER_ONLY = new Set(JSON.parse(readFileSync(resolve('admin/database/data/sichosServerOnly.json'), 'utf8')) as string[]);

let mapped = 0;
let sichaCards = 0;
const pagesOfSicha: Record<string, string[]> = {};
for (const pageId of Object.keys(pages)) {
  const root = show(pageId);
  const found = links(root);
  for (const { file, text, href } of found) {
    assert.doesNotMatch(text, /^Sicha \d+$/, `${pageId}: ${file} has no name`);
    assert.equal(/רעדט צו קינדער|Ret Tzu Kinder/.test(text), /^DRRTK/.test(file), `${pageId}: ${file} is labelled ${text}`);
    assert.equal(/Speaks to Children/.test(text), /^TRSTC/.test(file), `${pageId}: ${file} is labelled ${text}`);
    assert.equal(existsSync(resolve('public/sichos', file)) || SERVER_ONLY.has(file), true, `${pageId}: no PDF ${file}`);
    assert.match(href, /\/sichos\/[^/]+\.pdf$/);
  }
  // Every children's sicha is one card: its PDF button with the overview in the same language
  await addSichaOverviews(root);
  assert.doesNotMatch(root.innerHTML, /Open this sicha in the library|data-go="sichos-/, `${pageId}: has a library button`);
  const cards = Array.from(root.querySelectorAll('.sicha-overview'));
  assert.equal(cards.length, found.filter((l) => isChildrenSichaFile(l.file)).length, `${pageId}: a sicha has no card`);
  for (const card of cards) {
    const inCard = links(card as unknown as HTMLElement);
    assert.equal(inCard.length, 1, `${pageId}: a card needs one PDF`);
    const { file, text } = inCard[0];
    const item = SICHOS_CATALOG.sichos.find((s) => s.yFile === file || s.eFile === file);
    assert.ok(item, `${pageId}: ${file} is not in the library`);
    const yiddish = item.yFile === file;
    assert.ok(text.endsWith(yiddish ? item.yVolume : item.eVolume), `${pageId}: ${file} is labelled ${text}`);
    assert.equal(card.getAttribute('dir'), yiddish ? 'rtl' : null);
    assert.equal(card.querySelector('h3')?.textContent, `Overview — ${yiddish ? 'Yiddish' : 'English'}`);
    assert.equal(card.querySelector('p')?.textContent, (yiddish ? item.yOverview : item.eOverview).trim());
    sichaCards++;
    const onPages = (pagesOfSicha[item.pageId] ??= []);
    if (!isCopy(pageId) && !onPages.includes(pageId)) onPages.push(pageId);
  }
  assert.doesNotMatch(root.textContent ?? '', /\b[YE]\d{3}\b/, `${pageId}: shows an internal sicha code`);
  const pairs = featureSichosFor(pageId);
  if (!pairs.length) continue;
  mapped++;
  const want = pairs.flatMap((p) => [p.yFile, p.eFile]).filter(Boolean).sort();
  const got = found.map((l) => l.file).filter(isChildrenSichaFile).sort();
  assert.deepEqual(got, want, `${pageId}: the buttons are not the mapped sichos`);
  for (const p of pairs) assert.ok(p.yFile && p.eFile, `${pageId}: ${p.yid} has no pair`);

  const once = root.innerHTML;
  applyFeatureSichaButtons(root, pageId);
  await addSichaOverviews(root);
  assert.equal(root.innerHTML, once, `${pageId}: not safe to run twice`);
}
for (const file of SERVER_ONLY) assert.equal(existsSync(resolve('public/sichos', file)), false, `${file} is in git now`);

const future = Object.keys(FEATURE_SICHOS.pages).filter((id) => !(id in pages));
assert.ok(future.every((id) => /^i\d+orders$/.test(id)), 'only Hachayols that are not in yet may be mapped ahead');
const copies = Object.keys(pages).filter((id) => isCopy(id) && FEATURE_SICHOS.pages[id.slice(2)]);
assert.equal(mapped, Object.keys(FEATURE_SICHOS.pages).length - future.length + copies.length);
assert.deepEqual(featureSichosFor('i682orders').map((p) => p.yid), ['Y410']);

// The sheet's sichos replace the ones the page was printed with
assert.deepEqual(featureSichosFor('yt08673vayeishevpdf').map((p) => p.yid), ['Y238', 'Y239', 'Y240']);
assert.equal(show('yt08673vayeishevpdf').querySelector('.sichrow'), null);
// A sheet row that names another parsha still finds its page by number
assert.deepEqual(featureSichosFor('hk206602mishpotim').map((p) => p.yid), ['Y412']);
// Vayechi
assert.deepEqual(links(show('i676orders')).map((l) => l.file), ['Likkutei Sichos vol. 10, p. 160-163.pdf']);
assert.match(links(show('i676orders'))[0].text, /Likkutei Sichos vol\. 10, p\. 160-163/);
assert.deepEqual(links(show('hk206596vayechi')).map((l) => l.file.slice(0, 5)), ['TRSTC', 'DRRTK']);
assert.deepEqual(links(show('hk306635vayigash')).map((l) => l.file), ['Likkutei Sichos vol. 3, p. 827-830.pdf']);
// A source that is not a children's sicha stays beside the mapped buttons
assert.ok(links(show('yt1416537roshhashanapdf')).some((l) => l.file.startsWith('Toras Menachem 5742')));

const mixed = show(
  'i662orders',
  '<div class="sec"><div class="wrap"><div class="ordersub"><a class="os-item" href="sichos/TRSTC%20vol.%201%2C%20p.%201.pdf"><b>The Rebbe Speaks to Children</b></a>' +
    '<a class="os-item" href="sichos/Hayom%20Yom.pdf"><b>Hayom Yom</b></a></div></div></div>',
);
assert.deepEqual(links(mixed).map((l) => l.text.slice(0, 9)), ['Hayom Yom', '📖The Reb', '📖דער רבי'].map((s) => s.slice(0, 9)));

// Every sicha's library page links back to exactly the feature pages that show it, without the Hiskashrus copies
for (const { pageId } of SICHOS_CATALOG.sichos) {
  const features = featuresOfSicha(pageId);
  assert.deepEqual(features.map((f) => f.id).sort(), (pagesOfSicha[pageId] ?? []).sort(), `${pageId}: wrong feature links`);
  for (const feature of features) {
    assert.deepEqual(feature, { ...featureFromPage(feature.id, show(feature.id)), context: feature.context });
    assert.match(feature.context, /^.+ · .+ · Hachayol #\d+$/);
    assert.doesNotMatch(feature.title + feature.context, /\b[YE]\d{3}\b|[<>]|&\w+;/);
  }
}
assert.deepEqual(featuresOfSicha('sichos-y377').map((f) => f.id), ['i669orders', 'hk206589chayeisara', 'hk306629chayeisara', 'hk906427chayeisara']);
assert.deepEqual(featuresOfSicha('sichos-y001'), []);
assert.deepEqual(laterFeatureIds('sichos-y410'), ['i682orders']);
assert.deepEqual(laterFeatureIds('sichos-y377'), []);
assert.deepEqual(featureFromPage('i669orders', show('i669orders')), featuresOfSicha('sichos-y377')[0]);

// A page's small sicha buttons become cards too, and the row they were in goes away
const small = show('hk306629chayeisara');
assert.equal(small.querySelectorAll('.sichrow > .sicha-overview').length, 2);
assert.equal(small.querySelector('.sichrow .imgbtns'), null);

// One language, or no overview: just what there is, with nothing empty
const noOverview = SICHOS_CATALOG.sichos.find((s) => s.yFile && !s.yOverview.trim());
assert.ok(noOverview);
assert.equal(overviewForFile(noOverview.yFile), '');
const bare = show('none', `<div class="os-list"><a class="os-item" href="sichos/${encodeURI(noOverview.yFile)}"><b>Sicha</b></a></div>`);
await addSichaOverviews(bare);
assert.equal(bare.querySelectorAll('.sicha-overview').length, 1);
assert.equal(bare.querySelectorAll('.sicha-overview > *').length, 1);

const y377 = sichaById('Y377');
assert.ok(y377);
const chayeiSara = show('i669orders');
await addSichaOverviews(chayeiSara);
assert.deepEqual(
  Array.from(chayeiSara.querySelectorAll('.feature-sichos .sicha-overview p')).map((p) => p.textContent),
  [y377.eOverview.trim(), y377.yOverview.trim()],
);

console.log(`feature sicha buttons ok (${mapped} pages, ${sichaCards} cards)`);
