/**
 * Passage search in the Der Rebbe Ret Tzu Kinder books, Yiddish and English.
 * The passages come from the PDFs: `scripts/build-drrtk-search-index.py` writes `src/data/drrtkSearchIndex.json`.
 */
import { sichosPdfHref } from './sichosPdf.ts';

export type BookLang = 'yi' | 'en';

/** What the script writes. A break is where a paragraph runs over to the next printed page. */
export interface DrrtkIndexFile {
  files: string[];
  origins: string[];
  /** [file, printed page, page of the PDF file, text, origin or -1, breaks as [offset, printed page, page of the PDF file]] */
  passages: Array<
    [number, number, number, string, number] | [number, number, number, string, number, Array<[number, number, number]>]
  >;
}

export interface Passage {
  id: number;
  file: string;
  lang: BookLang;
  volume: number;
  page: number;
  sheet: number;
  text: string;
  origin: string;
  breaks: Array<[number, number, number]>;
  /** The text as it is compared, see `foldText`. */
  folded: string;
}

export interface SearchHit {
  passage: Passage;
  /** The printed page of the first match, and its page in the PDF file. */
  page: number;
  sheet: number;
}

export interface SearchResult {
  /** What was looked for: the whole phrase, or its separate words when the phrase is nowhere in the books. */
  terms: string[];
  asPhrase: boolean;
  hits: SearchHit[];
}

export interface TextPart {
  text: string;
  match: boolean;
}

export const MIN_QUERY_LETTERS = 2;

const LIGATURES: Record<string, string> = { װ: 'וו', ױ: 'וי', ײ: 'יי' };
const FOLDED: string[] = [];

/** Vowel points and quotes are left out, other punctuation is a space, capitals are small letters. */
function foldChar(char: string): string {
  let out = '';
  for (const c of char.normalize('NFKD')) {
    if (/[\p{M}\p{Cf}"'`´“”„‟‘’‚‛׳״]/u.test(c)) continue;
    out += /[\p{L}\p{N}]/u.test(c) ? (LIGATURES[c] ?? c.toLowerCase()) : ' ';
  }
  return out.trim() || (out ? ' ' : '');
}

/** The text as it is compared. `map` gets, for every letter of the result, where it is in the text. */
export function foldText(text: string, map?: number[]): string {
  let out = '';
  let space = -1;
  for (let i = 0; i < text.length; i += 1) {
    const code = text.charCodeAt(i);
    const folded = (FOLDED[code] ??= foldChar(text[i]));
    if (!folded) continue;
    if (folded === ' ') {
      if (out && space < 0) space = i;
      continue;
    }
    if (space >= 0) {
      out += ' ';
      map?.push(space);
      space = -1;
    }
    out += folded;
    if (map) for (let j = 0; j < folded.length; j += 1) map.push(i);
  }
  return out;
}

/** The volume and language of a file. The file names are those of the two sets of PDFs. */
function bookOf(file: string): { lang: BookLang; volume: number } {
  return { lang: file.startsWith('DRRTK') ? 'yi' : 'en', volume: Number(/vol\.? (\d+)/.exec(file)?.[1]) };
}

export function readPassages(index: DrrtkIndexFile, from = 0, to = index.passages.length): Passage[] {
  return index.passages.slice(from, to).map(([fileId, page, sheet, text, origin, breaks], i) => {
    const file = index.files[fileId];
    return {
      id: from + i,
      file,
      ...bookOf(file),
      page,
      sheet,
      text,
      origin: index.origins[origin] ?? '',
      breaks: breaks ?? [],
      folded: foldText(text),
    };
  });
}

function toHit(passage: Passage, terms: string[]): SearchHit {
  if (passage.breaks.length) {
    const map: number[] = [];
    const folded = foldText(passage.text, map);
    const first = map[Math.min(...terms.map((term) => folded.indexOf(term)))];
    const last = passage.breaks.filter(([offset]) => offset <= first).pop();
    if (last) return { passage, page: last[1], sheet: last[2] };
  }
  return { passage, page: passage.page, sheet: passage.sheet };
}

/** Passages with the phrase, in the order of the books. Part of a word is enough. */
export function searchPassages(passages: Passage[], query: string): SearchResult {
  const phrase = foldText(query);
  if (phrase.replace(/ /g, '').length < MIN_QUERY_LETTERS) return { terms: [], asPhrase: true, hits: [] };
  const found = (terms: string[]) =>
    passages.filter((p) => terms.every((term) => p.folded.includes(term))).map((p) => toHit(p, terms));

  const hits = found([phrase]);
  const words = [...new Set(phrase.split(' '))].filter((word) => word.length >= MIN_QUERY_LETTERS);
  if (hits.length || words.length < 2) return { terms: [phrase], asPhrase: true, hits };
  return { terms: words, asPhrase: false, hits: found(words) };
}

/** The paragraph as printed, cut where the matches begin and end. */
export function markMatches(text: string, terms: string[]): TextPart[] {
  const map: number[] = [];
  const folded = foldText(text, map);
  const marked = new Array<boolean>(text.length).fill(false);
  for (const term of terms) {
    for (let at = folded.indexOf(term); term && at >= 0; at = folded.indexOf(term, at + term.length)) {
      let end = map[at + term.length - 1] + 1;
      while (end < text.length && /\p{M}/u.test(text[end])) end += 1;
      marked.fill(true, map[at], end);
    }
  }
  const parts: TextPart[] = [];
  for (let i = 0; i < text.length; i += 1) {
    const last = parts[parts.length - 1];
    if (last && last.match === marked[i]) last.text += text[i];
    else parts.push({ text: text[i], match: marked[i] });
  }
  return parts;
}

export function bookTitle(lang: BookLang, volume: number): string {
  return lang === 'yi'
    ? `דער רבי רעדט צו קינדער חלק ${'אבגדהו'[volume - 1]}`
    : `The Rebbe Speaks to Children Vol. ${volume}`;
}

export function passagePdfHref(hit: SearchHit): string {
  return `${sichosPdfHref(hit.passage.file)}#page=${hit.sheet}`;
}

const MAX_PAGES_LISTED = 12;

function listPages(pages: number[]): string {
  if (pages.length === 1) return `page ${pages[0]}`;
  if (pages.length > MAX_PAGES_LISTED) {
    const listed = pages.slice(0, MAX_PAGES_LISTED);
    return `pages ${listed.join(', ')} and ${pages.length - listed.length} more`;
  }
  return `pages ${pages.slice(0, -1).join(', ')} and ${pages[pages.length - 1]}`;
}

/** `3 passages found - pages 5, 9 and 10`, or `40 passages found in 7 books`. */
export function summarize(hits: SearchHit[]): string {
  if (!hits.length) return 'No passages found';
  const count = `${hits.length.toLocaleString('en-US')} ${hits.length === 1 ? 'passage' : 'passages'} found`;
  const books = new Set(hits.map(({ passage }) => `${passage.lang}${passage.volume}`));
  if (books.size > 1) return `${count} in ${books.size} books`;
  const pages = [...new Set(hits.map((hit) => hit.page))].sort((a, b) => a - b);
  return `${count} - ${listPages(pages)}`;
}
