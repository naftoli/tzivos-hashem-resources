/** Teachers and principals keep a rally checklist. Other roles do not. */
export function learnsRallies(role: string | undefined): boolean {
  const key = (role || '').trim().toLowerCase().replace(/\s+/g, ' ');
  return key === 'teacher' || key === 'principal';
}
