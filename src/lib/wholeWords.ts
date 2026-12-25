/**
 * Comparing text by whole words, for every search box of the site: `anger` is found in `Anger,` and never in `danger`.
 * Works for Hebrew and Yiddish as well as English. The admin's `SiteSearch.php` keeps to the same rules.
 */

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

/** The apostrophe of `Rebbe's`, which ends the word. The one of `don't`, `חב"ד` or `מ'האָט` is inside a word. */
function isPossessive(text: string, at: number): boolean {
  return /['’]/.test(text[at]) && /^[a-z]['’]s(?![\p{L}\p{N}\p{M}])/iu.test(text.slice(at - 1, at + 4));
}

/**
 * The text as it is compared: words of letters and digits with one space between them.
 * `map` gets, for every letter of the result, where it is in the text.
 */
export function foldText(text: string, map?: number[]): string {
  let out = '';
  let space = -1;
  for (let i = 0; i < text.length; i += 1) {
    const code = text.charCodeAt(i);
    const folded = isPossessive(text, i) ? ' ' : (FOLDED[code] ??= foldChar(text[i]));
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

/** Where `term` (a word or a phrase) begins in `folded` as whole words, or -1. Both come from `foldText`. */
export function indexOfWords(folded: string, term: string, from = 0): number {
  if (!term) return -1;
  for (let at = folded.indexOf(term, from); at >= 0; at = folded.indexOf(term, at + 1)) {
    const end = at + term.length;
    if ((at === 0 || folded[at - 1] === ' ') && (end === folded.length || folded[end] === ' ')) return at;
  }
  return -1;
}
