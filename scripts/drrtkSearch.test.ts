import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import {
  bookTitle,
  markMatches,
  passagePdfHref,
  readPassages,
  searchPassages,
  summarize,
  type DrrtkIndexFile,
} from '../src/lib/drrtkSearch.ts';
import { foldText } from '../src/lib/wholeWords.ts';

const index = JSON.parse(readFileSync(resolve('src/data/drrtkSearchIndex.json'), 'utf8')) as DrrtkIndexFile;
const passages = readPassages(index);
const find = (query: string) => searchPassages(passages, query);

// Every PDF of the two sets of books is in the index, and has passages
const pdfs = readdirSync(resolve('public/sichos')).filter((name) => /^(DRRTK|TRSTC)\b.*\.pdf$/.test(name));
assert.deepEqual(
  [...new Set(passages.map((p) => p.file))].sort(),
  pdfs.sort(),
  'the PDFs changed: run `npm run build:drrtk-search`',
);
for (const lang of ['yi', 'en'] as const) {
  assert.deepEqual([...new Set(passages.filter((p) => p.lang === lang).map((p) => p.volume))], [1, 2, 3, 4, 5, 6]);
}

// The text is decoded: no letters of the old font encoding, no private codes
for (const p of passages) {
  if (p.lang === 'yi') assert.doesNotMatch(p.text, /[A-Za-z]/, p.file);
  assert.doesNotMatch(`${p.text} ${p.origin}`, /\b[YE]\d{3}\b|[\uFFFD\uE000-\uF8FF]/, p.file);
  assert.ok(p.breaks.every(([offset, page]) => offset > 0 && offset < p.text.length && page > p.page), p.file);
}

// Comparing: vowel points, quotes, hyphens and capitals make no difference
assert.equal(foldText('"יצר",'), 'יצר');
assert.equal(foldText('יֵצֶר'), 'יצר');
assert.equal(foldText('דאָס'), foldText('דאס'));
assert.equal(foldText('\uFB2Fלע'), foldText('אָלע'));
assert.equal(foldText('ײַן'), 'יין');
assert.equal(foldText("משיח'ן"), 'משיחן');
assert.equal(foldText('בר-מצוה'), foldText('בר מצוה'));
assert.equal(foldText('  Don’t — STOP! '), 'dont stop');
assert.equal(foldText('ﬁ'), 'fi');
// The apostrophe of a possessive ends the word, the one inside a word does not
assert.equal(foldText('the Rebbe’s "sicha"'), 'the rebbe s sicha');
assert.equal(foldText('חב"ד'), 'חבד');

// The matches are marked in the text as printed
assert.deepEqual(markMatches('דעם "יצר", וואָס', ['יצר']), [
  { text: 'דעם "', match: false },
  { text: 'יצר', match: true },
  { text: '", וואָס', match: false },
]);
assert.deepEqual(
  markMatches('דער יֵצֶר הרע', ['יצר']).filter((part) => part.match),
  [{ text: 'יֵצֶר', match: true }],
);
assert.deepEqual(
  markMatches('Torah and torah', ['torah']).map((part) => part.text),
  ['Torah', ' and ', 'torah'],
);
assert.deepEqual(
  markMatches('a “Commander-in-Chief,” he', [foldText('commander in chief')]).filter((part) => part.match),
  [{ text: 'Commander-in-Chief', match: true }],
);

// Only whole words are marked, and a passage with only part of the word is not found
const texts = [
  'He was in danger, and the stranger was dangerous.',
  'Danger! "Anger" is like a fire: anger. (ANGER)',
  'The manager put his coat on a hanger.',
  'Control your anger-pangs; anger’s end is near a stranger.',
  'דער אידישער קינד',
  'אַ אִיד, און נאָך "איד" און אידן',
  'שלום־עליכם',
  "דעם רבי'נס שמחה",
];
const sample = readPassages({ files: ['TRSTC vol. 1, p. 1.pdf'], origins: [], passages: texts.map((text) => [0, 1, 1, text, -1]) });
const foundIn = (query: string) => searchPassages(sample, query).hits.map((hit) => hit.passage.id);
const marked = (id: number, query: string) =>
  markMatches(texts[id], searchPassages(sample, query).terms)
    .filter((part) => part.match)
    .map((part) => part.text);
for (const query of ['anger', 'Anger', '"anger"', 'anger.', '(anger)']) assert.deepEqual(foundIn(query), [1, 3], query);
assert.deepEqual(foundIn('danger'), [0, 1]);
assert.deepEqual(foundIn('ange'), []);
assert.deepEqual(marked(1, 'anger'), ['Anger', 'anger', 'ANGER']);
assert.deepEqual(marked(3, 'anger'), ['anger', 'anger']);
assert.deepEqual(marked(0, 'anger'), []);
assert.deepEqual(foundIn('איד'), [5]);
assert.deepEqual(marked(5, 'איד'), ['אִיד', 'איד']);
assert.deepEqual(foundIn('אידן'), [5]);
assert.deepEqual(foundIn('עליכם'), [6]);
assert.deepEqual(foundIn('רבי'), []);

// A phrase, and separate words, are whole words too
assert.deepEqual(foundIn('like a fire'), [1]);
assert.deepEqual(foundIn('like a fir'), []);
assert.deepEqual(foundIn('stranger anger'), [3]);
assert.deepEqual(marked(3, 'stranger anger'), ['anger', 'anger', 'stranger']);
assert.deepEqual(foundIn('anger manager'), []);

// The same in the books, which have `danger` and `stranger` but not `anger`
assert.equal(find('anger').hits.length, 0);
assert.ok(find('danger').hits.length > 0);
for (const word of ['king', 'איד']) {
  const { hits } = find(word);
  assert.ok(hits.length > 0, word);
  for (const { passage } of hits) {
    const parts = markMatches(passage.text, [word]).filter((part) => part.match);
    assert.ok(parts.length > 0 && parts.every((part) => foldText(part.text) === word), passage.text);
  }
}

// יצר is on pages 5, 9 and 10 of the first Yiddish volume
const yetzer = find('יצר').hits;
const start = yetzer.filter(({ passage }) => passage.lang === 'yi' && passage.volume === 1);
const page5 = start.filter((hit) => hit.page === 5);
assert.equal(page5.length, 1);
assert.equal(
  page5[0].passage.text,
  'דער טעם פאַרוואָס יעדער איד – אָנהויבנדיק פון גאָר קליינע קינדער – ווערט אָנגערופן מיטן נאָמען "צבאות השם", ' +
    'איז ווייל כדי צו דינען דעם אויבערשטן, פאָדערט זיך פון אַ אידן צו פירן אַ מלחמה קעגן דעם "יצר", ' +
    'וואָס זוכט מבלבל זיין און שטערן אַ אידן פון עבודת השם.',
);
assert.equal(
  page5[0].passage.origin,
  '(1) לילדי ישראל אשר לפני גיל בר-בת מצוה - חול המועד סוכות תשמ"א (נדפס בלקוטי שיחות חלק יט ע\' 575 ואילך).',
);
assert.match(passagePdfHref(page5[0]), /\/sichos\/DRRTK%20vol%201%20-%20p%204-7\.pdf#page=1$/);
assert.equal(bookTitle('yi', 1), 'דער רבי רעדט צו קינדער חלק א');
for (const page of [9, 10]) {
  assert.ok(start.some((hit) => hit.page === page && hit.passage.file === 'DRRTK vol 1 - p 8-10.pdf'));
}
assert.deepEqual(find('"יֵצֶר"').hits, yetzer);

// English
const english = find('YETZER HARA').hits;
assert.ok(english.length > 100);
assert.ok(english.every(({ passage }) => passage.lang === 'en' && /yetzer.hara/i.test(passage.text)));
assert.match(passagePdfHref(english[0]), /\/sichos\/TRSTC%20vol\.%20\d,%20p\.%20[\d-]+\.pdf#page=\d+$/);
assert.equal(bookTitle('en', 2), 'The Rebbe Speaks to Children Vol. 2');

// A paragraph over two pages is cited at the page the word is on
const overPage = passages.find((p) => p.file === 'DRRTK vol 1 - p 8-10.pdf' && p.breaks[0]?.[1] === 9);
assert.ok(overPage);
const pageOf = (query: string) => find(query).hits.find((hit) => hit.passage === overPage)?.page;
assert.equal(pageOf(overPage.text.slice(0, overPage.text.indexOf(' ', 40))), 8);
assert.equal(pageOf(overPage.text.slice(overPage.breaks[0][0])), 9);

// Words that are nowhere next to each other
const apart = find('hara yetzer torah');
assert.equal(apart.asPhrase, false);
assert.ok(apart.hits.length > 0);
assert.equal(find('zzzz').hits.length, 0);
assert.equal(find(' א" ').hits.length, 0);

// The line above the results
const pick = (...pages: number[]) => pages.map((page) => ({ ...page5[0], page }));
assert.equal(summarize(pick(5, 9, 10)), '3 passages found - pages 5, 9 and 10');
assert.equal(summarize(pick(5, 5)), '2 passages found - page 5');
assert.equal(summarize(pick(5)), '1 passage found - page 5');
assert.equal(summarize([...pick(5), english[0]]), '2 passages found in 2 books');
assert.equal(summarize([]), 'No passages found');

console.log('drrtkSearch tests passed');
