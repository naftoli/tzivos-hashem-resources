import type { RallyItem } from '@/lib/siteApiParse';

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

/**
 * Every rally that was given a week, learned or not: this week's, then upcoming weeks from the nearest,
 * then past weeks from the most recent. One used before rallies had weeks goes last.
 */
export function scheduledRallies(rallies: RallyItem[]): RallyItem[] {
  const place = (rally: RallyItem) => (rally.current ? 0 : !rally.used ? 1 : 2);
  const start = (rally: RallyItem) => rally.week?.start ?? '';
  return rallies
    .filter((rally) => rally.used || rally.week)
    .sort((a, b) => {
      const byStart = start(a) < start(b) ? -1 : start(a) > start(b) ? 1 : 0;
      return place(a) - place(b) || (place(a) === 1 ? byStart : -byStart);
    });
}

export type RallySort = 'date' | 'year' | 'yom_tov';

export interface RallyGroup {
  /** Empty when the list has no headings. */
  heading: string;
  rallies: RallyItem[];
}

/** For a rally whose title names no Yom Tov, or whose year could not be read. */
const OTHER = 'Other rallies';

/** The Yom Tov is only written in the title, as the Rebbe's sicha is titled. Nothing is guessed from the date. */
const YOM_TOV: [RegExp, string][] = [
  [/דחה"ס|סוכות/, 'Sukkos'],
  [/חנוכה/, 'Chanukah'],
  [/ט"ו בשבט/, 'Tu B’Shvat'],
  [/פורים קטן/, 'Purim Katan'],
  [/פורים/, 'Purim'],
  [/דחה"פ|דחוהמ"פ|פסח/, 'Pesach'],
  [/ל"ג בעומר/, 'Lag B’Omer'],
];

export function rallyYomTov(title: string): string {
  const plain = title.replace(/״/g, '"');
  return YOM_TOV.find(([pattern]) => pattern.test(plain))?.[1] ?? OTHER;
}

const LETTER_VALUE: Record<string, number> = {
  א: 1, ב: 2, ג: 3, ד: 4, ה: 5, ו: 6, ז: 7, ח: 8, ט: 9, י: 10, כ: 20, ל: 30, מ: 40, נ: 50,
  ס: 60, ע: 70, פ: 80, צ: 90, ק: 100, ר: 200, ש: 300, ת: 400,
};

/** תשמ"ג is 743. Adding the letters also reads the years written out of order, תשד"מ and תנש"א. */
export function hebrewYearNumber(year: string): number {
  return [...year].reduce((sum, letter) => sum + (LETTER_VALUE[letter] ?? 0), 0);
}

/**
 * The admin sends rallies in Hebrew calendar order, Tishrei to Elul, then by year.
 * That is the date order, and it is kept inside every group. Scheduled rallies come in week order instead.
 */
export function groupRallies(rallies: RallyItem[], sort: RallySort): RallyGroup[] {
  if (sort === 'date') return [{ heading: '', rallies }];
  const groups = new Map<string, RallyItem[]>();
  for (const rally of rallies) {
    const heading = sort === 'year' ? rally.year || OTHER : rallyYomTov(rally.title);
    groups.set(heading, [...(groups.get(heading) ?? []), rally]);
  }
  const sorted = [...groups].map(([heading, items]) => ({ heading, rallies: items }));
  if (sort === 'year') sorted.sort((a, b) => hebrewYearNumber(a.heading) - hebrewYearNumber(b.heading));
  return [...sorted.filter((group) => group.heading !== OTHER), ...sorted.filter((group) => group.heading === OTHER)];
}
