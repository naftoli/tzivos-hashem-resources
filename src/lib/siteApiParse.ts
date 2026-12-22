import type { LanguageFile, LanguagePack, SiteLanguage } from './languages';
import type { SearchEntry } from './search';

export interface RemoteSearchHit extends SearchEntry {
  href?: string | null;
}

export function pageHtmlFrom(data: unknown): string | null {
  if (!data || typeof data !== 'object') return null;
  const html = (data as { html?: unknown }).html;
  return typeof html === 'string' && html !== '' ? html : null;
}

export function languagesFrom(data: unknown): SiteLanguage[] | null {
  if (!data || typeof data !== 'object') return null;
  const languages = (data as { languages?: unknown }).languages;
  if (!Array.isArray(languages)) return null;
  const listed: SiteLanguage[] = [];
  for (const item of languages) {
    if (!item || typeof item !== 'object') continue;
    const language = item as { id?: unknown; name?: unknown; rtl?: unknown; strings?: unknown };
    if (typeof language.id !== 'number' || typeof language.name !== 'string' || language.name.trim() === '') {
      continue;
    }
    if (language.strings && typeof language.strings === 'object' && !filledMap(language.strings as Record<string, unknown>)) {
      continue;
    }
    listed.push({ id: language.id, name: language.name, rtl: Boolean(language.rtl) });
  }
  return listed;
}

function filledMap(map: Record<string, unknown>): boolean {
  return Object.values(map).some((value) => typeof value === 'string' && value.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim() !== '');
}

export function languagePackFrom(data: unknown, id: number): LanguagePack | null {
  if (!data || typeof data !== 'object') return null;
  const pack = data as Partial<LanguagePack>;
  if (typeof pack.name !== 'string' || !pack.strings || typeof pack.strings !== 'object') return null;
  const files: LanguageFile[] = Array.isArray(pack.files) ? pack.files : [];
  return {
    id: typeof pack.id === 'number' ? pack.id : id,
    name: pack.name,
    rtl: Boolean(pack.rtl),
    strings: pack.strings,
    files,
  };
}

export interface RallyLink {
  label: string;
  file: string | null;
  embed: string | null;
  href: string | null;
  article: string | null;
}

export interface RallySicha {
  title: string;
  pages: number | null;
  links: RallyLink[];
}

export interface RallyItem {
  id: number;
  week: string;
  parsha: string;
  date: string;
  current: boolean;
  learnt: boolean;
  sichos: RallySicha[];
}

export interface RallyList {
  currentId: number | null;
  rallies: RallyItem[];
}

function httpsUrl(value: unknown): string | null {
  if (typeof value !== 'string' || value === '') return null;
  try {
    const url = new URL(value);
    return url.protocol === 'https:' ? value : null;
  } catch {
    return null;
  }
}

function rallyLinkFrom(value: unknown): RallyLink | null {
  if (!value || typeof value !== 'object') return null;
  const row = value as Record<string, unknown>;
  if (typeof row.label !== 'string' || row.label === '') return null;
  const file = typeof row.file === 'string' && /^[A-Za-z0-9_-]+$/.test(row.file) ? row.file : null;
  const article = typeof row.article === 'string' && /^(sie|chabad)-\d+$/.test(row.article) ? row.article : null;
  return { label: row.label, file, embed: httpsUrl(row.embed), href: httpsUrl(row.href), article };
}

function rallyFrom(value: unknown): RallyItem | null {
  if (!value || typeof value !== 'object') return null;
  const row = value as Record<string, unknown>;
  if (typeof row.id !== 'number' || typeof row.week !== 'string' || !Array.isArray(row.sichos)) return null;
  const sichos: RallySicha[] = [];
  for (const sicha of row.sichos) {
    if (!sicha || typeof sicha !== 'object') return null;
    const item = sicha as Record<string, unknown>;
    if (typeof item.title !== 'string' || !Array.isArray(item.links)) return null;
    const links: RallyLink[] = [];
    for (const link of item.links) {
      const parsed = rallyLinkFrom(link);
      if (!parsed) return null;
      links.push(parsed);
    }
    sichos.push({
      title: item.title,
      pages: typeof item.pages === 'number' ? item.pages : null,
      links,
    });
  }
  return {
    id: row.id,
    week: row.week,
    parsha: typeof row.parsha === 'string' ? row.parsha : '',
    date: typeof row.date === 'string' ? row.date : '',
    current: row.current === true,
    learnt: row.learnt === true,
    sichos,
  };
}

export function ralliesFrom(data: unknown): RallyList | null {
  if (!data || typeof data !== 'object') return null;
  const body = data as { current_id?: unknown; rallies?: unknown };
  if (!Array.isArray(body.rallies)) return null;
  const rallies: RallyItem[] = [];
  for (const row of body.rallies) {
    const rally = rallyFrom(row);
    if (!rally) return null;
    rallies.push(rally);
  }
  return { currentId: typeof body.current_id === 'number' ? body.current_id : null, rallies };
}

export function searchHitsFrom(data: unknown): RemoteSearchHit[] | null {
  if (!data || typeof data !== 'object') return null;
  const results = (data as { results?: unknown }).results;
  return Array.isArray(results) ? (results as RemoteSearchHit[]) : null;
}
