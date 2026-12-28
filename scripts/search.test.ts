import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { buildSearchIndex, norm, searchSite, type SearchEntry } from '../src/lib/search.ts';

const finder = (entries: SearchEntry[]) => {
  const index = buildSearchIndex(entries);
  return (query: string) => searchSite(query, index).map(({ entry }) => entry.g);
};

const find = finder([
  { g: 'danger', t: 'Danger', x: 'A stranger, a manager and a dangerous hanger' },
  { g: 'title', t: 'Anger' },
  { g: 'inTitle', t: 'About "anger"' },
  { g: 'text', t: 'A story', x: 'He let go of his anger. Then the Rebbe’s letter came' },
  { g: 'yid', t: 'אַ איד' },
  { g: 'yidn', t: 'אידן און אידישקייט' },
  { g: 'shalom', t: 'שלום־עליכם' },
  { g: 'chabad', t: 'חב"ד' },
]);

// The same word, whatever its capitals and the punctuation around it, best matches first
for (const query of ['anger', 'Anger', 'anger.', '"anger"', '(anger)']) {
  assert.deepEqual(find(query), ['title', 'inTitle', 'text'], query);
}
assert.deepEqual(find('danger'), ['danger']);
assert.deepEqual(find('dangerous'), ['danger']);

// Part of a word, or a word that is only close to it, is not a match
for (const query of ['ange', 'ang', 'angre', 'range', 'strange', 'manage']) assert.deepEqual(find(query), [], query);
assert.deepEqual(find('a'), []);

// More than one word: the phrase, or all the words anywhere
assert.deepEqual(find('his anger'), ['text']);
assert.deepEqual(find('anger story'), ['text']);
assert.deepEqual(find('anger stranger'), []);
assert.deepEqual(find('his ange'), []);
assert.deepEqual(find('rebbe'), ['text']);
assert.deepEqual(find("Rebbe's letter"), ['text']);

// Hebrew and Yiddish
assert.deepEqual(find('איד'), ['yid']);
assert.deepEqual(find('אידן'), ['yidn']);
assert.deepEqual(find('אידיש'), []);
assert.deepEqual(find('שָׁלוֹם'), ['shalom']);
assert.deepEqual(find('עליכם'), ['shalom']);
assert.deepEqual(find('חב״ד'), ['chabad']);
assert.deepEqual(find('חב'), []);
assert.equal(norm('שלום'), norm('שלומ'));

// The real list of pages
const pages = JSON.parse(readFileSync(resolve('src/data/static/SIDX.json'), 'utf8')) as SearchEntry[];
const inPages = finder(pages);
assert.ok(inPages('Yoma Depagra').length > 0);
assert.deepEqual(inPages('oma epagra'), []);

console.log('search ok');
