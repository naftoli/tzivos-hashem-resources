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

export type RallyStatus = 'learned' | 'this_week' | 'missed' | 'not_scheduled';

export interface RallyItem {
  id: number;
  title: string;
  date: string;
  year: string;
  current: boolean;
  used: boolean;
  learnt: boolean;
  status: RallyStatus;
  pages: number | null;
  links: RallyLink[];
}

export interface RallyProgress {
  scheduled_learned: number;
  scheduled_total: number;
  total_learned: number;
  total: number;
  learned: number;
  this_week: number;
  missed: number;
  not_scheduled: number;
}

export interface RallyList {
  currentId: number | null;
  progress: RallyProgress;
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

function linksFrom(value: unknown): RallyLink[] | null {
  if (!Array.isArray(value)) return null;
  const links: RallyLink[] = [];
  for (const link of value) {
    const parsed = rallyLinkFrom(link);
    if (!parsed) return null;
    links.push(parsed);
  }
  return links;
}

/** The Rally of the Week is still open, so it is "this week" and not "missed" until another rally replaces it. */
export function rallyStatus(rally: Pick<RallyItem, 'learnt' | 'current' | 'used'>): RallyStatus {
  if (rally.learnt) return 'learned';
  if (rally.current) return 'this_week';
  return rally.used ? 'missed' : 'not_scheduled';
}

function rallyFrom(value: unknown): RallyItem | null {
  if (!value || typeof value !== 'object') return null;
  const row = value as Record<string, unknown>;
  if (typeof row.id !== 'number') return null;
  const title = typeof row.title === 'string' ? row.title : typeof row.week === 'string' ? row.week : '';
  if (title === '') return null;
  let links = linksFrom(row.links);
  let pages = typeof row.pages === 'number' ? row.pages : null;
  if (!links && Array.isArray(row.sichos) && row.sichos[0] && typeof row.sichos[0] === 'object') {
    const sicha = row.sichos[0] as Record<string, unknown>;
    links = linksFrom(sicha.links);
    if (typeof sicha.pages === 'number') pages = sicha.pages;
  }
  if (!links) return null;
  const learnt = row.learnt === true;
  const current = row.current === true;
  const used = row.used === true || current;
  return {
    id: row.id,
    title,
    date: typeof row.date === 'string' ? row.date : '',
    year: typeof row.year === 'string' ? row.year : '',
    current,
    used,
    learnt,
    status: rallyStatus({ learnt, current, used }),
    pages,
    links,
  };
}

function count(value: unknown): number {
  return typeof value === 'number' && Number.isFinite(value) ? value : 0;
}

function progressFrom(value: unknown, rallies: RallyItem[]): RallyProgress {
  const thisWeek = rallies.filter((rally) => rally.status === 'this_week').length;
  if (value && typeof value === 'object') {
    const row = value as Record<string, unknown>;
    // An admin deployed before "This week" sends no this_week and counts that rally as missed.
    const countedAsMissed = typeof row.this_week === 'number' ? 0 : thisWeek;
    return {
      scheduled_learned: count(row.scheduled_learned),
      scheduled_total: count(row.scheduled_total),
      total_learned: count(row.total_learned),
      total: count(row.total) || rallies.length,
      learned: count(row.learned),
      this_week: typeof row.this_week === 'number' ? count(row.this_week) : thisWeek,
      missed: Math.max(0, count(row.missed) - countedAsMissed),
      not_scheduled: count(row.not_scheduled),
    };
  }
  const learned = rallies.filter((rally) => rally.status === 'learned').length;
  const missed = rallies.filter((rally) => rally.status === 'missed').length;
  const notScheduled = rallies.filter((rally) => rally.status === 'not_scheduled').length;
  const scheduled = rallies.filter((rally) => rally.used);
  return {
    scheduled_learned: scheduled.filter((rally) => rally.learnt).length,
    scheduled_total: scheduled.length,
    total_learned: learned,
    total: rallies.length,
    learned,
    this_week: thisWeek,
    missed,
    not_scheduled: notScheduled,
  };
}

export function ralliesFrom(data: unknown): RallyList | null {
  if (!data || typeof data !== 'object') return null;
  const body = data as { current_id?: unknown; rallies?: unknown; progress?: unknown };
  if (!Array.isArray(body.rallies)) return null;
  const rallies: RallyItem[] = [];
  for (const row of body.rallies) {
    const rally = rallyFrom(row);
    if (!rally) return null;
    rallies.push(rally);
  }
  return {
    currentId: typeof body.current_id === 'number' ? body.current_id : null,
    progress: progressFrom(body.progress, rallies),
    rallies,
  };
}

export function searchHitsFrom(data: unknown): RemoteSearchHit[] | null {
  if (!data || typeof data !== 'object') return null;
  const results = (data as { results?: unknown }).results;
  return Array.isArray(results) ? (results as RemoteSearchHit[]) : null;
}
