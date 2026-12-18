import { useEffect, useState } from 'react';
import { Crumb } from '@/components/Crumb';
import { useTzhUser } from '@/components/AuthGate';
import { learnsRallies } from '@/lib/rallies';
import { phpUrl } from '@/lib/phpUrl';
import { openPdfViewer } from '@/lib/pdfViewer';
import { fetchRallies, fetchRallyArticle, setRallyLearnt } from '@/lib/siteApi';
import type { RallyItem, RallyLink, RallySicha } from '@/lib/siteApiParse';

interface Playing {
  key: string;
  url: string;
  label: string;
}

export function RallyChecklistPage() {
  const user = useTzhUser();
  const allowed = learnsRallies(user?.role);
  const [rallies, setRallies] = useState<RallyItem[] | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [playing, setPlaying] = useState<Playing | null>(null);
  const [article, setArticle] = useState<{ key: string; html: string } | null>(null);

  useEffect(() => {
    if (!allowed) return;
    let alive = true;
    fetchRallies().then((list) => {
      if (alive) setRallies(list?.rallies ?? []);
    });
    return () => {
      alive = false;
    };
  }, [allowed]);

  const current = rallies?.find((rally) => rally.current) ?? null;
  useEffect(() => {
    document.title = current ? 'Tzivos Hashem · Rally of the Week' : 'Tzivos Hashem · Rallies';
  }, [current]);

  if (!allowed) return null;

  async function openArticle(link: RallyLink) {
    if (!link.article) return;
    if (article?.key === link.article) {
      setArticle(null);
      return;
    }
    const html = await fetchRallyArticle(link.article);
    if (html) setArticle({ key: link.article, html });
  }

  async function toggle(rally: RallyItem) {
    const next = !rally.learnt;
    setBusyId(rally.id);
    setRallies((rows) => rows?.map((row) => (row.id === rally.id ? { ...row, learnt: next } : row)) ?? rows);
    const ok = await setRallyLearnt(rally.id, next);
    if (!ok) {
      setRallies((rows) => rows?.map((row) => (row.id === rally.id ? { ...row, learnt: rally.learnt } : row)) ?? rows);
    }
    setBusyId(null);
  }

  const ordered = rallies == null ? [] : [...(current ? [current] : []), ...(rallies.filter((rally) => !rally.current))];

  return (
    <section className="page on" data-page="rally-week">
      <Crumb trail={current ? ['Rally of the Week'] : []} />
      <div className="sec">
        <div className="wrap">
          {rallies == null && <p className="loading-note">Loading…</p>}
          {rallies != null && rallies.length === 0 && <p className="loading-note">No rallies.</p>}
          <div className="rally-list">
            {ordered.map((rally) => (
              <article key={rally.id} className={`rally-card${rally.current ? ' current' : ''}${rally.learnt ? ' learnt' : ''}`}>
                <div className="rally-top">
                  <div>
                    {rally.current && <div className="eyebrow">Rally of the Week</div>}
                    <h3 dir="rtl">{rally.parsha}</h3>
                    <div className="meta" dir="rtl">{rally.date}</div>
                    <div>{rally.week}</div>
                  </div>
                  <label className="rally-check">
                    <input
                      type="checkbox"
                      checked={rally.learnt}
                      disabled={busyId === rally.id}
                      onChange={() => void toggle(rally)}
                    />
                    Learnt
                  </label>
                </div>
                {rally.sichos.map((sicha, index) => (
                  <Sicha
                    key={`${rally.id}-${index}`}
                    sicha={sicha}
                    playing={playing}
                    playKey={`${rally.id}.${index}`}
                    onPlay={(link) =>
                      setPlaying({ key: `${rally.id}.${index}:${link.label}`, url: link.embed || '', label: link.label })
                    }
                    articleKey={article?.key ?? null}
                    articleHtml={article?.html ?? null}
                    onArticle={(link) => void openArticle(link)}
                  />
                ))}
              </article>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

function Sicha({
  sicha,
  playing,
  playKey,
  onPlay,
  articleKey,
  articleHtml,
  onArticle,
}: {
  sicha: RallySicha;
  playing: Playing | null;
  playKey: string;
  onPlay: (link: RallyLink) => void;
  articleKey: string | null;
  articleHtml: string | null;
  onArticle: (link: RallyLink) => void;
}) {
  return (
    <div className="rally-sicha">
      <h4 dir="rtl">{sicha.title}</h4>
      {sicha.pages != null && <p className="pages">Pages: {sicha.pages}</p>}
      <div className="rally-links">
        {sicha.links.map((link) => {
          if (link.file) {
            return (
              <button
                key={link.label}
                type="button"
                onClick={() => void openPdfViewer(`${phpUrl('siteApi.php')}?rallyfile=${link.file}`, sicha.title)}
              >
                {link.label}
              </button>
            );
          }
          if (link.article) {
            return (
              <button key={link.label} type="button" aria-pressed={articleKey === link.article} onClick={() => onArticle(link)}>
                {link.label}
              </button>
            );
          }
          if (link.embed) {
            const key = `${playKey}:${link.label}`;
            return (
              <button key={link.label} type="button" aria-pressed={playing?.key === key} onClick={() => onPlay(link)}>
                {link.label}
              </button>
            );
          }
          if (link.href) {
            return (
              <a key={link.label} href={link.href} target="_blank" rel="noopener noreferrer">
                {link.label}
              </a>
            );
          }
          return <span key={link.label}>{link.label}</span>;
        })}
      </div>
      {playing && playing.key.startsWith(`${playKey}:`) && (
        <iframe className="rally-frame" src={playing.url} title={playing.label} allow="autoplay; encrypted-media" />
      )}
      {sicha.links.some((link) => link.article && link.article === articleKey) && articleHtml && (
        <div className="rally-article" dangerouslySetInnerHTML={{ __html: articleHtml }} />
      )}
    </div>
  );
}
