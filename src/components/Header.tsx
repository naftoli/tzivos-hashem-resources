import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTzhUser } from '@/components/AuthGate';
import { useLanguage } from '@/components/LanguageProvider';
import { getWeekInfo } from '@/lib/hebrewWeek';
import { setCtxFrom } from '@/lib/navState';
import { norm, type SearchEntry } from '@/lib/search';
import { useSiteSearch } from '@/lib/useSiteSearch';
import type { BranchId } from '@/types';

const BRANCHES: Array<{ id: BranchId; label: string }> = [
  { id: 'date', label: 'Date' },
  { id: 'campaign', label: 'Campaign' },
  { id: 'rally', label: 'TH Rally' },
  { id: 'promotions', label: 'Promotions' },
  { id: 'marking', label: 'Mission Marking' },
  { id: 'chitas', label: 'Daily Chitas' },
  { id: 'calendar', label: 'Calendar' },
];

/** The top bar, the search box, the language choice, and the branch buttons. Rendered once, outside the page. */
function initialsOf(name: string | undefined): string {
  return (name || '')
    .split(/\s+/)
    .filter(Boolean)
    .map((w) => w[0])
    .join('')
    .slice(0, 2)
    .toUpperCase();
}

export function Header({ activeBranch }: { activeBranch: BranchId }) {
  const navigate = useNavigate();
  const user = useTzhUser();
  const { languages, currentId, choose, files, t } = useLanguage();
  const currentLanguage = languages.find((language) => language.id === currentId) ?? null;
  const [weekParsha, setWeekParsha] = useState('');
  const { query, setQuery, open, setOpen, searchRef, results } = useSiteSearch();

  useEffect(() => {
    setWeekParsha(getWeekInfo().pe);
  }, []);

  function goToResult(entry: SearchEntry) {
    if (entry.href) {
      window.open(entry.href, '_blank', 'noopener');
    } else if (entry.g) {
      go(entry.g);
    }
    setOpen(false);
    setQuery('');
  }

  const name = user?.name || "R' Mendel Katz";
  const role = user?.role || 'Field Marshal';
  const avatar = user?.initials || initialsOf(user?.name) || 'MK';

  // Every one of this chrome's nav targets (`brand`, `meChip`, the `.bl` branch
  // buttons) is `[data-go]` in the legacy markup, sitting outside any
  // `[data-page]` section — so the shared `[data-go]` handler's
  // `ctxFrom = from ? ... : null` always resolves to `null` for these. Ported
  // here explicitly since this chrome bypasses that handler (it's rendered
  // once outside `ContentPage`, not part of any extracted page fragment).
  function go(id: string) {
    setCtxFrom(null);
    navigate(`/${id}`);
  }

  return (
    <>
      <div className="topbar">
        <div className="wrap">
          <span className="r">{weekParsha ? `${t('Parshas')} ${weekParsha}` : ''}</span>
        </div>
      </div>
      <header className="mast">
        <div className="wrap">
          <button className="brand" onClick={() => go('home')}>
            <span className="logo" />
            <span>
              <b>{t('Tzivos Hashem')}</b>
              <span>{t('Commander\u2019s Resources')}</span>
            </span>
          </button>
          <div className="search" id="siteSearch" ref={searchRef}>
            <span>&#9906;</span>
            <input
              type="search"
              placeholder={t('Search the library…')}
              aria-label={t('Search the library')}
              autoComplete="off"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onFocus={() => setOpen(norm(query).length >= 2)}
            />
            <div className={`srchpanel${open ? ' open' : ''}`} id="srchPanel">
              {open && results.length === 0 && <div className="sr-none">{t('No matches')}</div>}
              {open &&
                results.map(({ entry }) => (
                  <button
                    key={entry.href || entry.g}
                    className="sr"
                    data-go={entry.g || undefined}
                    onClick={() => goToResult(entry)}
                  >
                    <b>{entry.t}</b>
                    <span>{entry.k || ''}</span>
                  </button>
                ))}
            </div>
          </div>
          {languages.length > 0 && (
            <div className="langbar" role="group" aria-label={t('Language')}>
              <button type="button" aria-pressed={currentLanguage == null} onClick={() => choose(null)}>
                {t('English')}
              </button>
              {languages.map((language) => (
                <button
                  key={language.id}
                  type="button"
                  dir={language.rtl ? 'rtl' : 'ltr'}
                  aria-pressed={currentLanguage?.id === language.id}
                  onClick={() => choose(language.id)}
                >
                  {language.name}
                </button>
              ))}
            </div>
          )}
          <span className="spacer" />
          <button className="me" onClick={() => go('marking')}>
            <span className="av">{avatar}</span>
            <span>
              <b>{name}</b>
              <span>{role}</span>
            </span>
          </button>
        </div>
      </header>
      <nav className="branchbar" aria-label={t('Branches')}>
        <div className="wrap">
          {BRANCHES.map((branch) => (
            <button
              key={branch.id}
              className="bl"
              data-branch={branch.id}
              aria-current={activeBranch === branch.id ? 'true' : undefined}
              onClick={() => go(branch.id)}
            >
              {t(branch.label)}
            </button>
          ))}
        </div>
      </nav>
      {currentLanguage && files.length > 0 && (
        <div className="langfiles">
          <div className="wrap">
            {files.map((file) => (
              <a key={file.id} href={file.href} target="_blank" rel="noopener">
                {file.name}
              </a>
            ))}
          </div>
        </div>
      )}
    </>
  );
}
