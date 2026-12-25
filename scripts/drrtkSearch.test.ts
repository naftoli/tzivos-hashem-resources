import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import {
  bookTitle,
  foldText,
  markMatches,
  passagePdfHref,
  readPassages,
  searchPassages,
  summarize,
  type DrrtkIndexFile,
} from '../src/lib/drrtkSearch.ts';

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
assert.equal(pageOf(overPage.text.slice(0, 40)), 8);
assert.equal(pageOf(overPage.text.slice(overPage.breaks[0][0] + 1)), 9);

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
