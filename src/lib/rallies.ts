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

export type RallyLinkKind = 'text' | 'audio' | 'video';

/** A stored label like "Video (1:44:54) [subtitled]", split so the length can sit under the name. */
export function rallyLinkParts(label: string): { kind: RallyLinkKind; name: string; detail: string } {
  const kind = /^audio\b/i.test(label) ? 'audio' : /^video\b/i.test(label) ? 'video' : 'text';
  const match = kind === 'text' ? null : label.match(/^(\w+)\s*\(([^)]+)\)\s*(?:\[([^\]]+)\])?$/);
  if (!match) return { kind, name: label, detail: '' };
  return { kind, name: match[1], detail: [match[2], match[3]].filter(Boolean).join(' · ') };
}
