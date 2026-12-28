/**
 * Which day each Chitas post is for.
 *
 * The news feed has no "Chitas day" field. `posted` is when the post went up, in
 * New York time, and that is usually the evening before. Friday and Shabbos go up
 * together on Thursday evening, so the newest post is often not today's. The day
 * is only in the title, such as "Chitas for Shabbos, Tes-Zayin Teves". Until 2025
 * one post often covered both days: "Chitas for Friday & Shabbos Parshas Bo".
 *
 * Days are `YYYY-MM-DD`.
 */

export interface ChitasPost {
  title?: string;
  content?: string;
  posted?: string;
}

export interface ChitasEntry {
  title: string;
  content: string;
  posted: string;
  /** The days this Chitas is for, earliest first. */
  days: string[];
  /** False when the title names no day, so `days` is only a guess from when it was posted. */
  dated: boolean;
}

/** The first day of the daily Chitas in the feed. Everything older is other news. */
export const FIRST_CHITAS_DAY = '2019-09-09';

export const CHITAS_PAGE_SIZE = 100;

const DAY_MS = 86_400_000;
const PAGES_AT_ONCE = 4;
/** How far a post can be from its own day: Yom Tov goes up early, and some posts go up late. */
const MAX_DAYS_APART = 4;

const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'shabbos'];

const NUMBERS: Record<string, number> = {
  alef: 1, beis: 2, gimmel: 3, daled: 4, hey: 5, vov: 6, zayin: 7, ches: 8, tes: 9,
  yud: 10, chof: 20, lamed: 30, chai: 18,
};

/** The title's month names, and the names `Intl` uses for the same months. */
const MONTHS: Record<string, string> = {
  tishrei: 'Tishri', cheshvan: 'Heshvan', kislev: 'Kislev', teves: 'Tevet', shevat: 'Shevat', adar: 'Adar',
  nisan: 'Nisan', nissan: 'Nisan', iyar: 'Iyar', sivan: 'Sivan', tammuz: 'Tamuz', av: 'Av', elul: 'Elul',
};

const NUMBER_WORDS = Object.keys(NUMBERS).join('|');
const HEBREW_DATE = new RegExp(
  `(?:^|[^\\w-])((?:${NUMBER_WORDS})(?:-(?:${NUMBER_WORDS}))?|\\d{1,2})\\s+(?:menachem\\s+)?(${Object.keys(MONTHS).join('|')})\\b`,
);

function toNumber(day: string): number {
  return Date.parse(`${day}T00:00:00Z`) / DAY_MS;
}

function toDay(n: number): string {
  return new Date(n * DAY_MS).toISOString().slice(0, 10);
}

/** Today in New York, wherever the visitor is. */
export function newYorkToday(now: Date = new Date()): string {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'America/New_York', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(now);
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';
  return `${get('year')}-${get('month')}-${get('day')}`;
}

let hebrewFormat: Intl.DateTimeFormat | null = null;

/** Such as "16 Tevet". Adar I and Adar II are both "Adar", because titles often say only that. */
function hebrewDayMonth(n: number): string {
  hebrewFormat ??= new Intl.DateTimeFormat('en-u-ca-hebrew', { timeZone: 'UTC', day: 'numeric', month: 'long' });
  const parts = hebrewFormat.formatToParts(new Date(n * DAY_MS));
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';
  return `${get('day')} ${get('month').replace(/ I+$/, '')}`;
}

/** The days near the posting date that fall on the weekdays in the title. */
function weekdaysInTitle(title: string, posted: number): number[] {
  // "Monday - Second Day of Pesach" went up on Thursday, before Shabbos: four days
  // ahead. Otherwise the nearest one is right, even for a post that went up late.
  const first = /\b(?:first|second) day of\b/.test(title) ? posted - 2 : posted - 3;
  const days: number[] = [];
  for (let n = first; n < first + 7; n += 1) {
    const weekday = WEEKDAYS[new Date(n * DAY_MS).getUTCDay()];
    if (new RegExp(`\\b${weekday}\\b`).test(title)) days.push(n);
  }
  return days;
}

/** The day near the posting date that has the Hebrew date in the title. */
function hebrewDateInTitle(title: string, posted: number): number | null {
  const match = title.match(HEBREW_DATE);
  if (!match) return null;
  const number = /^\d/.test(match[1])
    ? Number(match[1])
    : match[1].split('-').reduce((sum, word) => sum + NUMBERS[word], 0);
  const wanted = `${number} ${MONTHS[match[2]]}`;
  for (let n = posted - MAX_DAYS_APART; n <= posted + MAX_DAYS_APART; n += 1) {
    if (hebrewDayMonth(n) === wanted) return n;
  }
  return null;
}

function cleanTitle(title: string): string {
  // Emoji in the oldest titles were saved as "?".
  return title.replace(/&amp;/g, '&').replace(/^\?\s*/, '').trim();
}

function byDayThenPosted(a: ChitasEntry, b: ChitasEntry): number {
  const lastA = a.days[a.days.length - 1];
  const lastB = b.days[b.days.length - 1];
  return lastB.localeCompare(lastA) || b.posted.localeCompare(a.posted);
}

/** The Chitas posts in a stretch of the feed, newest day first. Other news is left out. */
export function chitasEntries(posts: ChitasPost[]): ChitasEntry[] {
  const entries: ChitasEntry[] = [];
  const unsure: { entry: ChitasEntry; hebrew: number }[] = [];
  const taken = new Set<string>();

  for (const post of posts) {
    const title = cleanTitle(String(post.title ?? ''));
    const posted = String(post.posted ?? '');
    const lower = title.toLowerCase();
    if (!/^[^a-z]*(?:gut yom tov\W+)?chitas\s*(?:for|4)/.test(lower) || !/^\d{4}-\d{2}-\d{2}/.test(posted)) continue;

    const postedDay = toNumber(posted.slice(0, 10));
    const weekdays = weekdaysInTitle(lower, postedDay);
    const hebrew = weekdays.length > 1 ? null : hebrewDateInTitle(lower, postedDay);
    const entry: ChitasEntry = { title, content: String(post.content ?? ''), posted, days: [], dated: true };
    entries.push(entry);

    if (weekdays.length) {
      entry.days = weekdays.map(toDay);
      if (hebrew != null && hebrew !== weekdays[0]) unsure.push({ entry, hebrew });
      else entry.days.forEach((day) => taken.add(day));
    } else if (hebrew != null) {
      entry.days = [toDay(hebrew)];
      taken.add(entry.days[0]);
    } else {
      entry.dated = false;
      entry.days = [toDay(postedDay + (Number(posted.slice(11, 13)) >= 17 ? 1 : 0))];
    }
  }

  // A few titles have the wrong weekday or the wrong Hebrew date, such as a second
  // "Friday" that is really Shabbos. If its weekday already has its own Chitas, the
  // Hebrew date is the one to believe.
  for (const { entry, hebrew } of unsure) {
    if (taken.has(entry.days[0])) entry.days = [toDay(hebrew)];
  }

  return entries.sort(byDayThenPosted);
}

/** Everything posted for a day, with posts that name the day first. */
export function entriesFor(entries: ChitasEntry[], day: string): ChitasEntry[] {
  return entries.filter((e) => e.days.includes(day)).sort((a, b) => Number(b.dated) - Number(a.dated));
}

/** The nearest earlier day that has Chitas. A post for Friday and Shabbos counts as one stop. */
export function previousDay(entries: ChitasEntry[], day: string): string | null {
  const from = entriesFor(entries, day).reduce((min, e) => (e.days[0] < min ? e.days[0] : min), day);
  const days = entries.flatMap((e) => e.days).filter((d) => d < from);
  return days.length ? days.reduce((a, b) => (a > b ? a : b)) : null;
}

/** The nearest later day that has Chitas. */
export function nextDay(entries: ChitasEntry[], day: string): string | null {
  const from = entriesFor(entries, day).reduce((max, e) => {
    const last = e.days[e.days.length - 1];
    return last > max ? last : max;
  }, day);
  const days = entries.flatMap((e) => e.days).filter((d) => d > from);
  return days.length ? days.reduce((a, b) => (a < b ? a : b)) : null;
}

/** Such as "Sunday, December 27, 2026", or both days of a post for Friday and Shabbos. */
export function formatDays(days: string[], locale?: string): string {
  return days
    .map((day) =>
      new Date(`${day}T00:00:00Z`)
        .toLocaleDateString(locale, { timeZone: 'UTC', weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })
        .replace('Saturday', 'Shabbos'),
    )
    .join(' – ');
}

/**
 * Reads the feed from its newest post back, a page at a time, so the posts it holds
 * never have a hole in the middle.
 */
export class ChitasReader {
  posts: ChitasPost[] = [];
  private pagesRead = 0;
  private ended = false;
  private reading: Promise<void> | null = null;
  private readonly fetchPage: (page: number) => Promise<ChitasPost[]>;

  constructor(fetchPage: (page: number) => Promise<ChitasPost[]>) {
    this.fetchPage = fetchPage;
  }

  /** Get the newest posts, keeping the older ones already read. */
  async refresh(): Promise<void> {
    this.add(await this.fetchPage(1));
    this.pagesRead = Math.max(this.pagesRead, 1);
  }

  /** True when every post for this day and later is already here. */
  covers(day: string): boolean {
    if (this.ended) return true;
    const oldest = this.posts[this.posts.length - 1]?.posted?.slice(0, 10);
    return oldest != null && toNumber(oldest) < toNumber(day) - MAX_DAYS_APART;
  }

  async readBackTo(day: string): Promise<void> {
    while (!this.covers(day)) await this.readOlder();
  }

  /** The nearest earlier day that has Chitas, reading further back when needed. */
  async previousDay(day: string): Promise<string | null> {
    for (;;) {
      const found = previousDay(chitasEntries(this.posts), day);
      if (found ? this.covers(found) : this.ended) return found;
      await this.readOlder();
    }
  }

  /** Two reads at the same time share one, or the second would skip pages. */
  private readOlder(): Promise<void> {
    this.reading ??= this.readNextPages().finally(() => {
      this.reading = null;
    });
    return this.reading;
  }

  private async readNextPages(): Promise<void> {
    const next = Array.from({ length: PAGES_AT_ONCE }, (_, i) => this.pagesRead + 1 + i);
    const pages = await Promise.all(next.map((page) => this.fetchPage(page)));
    pages.forEach((page) => this.add(page));
    this.pagesRead += PAGES_AT_ONCE;
    if (pages.some((page) => !page.length)) this.ended = true;
    if (this.covers(FIRST_CHITAS_DAY)) this.ended = true;
  }

  /** A new post pushes older ones onto the next page, so the same post can come twice. */
  private add(page: ChitasPost[]): void {
    const key = (p: ChitasPost) => `${p.posted}|${p.title}`;
    const fresh = new Set(page.map(key));
    this.posts = [...page, ...this.posts.filter((p) => !fresh.has(key(p)))].sort((a, b) =>
      String(b.posted).localeCompare(String(a.posted)),
    );
  }
}
