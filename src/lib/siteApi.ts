import type { LanguagePack, SiteLanguage } from '@/lib/languages';
import { phpUrl } from '@/lib/phpUrl';
import {
  languagePackFrom,
  languagesFrom,
  pageHtmlFrom,
  searchHitsFrom,
  type RemoteSearchHit,
} from '@/lib/siteApiParse';

/**
 * The public site asks Mashpia's siteApi.php (next to checkAuth.php).
 * That file talks to the admin with the secret, so the secret never reaches the browser.
 * If the file is missing or the admin is down, these calls fail and the site keeps its built-in pages.
 */

export type { RemoteSearchHit };

const TIMEOUT_MS = 4000;

async function ask(query: string): Promise<Response | null> {
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), TIMEOUT_MS);
  try {
    return await fetch(`${phpUrl('siteApi.php')}?${query}`, {
      credentials: 'include',
      headers: { Accept: 'application/json' },
      signal: ctrl.signal,
    });
  } catch {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

/** The JSON body, or null when the admin can't be reached or the body isn't JSON. */
async function readJson(query: string): Promise<unknown | null> {
  const response = await ask(query);
  if (!response?.ok) return null;
  try {
    return await response.json();
  } catch {
    return null;
  }
}

/** One page's HTML from the admin, or null when the admin can't be reached. */
export async function fetchRemotePageHtml(pageId: string): Promise<string | null> {
  const data = await readJson(`page=${encodeURIComponent(pageId)}`);
  return data == null ? null : pageHtmlFrom(data);
}

/** Languages staff added, or null when the admin can't be reached. */
export async function fetchLanguages(): Promise<SiteLanguage[] | null> {
  const data = await readJson('languages=1');
  return data == null ? null : languagesFrom(data);
}

/** One language's translations and files, or null when the admin can't be reached. */
export async function fetchLanguage(id: number): Promise<LanguagePack | null> {
  const data = await readJson(`language=${encodeURIComponent(String(id))}`);
  return data == null ? null : languagePackFrom(data, id);
}

/**
 * Search results the signed-in person is allowed to see, or null when the admin
 * can't be reached (the caller then uses the built-in search list).
 */
export async function fetchRemoteSearch(query: string): Promise<RemoteSearchHit[] | null> {
  const data = await readJson(`q=${encodeURIComponent(query)}`);
  return data == null ? null : searchHitsFrom(data);
}
