/**
 * Visitor language choice. English stays the site's language until someone picks another.
 * A translation that was left empty is not in the map, so that word stays English.
 */

export interface SiteLanguage {
  id: number;
  name: string;
  rtl: boolean;
}

export interface LanguageFile {
  id: number;
  name: string;
  href: string;
}

export interface LanguagePack {
  id: number;
  name: string;
  rtl: boolean;
  strings: Record<string, string>;
  files: LanguageFile[];
}

export function normalizeText(text: string): string {
  return text.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
}

export function isRtlName(name: string): boolean {
  const n = name.trim().replace(/\s+/g, ' ').toLowerCase();
  return n === 'yiddish' || n === 'heimishe yiddish' || n === 'hebrew';
}

/** A filled-in translation for this exact key, or null when it was left blank. */
function filledTranslation(map: Record<string, string>, key: string): string | null {
  const next = map[key];
  if (next == null || normalizeText(next) === '') return null;
  return next;
}

/** True when at least one translation was filled in. An empty map is not a language the site can show. */
export function hasFilledTranslations(map: Record<string, string> | null | undefined): boolean {
  if (!map) return false;
  return Object.values(map).some((value) => typeof value === 'string' && normalizeText(value) !== '');
}

/** The English string, or its translation when one was filled in. */
export function lookupTranslation(english: string, map: Record<string, string>): string {
  return filledTranslation(map, normalizeText(english)) ?? english;
}

/** Replace one text node's words, keeping the spaces around them. */
export function translatedText(raw: string, map: Record<string, string>): string {
  const key = normalizeText(raw);
  if (!key) return raw;
  const next = filledTranslation(map, key);
  if (next == null) return raw;
  const lead = raw.match(/^\s*/)?.[0] ?? '';
  const trail = raw.match(/\s*$/)?.[0] ?? '';
  return lead + next + trail;
}

const SKIP = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT']);

/** Walk the saved page HTML and replace English text that has a translation. */
export function applyTranslations(root: ParentNode, map: Record<string, string>): void {
  if (!Object.keys(map).length) return;
  const doc = root instanceof Document ? root : root.ownerDocument;
  if (!doc) return;
  const walker = doc.createTreeWalker(root, NodeFilter.SHOW_TEXT);
  const nodes: Text[] = [];
  let current = walker.nextNode();
  while (current) {
    nodes.push(current as Text);
    current = walker.nextNode();
  }
  for (const node of nodes) {
    const parent = node.parentElement;
    if (!parent || SKIP.has(parent.tagName) || parent.closest('script, style, noscript')) continue;
    const next = translatedText(node.nodeValue ?? '', map);
    if (next !== node.nodeValue) node.nodeValue = next;
  }
  const elements = root instanceof Element || root instanceof Document
    ? root.querySelectorAll('[title], [alt], [aria-label], [placeholder]')
    : [];
  elements.forEach((el) => {
    for (const attr of ['title', 'alt', 'aria-label', 'placeholder']) {
      const value = el.getAttribute(attr);
      if (!value) continue;
      const next = lookupTranslation(value, map);
      if (next !== value) el.setAttribute(attr, next);
    }
  });
}
