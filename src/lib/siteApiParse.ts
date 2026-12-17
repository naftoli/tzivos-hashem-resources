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
  return Array.isArray(languages) ? (languages as SiteLanguage[]) : null;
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

export function searchHitsFrom(data: unknown): RemoteSearchHit[] | null {
  if (!data || typeof data !== 'object') return null;
  const results = (data as { results?: unknown }).results;
  return Array.isArray(results) ? (results as RemoteSearchHit[]) : null;
}
