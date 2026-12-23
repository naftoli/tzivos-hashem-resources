/**
 * Everyone can see the Rally of the Week and open the Rallies page.
 * A signed-in person, of any role, can also keep a personal learnt checklist.
 */
export function learnsRallies(_role?: string): boolean {
  return true;
}

/** Personal learnt checks need a signed-in person. */
export function canMarkRalliesLearnt(signedIn: boolean): boolean {
  return signedIn;
}
