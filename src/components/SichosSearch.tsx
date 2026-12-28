import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import {
  bookTitle,
  markMatches,
  MIN_QUERY_LETTERS,
  passagePdfHref,
  searchPassages,
  summarize,
  type BookLang,
  type Passage,
  type SearchHit,
} from '@/lib/drrtkSearch';
import { loadPassages } from '@/lib/drrtkSearchIndex';
import { foldText } from '@/lib/wholeWords';

const TYPING_PAUSE_MS = 140;
const CARDS_AT_A_TIME = 20;

const LANGUAGES: Array<{ id: BookLang; label: string }> = [
  { id: 'yi', label: 'Yiddish' },
  { id: 'en', label: 'English' },
];

function usePassages(): { passages: Passage[] | null; failed: boolean; retry: () => void } {
  const [passages, setPassages] = useState<Passage[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let alive = true;
    setFailed(false);
    loadPassages().then(
      (loaded) => alive && setPassages(loaded),
      () => alive && setFailed(true),
    );
    return () => {
      alive = false;
    };
  }, [attempt]);

  return { passages, failed, retry: () => setAttempt((n) => n + 1) };
}

function PassageCard({ hit, terms }: { hit: SearchHit; terms: string[] }) {
  const { passage } = hit;
  const parts = useMemo(() => markMatches(passage.text, terms), [passage, terms]);
  return (
    <li className="dsearch-card" dir={passage.lang === 'yi' ? 'rtl' : 'ltr'} lang={passage.lang}>
      <p>{parts.map((part, i) => (part.match ? <strong key={i}>{part.text}</strong> : part.text))}</p>
      <a href={passagePdfHref(hit)} target="_blank" rel="noopener">
        {bookTitle(passage.lang, passage.volume)} - page {hit.page}
      </a>
      {passage.origin ? <small>{passage.origin}</small> : null}
    </li>
  );
}

function Pill({ on, onClick, children }: { on: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button type="button" className={on ? 'on' : undefined} aria-pressed={on} onClick={onClick}>
      {children}
    </button>
  );
}

function Results({ passages, query }: { passages: Passage[]; query: string }) {
  const [lang, setLang] = useState<BookLang | null>(null);
  const [volume, setVolume] = useState<number | null>(null);
  const [shown, setShown] = useState(CARDS_AT_A_TIME);

  const { hits, terms, asPhrase } = useMemo(() => searchPassages(passages, query), [passages, query]);

  // A filter counts only while it has results, so a new search never looks empty because of the last one.
  const langs = LANGUAGES.filter(({ id }) => hits.some((hit) => hit.passage.lang === id));
  const activeLang = langs.some(({ id }) => id === lang) ? lang : null;
  const inLang = activeLang ? hits.filter((hit) => hit.passage.lang === activeLang) : hits;
  const volumes = [...new Set(inLang.map((hit) => hit.passage.volume))].sort((a, b) => a - b);
  const activeVolume = volume !== null && volumes.includes(volume) ? volume : null;
  const listed = activeVolume ? inLang.filter((hit) => hit.passage.volume === activeVolume) : inLang;

  useEffect(() => setShown(CARDS_AT_A_TIME), [query, activeLang, activeVolume]);

  return (
    <>
      <p className="dsearch-status" role="status">
        {summarize(listed)}
        {!asPhrase && listed.length ? <span> (not as one phrase: these have all the words)</span> : null}
      </p>
      {langs.length > 1 || volumes.length > 1 ? (
        <div className="dsearch-pills">
          {langs.length > 1 ? (
            <div role="group" aria-label="Language">
              <Pill on={!activeLang} onClick={() => setLang(null)}>
                All
              </Pill>
              {langs.map(({ id, label }) => (
                <Pill key={id} on={activeLang === id} onClick={() => setLang(id)}>
                  {label}
                </Pill>
              ))}
            </div>
          ) : null}
          {volumes.length > 1 ? (
            <div role="group" aria-label="Volume">
              <Pill on={!activeVolume} onClick={() => setVolume(null)}>
                All volumes
              </Pill>
              {volumes.map((n) => (
                <Pill key={n} on={activeVolume === n} onClick={() => setVolume(n)}>
                  Vol. {n}
                </Pill>
              ))}
            </div>
          ) : null}
        </div>
      ) : null}
      <ul className="dsearch-list">
        {listed.slice(0, shown).map((hit) => (
          <PassageCard key={hit.passage.id} hit={hit} terms={terms} />
        ))}
      </ul>
      {listed.length > shown ? (
        <button type="button" className="dsearch-more" onClick={() => setShown((n) => n + CARDS_AT_A_TIME)}>
          Show more
        </button>
      ) : null}
    </>
  );
}

/** The search bar of the Der Rebbe Ret Tzu Kinder page. `children` is the page as it is without a search. */
export function SichosSearch({ children }: { children: ReactNode }) {
  const [text, setText] = useState('');
  const [query, setQuery] = useState('');
  const input = useRef<HTMLInputElement>(null);
  const { passages, failed, retry } = usePassages();

  useEffect(() => {
    const timer = setTimeout(() => setQuery(text), text.trim() ? TYPING_PAUSE_MS : 0);
    return () => clearTimeout(timer);
  }, [text]);

  const searching = Boolean(text.trim() && query.trim());
  const tooShort = foldText(query).replace(/ /g, '').length < MIN_QUERY_LETTERS;

  let results: ReactNode;
  if (tooShort) results = <p className="dsearch-status">Type at least {MIN_QUERY_LETTERS} letters</p>;
  else if (passages) results = <Results passages={passages} query={query} />;
  else if (failed) {
    results = (
      <p className="dsearch-status" role="alert">
        The search could not be loaded.{' '}
        <button type="button" className="dsearch-retry" onClick={retry}>
          Try again
        </button>
      </p>
    );
  } else {
    results = (
      <p className="dsearch-status" role="status">
        Loading the books…
      </p>
    );
  }

  return (
    <div className="dsearch">
      <div className="dsearch-bar" role="search">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="10.5" cy="10.5" r="6.5" />
          <path d="M15.5 15.5 21 21" />
        </svg>
        <input
          ref={input}
          type="search"
          dir="auto"
          value={text}
          onChange={(event) => setText(event.target.value)}
          placeholder="Search the sichos in Yiddish or English"
          aria-label="Search the text of the sichos"
          autoComplete="off"
          spellCheck={false}
          enterKeyHint="search"
        />
        {text ? (
          <button
            type="button"
            aria-label="Clear search"
            onClick={() => {
              setText('');
              input.current?.focus();
            }}
          >
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="m6 6 12 12M18 6 6 18" />
            </svg>
          </button>
        ) : null}
      </div>
      {searching ? <div className="dsearch-results">{results}</div> : children}
    </div>
  );
}
