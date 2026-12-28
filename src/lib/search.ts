/**
 * The site search of the header (`#siteSearch`/`#srchPanel`) — a fully
 * client-side, whole-word, Hebrew-aware search over `SIDX.json`'s ~604
 * `{g, t, k, x}` entries (`g` = target page id for navigation, `t` = title,
 * `k` = category/breadcrumb-ish label, `x` = body text for deeper matching).
 *
 * Kept as a pure module (no DOM) — the legacy `run()` mutated `#srchPanel`
 * directly and cached `_t`/`_h` fields onto each SIDX entry the
 * first time it was touched; here that memoization is done once up front in
 * `indexEntries` instead of lazily on first search, since the whole array is
 * small and imported eagerly anyway.
 */
import { foldText, indexOfWords } from './wholeWords.ts';

export interface SearchEntry {
  g: string;
  t: string;
  k?: string;
  x?: string;
  /** Set when the result is a file the person may open. The panel opens this address. */
  href?: string | null;
}

interface IndexedEntry extends SearchEntry {
  _t: string;
  _h: string;
}

export interface SearchResult {
  score: number;
  entry: SearchEntry;
}

/** The text as it is compared, see `foldText`. A final Hebrew letter counts as the ordinary one. */
export function norm(s: string): string {
  return foldText(String(s))
    .replace(/ך/g, 'כ')
    .replace(/ם/g, 'מ')
    .replace(/ן/g, 'נ')
    .replace(/ף/g, 'פ')
    .replace(/ץ/g, 'צ');
}

/** One-time memoization pass, equivalent to the legacy lazy `_t`/`_h` caching. */
function indexEntry(e: SearchEntry): IndexedEntry {
  return { ...e, _t: norm(e.t), _h: norm(`${e.t || ''} ${e.k || ''} ${e.x || ''}`) };
}

/** Builds a reusable search index from the raw SIDX entries. */
export function buildSearchIndex(entries: SearchEntry[]): IndexedEntry[] {
  return entries.map(indexEntry);
}

/**
 * Up to 20 results, best first: the phrase at the start of the title, in the
 * title, or in the text, then all of its words in the title or in the text.
 * Only whole words count. An empty array means "no matches" or "query too
 * short" — same as the legacy panel closing.
 */
export function searchSite(query: string, index: IndexedEntry[]): SearchResult[] {
  const qn = norm(query);
  if (qn.length < 2) return [];
  const words = qn.split(' ');

  const res: Array<[number, number, SearchEntry]> = [];
  for (const e of index) {
    const inTitle = indexOfWords(e._t, qn);
    let sc = -1;
    if (inTitle === 0) sc = 0;
    else if (inTitle > 0) sc = 1;
    else if (indexOfWords(e._h, qn) >= 0) sc = 2;
    else if (words.every((w) => indexOfWords(e._t, w) >= 0)) sc = 3;
    else if (words.every((w) => indexOfWords(e._h, w) >= 0)) sc = 4;
    if (sc > -1) res.push([sc, e.t.length, e]);
  }

  res.sort((a, b) => a[0] - b[0] || a[1] - b[1]);
  return res.slice(0, 20).map(([score, , entry]) => ({ score, entry }));
}
