import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { featureSichosFor } from '../src/lib/featureSichosMap.ts';

const campaign = JSON.parse(readFileSync(new URL('../src/data/pages/campaign.json', import.meta.url), 'utf8')) as Record<string, string>;

const sichaFeatures = JSON.parse(readFileSync(new URL('../src/data/static/sichaFeatures.json', import.meta.url), 'utf8')) as Record<string, { id: string }[]>;

const cards = (html: string) => [...html.matchAll(/<button class="sc" data-go="([^"]+)"><b>([^<]+)<\/b>/g)].map((m) => [m[1], m[2]]);
const [top, ...categories] = campaign.cHiskashrus.split('<div class="sh mt">');

assert.deepEqual(cards(top).map(([, name]) => name), ['The Rebbe Will Find A Way', 'Roots — Stories of our Lives', 'Der Rebbe Ret Tzu Kinder', 'Rallies']);
assert.deepEqual(
  categories.map((part) => [part.slice(0, part.indexOf('<')), ...cards(part).map(([, name]) => name)]),
  [
    ['Sicha - Parsha', 'The Parshafier 1', 'The Parshafier 2', 'The Parsha Podcast 1', 'The Parsha Podcast 2', 'Orders from our General'],
    ['Sicha - Yom Tov', 'Fly With Me', 'Living with the Yom Tov', "Sender's Adventures", "Esty's Entries"],
  ],
);

/** Hiskashrus page => the tab of the Yom Tov page it is a copy of. */
const tabs: Record<string, string> = { hkT5: 'ytg3', hkT6: 'ytg2', hkT7: 'ytg5', hkT8: 'ytg4' };
const crumbOf = (html: string) => html.match(/<div class="crumb">.*?<\/div><\/div>/)![0];
const issues = (html: string) => [...html.matchAll(/data-go="((?:hk)?yt[^"]+)"/g)].map((m) => m[1]);
const RELABELED = '<span class="ribbon c-green big">Living with the Yom Tov</span>';

let copied = 0;
for (const [go, name] of cards(categories[1])) {
  const page = campaign[go];
  assert.ok(page.includes(`<h2>${name}</h2>`), `${name} opens its own page`);
  assert.ok(!page.includes('mvtab') && !page.includes('cYomTov'), `${name} has nothing of the Yom Tov page around it`);
  assert.match(page, /data-back="cHiskashrus">&#8592; Back<span class="bn"> to Hiskashrus</);

  const tab = campaign.cYomTov.split(`id="${tabs[go]}">`)[1].split('<div class="cards')[0];
  assert.ok(issues(tab).length > 0);
  assert.deepEqual(issues(page), issues(tab).map((id) => `hk${id}`), `${name} has every issue, in order`);

  for (const id of issues(tab)) {
    const copy = campaign[`hk${id}`];
    assert.equal(crumbOf(copy), crumbOf(page), 'Back and the breadcrumb go to Hiskashrus');
    assert.ok(!copy.includes('cYomTov'));
    assert.equal(
      copy.replace(crumbOf(copy), '').replace(`data-page="hk${id}"`, `data-page="${id}"`).replace(RELABELED, RELABELED.replace('Living with the Yom Tov', 'Yom Tov Seasons')),
      campaign[id].replace(crumbOf(campaign[id]), ''),
      `${id} is copied whole`,
    );
    assert.deepEqual(featureSichosFor(`hk${id}`), featureSichosFor(id), 'the same sicha buttons');
    copied += 1;
  }
}
assert.equal(copied, 50);
assert.ok(!Object.values(sichaFeatures).flat().some((feature) => feature.id.startsWith('hkyt')), 'a sicha lists each piece once');

// The Parshafier: every issue on the team's list, in its order, with the PDF name download-parshafier-pdfs.mjs saves
type Pdf = { series: string; issue: number; parsha: string; title: string; file: string; bytes: number; url: string };
const readJson = (path: string) => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
const pdfs = readJson('./parshafier-pdfs.json') as Pdf[];
const IMG = readJson('../src/data/static/IMG.json') as Record<string, string>;
const SIDX = readJson('../src/data/static/SIDX.json') as { g: string; t: string; k: string }[];
const escaped = (text: string) => text.replace(/&/g, '&amp;');
const parshafierIds: string[] = [];

for (const [go, name, count] of [['hkT9', 'The Parshafier 1', 38], ['hkT10', 'The Parshafier 2', 40]] as const) {
  const page = campaign[go];
  assert.ok(page.includes(`<h2>${name}</h2>`));
  assert.match(page, /data-back="cHiskashrus">&#8592; Back<span class="bn"> to Hiskashrus</);
  const ids = [...page.matchAll(/<button class="card hkcard"[^>]* data-go="([^"]+)"/g)].map((m) => m[1]);
  const list = pdfs.filter((pdf) => pdf.series === name);
  assert.equal(ids.length, count);
  assert.equal(list.length, count);

  ids.forEach((id, n) => {
    const { issue, parsha, title, file } = list[n];
    const html = campaign[id];
    assert.equal(crumbOf(html).replace('<span>The Parshafier</span>', `<span>${name}</span>`), crumbOf(page), id);
    assert.ok(html.includes(`data-page="${id}"`) && html.includes(`<h1>${escaped(title)}</h1>`) && html.includes(`<span class="chip">${escaped(parsha)}</span>`), id);
    assert.ok(file.startsWith(`06 ${issue} `) && html.includes(`<a class="imgbtn" href="hisk/${encodeURI(file)}" target="_blank" rel="noopener">Print PDF</a>`), id);
    for (const img of [id, `${id}_p2`]) {
      assert.ok(html.includes(`data-img="${img}"`));
      assert.ok(existsSync(new URL(`../public${IMG[img].replace('/resources', '')}`, import.meta.url)), img);
    }
    assert.deepEqual(SIDX.filter((entry) => entry.g === id).map(({ t, k }) => [t, k]), [[title, `Hiskashrus · ${name} · Hachayol #${issue}`]]);

    const sichos = featureSichosFor(id);
    assert.equal(sichos.length, 1, `${id} has its sicha`);
    for (const href of [sichos[0].yHref, sichos[0].eHref]) assert.ok(existsSync(new URL(`../public/${href}`, import.meta.url)), href);
    assert.ok(sichaFeatures[sichos[0].pageId].some((feature) => feature.id === id), `the sicha of ${id} links back to it`);
  });
  parshafierIds.push(...ids);
}
assert.equal(new Set(parshafierIds).size, 78);

const hiskNames = Object.entries(campaign)
  .filter(([id]) => !parshafierIds.includes(id))
  .flatMap(([, html]) => [...html.matchAll(/href="hisk\/([^"]+)"/g)].map((m) => decodeURIComponent(m[1]).toLowerCase()));
assert.equal(new Set(pdfs.map((pdf) => pdf.file.toLowerCase())).size, 78);
assert.deepEqual(pdfs.filter((pdf) => hiskNames.includes(pdf.file.toLowerCase())), [], 'no name another page already uses');

// Checked against the PDFs: the lists had another sicha for these
for (const [id, y, e] of [
  ['hk906496kiseitzei', 'DRRTK vol 2 - p 17-19.pdf', 'TRSTC vol. 2, p. 70-73.pdf'],
  ['hk906503noach', 'DRRTK vol 4 - p 12-13.pdf', 'TRSTC vol. 4, p. 50-51.pdf'],
  ['hk1006576naso', 'DRRTK vol 5 - p 11-12.pdf', 'TRSTC vol. 5, p. 50-51.pdf'],
  ['hk1006574bechukosei', 'DRRTK vol 4 - p 180-181.pdf', 'TRSTC vol. 4, p. 254-255.pdf'],
]) {
  assert.deepEqual(featureSichosFor(id).map((sicha) => [sicha.yFile, sicha.eFile]), [[y, e]]);
}

console.log('hiskashrus ok');
