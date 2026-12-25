import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { featureSichosFor } from '../src/lib/featureSichosMap.ts';

const campaign = JSON.parse(readFileSync(new URL('../src/data/pages/campaign.json', import.meta.url), 'utf8')) as Record<string, string>;

const sichaFeatures = JSON.parse(readFileSync(new URL('../src/data/static/sichaFeatures.json', import.meta.url), 'utf8')) as Record<string, { id: string }[]>;

const cards = (html: string) => [...html.matchAll(/<button class="sc" data-go="([^"]+)"><b>([^<]+)<\/b>/g)].map((m) => [m[1], m[2]]);
const [top, ...categories] = campaign.cHiskashrus.split('<div class="sh mt">');

assert.deepEqual(cards(top).map(([, name]) => name), ['The Rebbe Will Find A Way', 'Roots — Stories of our Lives', 'Der Rebbe Ret Tzu Kinder', 'Rallies']);
assert.deepEqual(
  categories.map((part) => [part.slice(0, part.indexOf('<')), ...cards(part).map(([, name]) => name)]),
  [
    ['Sicha - Parsha', 'The Parsha Podcast 1', 'The Parsha Podcast 2', 'Orders from our General'],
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

console.log('hiskashrus ok');
