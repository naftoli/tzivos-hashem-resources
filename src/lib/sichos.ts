import catalogJson from '../data/sichosCatalog.json' with { type: 'json' };

export interface SichosItem {
  yid: string;
  eid: string;
  book: string;
  bookTopicYi: string;
  englishBook: string;
  ySection: string;
  eSection: string;
  yGeneral: string;
  eGeneral: string;
  ySpecific: string;
  eSpecific: string;
  yOverview: string;
  eOverview: string;
  yVolume: string;
  eVolume: string;
  ySheetFile: string;
  eSheetFile: string;
  yFile: string;
  eFile: string;
  yHref: string;
  eHref: string;
  yText: string;
  eText: string;
  sectionId: string;
  generalId: string;
  specificId: string;
  pageId: string;
}

export interface SichosSpecific {
  id: string;
  yi: string;
  en: string;
  sichos: string[];
}

export interface SichosGeneral {
  id: string;
  yi: string;
  en: string;
  specifics: SichosSpecific[];
}

export interface SichosSection {
  id: string;
  yi: string;
  en: string;
  generals: SichosGeneral[];
}

export interface SichosBook {
  id: string;
  number: string;
  topicYi: string;
  sections: SichosSection[];
}

export interface SichosCatalog {
  yiddishFolder: string;
  englishFolder: string;
  books: SichosBook[];
  sichos: SichosItem[];
}

export const SICHOS_CATALOG = catalogJson as SichosCatalog;

const BY_ID = new Map<string, SichosItem>();
for (const item of SICHOS_CATALOG.sichos) {
  BY_ID.set(item.yid, item);
  BY_ID.set(item.eid, item);
  BY_ID.set(item.pageId, item);
}

const OVERVIEW_BY_FILE = new Map<string, string>();
for (const item of SICHOS_CATALOG.sichos) {
  if (item.yFile) OVERVIEW_BY_FILE.set(item.yFile, item.yOverview.trim());
  if (item.eFile) OVERVIEW_BY_FILE.set(item.eFile, item.eOverview.trim());
}

/** The overview in the language of this PDF, or '' when the sicha has none. */
export function overviewForFile(fileName: string): string {
  return OVERVIEW_BY_FILE.get(fileName) ?? '';
}

export function sichaById(id: string): SichosItem | undefined {
  return BY_ID.get(id) ?? BY_ID.get(id.toUpperCase()) ?? BY_ID.get(id.toLowerCase());
}

export function englishIdFor(yiddishId: string): string {
  const id = yiddishId.trim().toUpperCase();
  return /^Y\d+$/.test(id) ? `E${id.slice(1)}` : '';
}

export function yiddishIdsFromCell(cell: string): string[] {
  const found = String(cell || '').match(/[YE]\d+/gi) ?? [];
  const out: string[] = [];
  for (const raw of found) {
    const id = raw.toUpperCase();
    const yid = id.startsWith('E') ? `Y${id.slice(1)}` : id;
    if (!out.includes(yid)) out.push(yid);
  }
  return out;
}

export function cellHasSichaId(cell: string): boolean {
  return yiddishIdsFromCell(cell).length > 0;
}

export function bookByPage(pageId: string): SichosBook | undefined {
  return SICHOS_CATALOG.books.find((b) => pageId === b.id || pageId.startsWith(`${b.id}-`));
}

export function sectionByPage(pageId: string): { book: SichosBook; section: SichosSection } | undefined {
  for (const book of SICHOS_CATALOG.books) {
    for (const section of book.sections) {
      if (pageId === section.id || pageId.startsWith(`${section.id}-`)) return { book, section };
    }
  }
  return undefined;
}

export function generalByPage(pageId: string): { book: SichosBook; section: SichosSection; general: SichosGeneral } | undefined {
  const hit = sectionByPage(pageId);
  if (!hit) return undefined;
  for (const general of hit.section.generals) {
    if (pageId === general.id || pageId.startsWith(`${general.id}-`)) {
      return { ...hit, general };
    }
  }
  return undefined;
}

export function specificByPage(pageId: string): {
  book: SichosBook;
  section: SichosSection;
  general: SichosGeneral;
  specific: SichosSpecific;
} | undefined {
  const hit = generalByPage(pageId);
  if (!hit) return undefined;
  const specific = hit.general.specifics.find((s) => s.id === pageId);
  return specific ? { ...hit, specific } : undefined;
}

export function bookLabel(book: SichosBook): string {
  return `Book ${book.number} · ${book.topicYi}`;
}
