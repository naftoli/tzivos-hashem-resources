import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useLanguage } from '@/components/LanguageProvider';
import {
  CHITAS_PAGE_SIZE,
  chitasEntries,
  ChitasReader,
  entriesFor,
  FIRST_CHITAS_DAY,
  formatDays,
  newYorkToday,
  nextDay,
  type ChitasEntry,
  type ChitasPost,
} from '@/lib/chitas';
import { allowFrameFullscreen } from '@/lib/embeds';

const ENDPOINT = '/mobile/news/ajax/getPosts.php';

async function fetchPage(page: number): Promise<ChitasPost[]> {
  const res = await fetch(ENDPOINT, {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `page=${page}&limit=${CHITAS_PAGE_SIZE}`,
  });
  if (!res.ok) throw new Error(String(res.status));
  const parsed: { data?: ChitasPost[] } | null = JSON.parse(await res.text());
  return parsed?.data ?? [];
}

function ChitasCard({ entry }: { entry: ChitasEntry }) {
  const { t } = useLanguage();
  const [open, setOpen] = useState(false);
  const [overflows, setOverflows] = useState(false);
  const [bodyEl, setBodyEl] = useState<HTMLDivElement | null>(null);
  const html = useMemo(() => allowFrameFullscreen(entry.content.replace(/http:\/\//g, 'https://')), [entry.content]);

  useEffect(() => {
    if (!bodyEl) return;
    const doesOverflow = bodyEl.scrollHeight > bodyEl.clientHeight + 4;
    setOverflows(doesOverflow);
    if (doesOverflow) setOpen(true);
  }, [bodyEl]);

  return (
    <article className="chpost">
      <h3>{entry.title}</h3>
      <span className="chdate">
        {entry.dated ? formatDays(entry.days) : `${t('Posted')} ${formatDays([entry.posted.slice(0, 10)])}`}
      </span>
      <div
        ref={setBodyEl}
        className={`chbody${open ? ' open' : ''}`}
        dangerouslySetInnerHTML={{ __html: html }}
      />
      {overflows && (
        <button type="button" className="chmore" onClick={() => setOpen((v) => !v)}>
          {open ? 'Show less' : 'Show more'}
        </button>
      )}
    </article>
  );
}

/**
 * Live replacement for `#chFeed` on the Daily Chitas page: today's Chitas from the
 * news feed, with a way to go back through the days before it.
 */
export function ChitasFeed() {
  const { t } = useLanguage();
  const reader = useMemo(() => new ChitasReader(fetchPage), []);
  const [posts, setPosts] = useState<ChitasPost[] | null>(null);
  const [error, setError] = useState(false);
  const [today, setToday] = useState(() => newYorkToday());
  /** The day someone chose. Null is today, so a page left open overnight moves on with it. */
  const [picked, setPicked] = useState<string | null>(null);
  /** The date field while it is being typed in, before it is a day the page can show. */
  const [typed, setTyped] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  /** Goes up with every choice, so a slow answer never replaces a newer one. */
  const request = useRef(0);

  const refresh = useCallback(async () => {
    try {
      await reader.refresh();
      setPosts(reader.posts);
      setError(false);
    } catch {
      setError(true);
    }
  }, [reader]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const day = picked ?? today;
  const entries = useMemo(() => chitasEntries(posts ?? []), [posts]);
  const shown = useMemo(() => entriesFor(entries, day), [entries, day]);
  const later = useMemo(() => nextDay(entries, day), [entries, day]);
  const newest = entries[0]?.days.at(-1) ?? today;
  const missing = posts != null && !shown.length;

  // Phones keep a page open for days. Coming back to it shows the day it is now.
  useEffect(() => {
    const onReturn = () => {
      if (document.visibilityState !== 'visible') return;
      const now = newYorkToday();
      if (now === today && !missing && !error) return;
      setToday(now);
      void refresh();
    };
    document.addEventListener('visibilitychange', onReturn);
    return () => document.removeEventListener('visibilitychange', onReturn);
  }, [today, missing, error, refresh]);

  function show(next: string | null) {
    request.current += 1;
    setBusy(false);
    setFailed(false);
    setTyped(null);
    setPicked(next === today ? null : next);
  }

  /** Read further back in the feed first, then show the day. */
  async function showAfter(find: () => Promise<string | null>) {
    const id = (request.current += 1);
    setBusy(true);
    setFailed(false);
    try {
      const next = await find();
      // Even for an answer nobody waits for any more: the next choice may need these posts.
      setPosts(reader.posts);
      if (request.current !== id) return;
      show(next ?? day);
    } catch {
      if (request.current !== id) return;
      setBusy(false);
      setTyped(null);
      setFailed(true);
    }
  }

  const goPrevious = () => showAfter(() => reader.previousDay(day));

  function onPickDate(value: string) {
    setTyped(value);
    // While a year is being typed the field already gives dates such as 0002-12-24.
    if (value < FIRST_CHITAS_DAY || value > '2999') return;
    if (reader.covers(value)) show(value);
    else void showAfter(async () => {
      await reader.readBackTo(value);
      return value;
    });
  }

  if (error && !posts) {
    return (
      <div className="chfeed" id="chFeed">
        <div className="note" id="chFeedMsg">
          <b>{t('Couldn’t load')}</b>{t('The feed didn’t answer —')}{' '}
          <a href="/mobile/news/" target="_blank" rel="noopener">
            {t('open the news page')}
          </a>{' '}
          {t('instead.')}
        </div>
      </div>
    );
  }

  if (!posts) {
    return (
      <div className="chfeed" id="chFeed">
        <div className="note" id="chFeedMsg">
          <b>{t('Loading')}</b>{t('Pulling today’s Chitas from the news feed…')}
        </div>
      </div>
    );
  }

  return (
    <div className={`chfeed${picked ? ' otherday' : ''}`} id="chFeed">
      <div className="chnav" role="group" aria-label={t('Choose a day')}>
        <button type="button" onClick={goPrevious} disabled={busy || day <= FIRST_CHITAS_DAY}>
          <span aria-hidden="true">‹</span> {t('Previous day')}
        </button>
        <button type="button" className="chtoday" aria-pressed={!picked} onClick={() => show(null)}>
          {t('Today')}
        </button>
        <button type="button" onClick={() => later && show(later)} disabled={busy || !later}>
          {t('Next day')} <span aria-hidden="true">›</span>
        </button>
        <label>
          <span>{t('Choose a day')}</span>
          <input
            type="date"
            value={typed ?? day}
            min={FIRST_CHITAS_DAY}
            max={newest > today ? newest : today}
            onChange={(e) => onPickDate(e.target.value)}
            onBlur={() => !busy && setTyped(null)}
          />
        </label>
      </div>

      <div role="status">
        {busy && <p className="chstatus">{t('Loading…')}</p>}
        {failed && <p className="chstatus">{t('Couldn’t load that day. Please try again.')}</p>}
        {missing && (
          <div className="note" id="chFeedMsg">
            <b>{formatDays([day])}</b>
            {!picked
              ? t('Today’s Chitas isn’t up yet. Please check again later.')
              : day > today
                ? t('The Chitas for this day isn’t up yet.')
                : t('No Chitas was posted for this day.')}
            {!picked && (
              <>
                {' '}
                <button type="button" className="chlast" onClick={goPrevious} disabled={busy}>
                  {t('See the last one posted')}
                </button>
              </>
            )}
          </div>
        )}
      </div>

      {shown.length > 0 && (
        <div className="chfeed-list" id="chFeedList">
          {shown.map((entry) => (
            <ChitasCard key={`${entry.posted}|${entry.title}`} entry={entry} />
          ))}
        </div>
      )}
    </div>
  );
}
