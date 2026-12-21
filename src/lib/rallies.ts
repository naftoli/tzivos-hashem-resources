/**
 * Teachers, principals, and Headquarters keep a rally checklist.
 * Headquarters signs in as "Headquarters". "HQ", "HQ admin", and "HQ staff"
 * are the same level. Base commanders, news site, and other roles do not.
 */
const RALLY_ROLES = new Set(['teacher', 'principal', 'headquarters', 'hq', 'hq admin', 'hq staff']);

export function learnsRallies(role: string | undefined): boolean {
  const key = (role || '')
    .trim()
    .toLowerCase()
    .replace(/[_-]+/g, ' ')
    .replace(/\s+/g, ' ');
  return RALLY_ROLES.has(key);
}
