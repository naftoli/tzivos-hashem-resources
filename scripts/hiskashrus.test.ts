import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const campaign = JSON.parse(readFileSync(new URL('../src/data/pages/campaign.json', import.meta.url), 'utf8')) as Record<string, string>;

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

const tabNames: Record<string, string> = { 'Living with the Yom Tov': 'Yom Tov Seasons' };
for (const [go, name] of cards(categories[1])) {
  const [page, query] = go.split('?');
  const tab = new URLSearchParams(query).get('tab');
  const label = campaign[page].match(new RegExp(`data-mvtab="${tab}">([^<]+)`))?.[1].trim();
  assert.equal(label, tabNames[name] ?? name, `${name} opens the wrong tab`);
  assert.match(campaign[page], new RegExp(`class="cards mvgrid[^"]*" id="${tab}"`), `${name} has no cards`);
}

console.log('hiskashrus ok');
