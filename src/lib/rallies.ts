/** Teachers, principals, and Headquarters (Headquarters, HQ admin, HQ staff) keep a rally checklist. Other roles do not. */
const RALLY_ROLES = new Set(['teacher', 'principal', 'headquarters', 'hq admin', 'hq staff']);

export function learnsRallies(role: string | undefined): boolean {
  const key = (role || '').trim().toLowerCase().replace(/[\s_-]+/g, ' ');
  return RALLY_ROLES.has(key);
}
