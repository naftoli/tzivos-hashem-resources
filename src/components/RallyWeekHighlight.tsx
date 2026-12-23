import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useNavigate } from 'react-router-dom';
import { useTzhUser } from '@/components/AuthGate';
import { RallyLinks } from '@/components/RallyMedia';
import { learnsRallies } from '@/lib/rallies';
import { fetchRallies, setRallyLearnt } from '@/lib/siteApi';
import type { RallyItem } from '@/lib/siteApiParse';

interface RallyWeekHighlightProps {
  /** Inside the blue Parsha hero, when that hero is on the page. */
  hero: HTMLElement | null;
  /** Under the color band. The yellow card only renders here when the hero is missing. */
  below: HTMLElement | null;
}

/** On the homepage, the rally an HQ admin has set as current. No rally is chosen here. */
export function RallyWeekHighlight({ hero, below }: RallyWeekHighlightProps) {
  const user = useTzhUser();
  const navigate = useNavigate();
  const allowed = learnsRallies(user?.role);
  const [current, setCurrent] = useState<RallyItem | null>(null);
  const [hasList, setHasList] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!allowed) return;
    let alive = true;
    fetchRallies().then((list) => {
      if (!alive || !list) return;
      setHasList(list.rallies.length > 0);
      setCurrent(list.rallies.find((rally) => rally.current) ?? null);
    });
    return () => {
      alive = false;
    };
  }, [allowed]);

  if (!allowed) return null;

  const open = () => navigate('/rally-week');

  async function toggle() {
    if (!current) return;
    const next = !current.learnt;
    setBusy(true);
    setCurrent({ ...current, learnt: next, status: next ? 'learned' : 'missed' });
    const ok = await setRallyLearnt(current.id, next);
    if (!ok) setCurrent(current);
    setBusy(false);
  }

  const words = current ? (
    <>
      <div className="eyebrow">Rally of the Week</div>
      <button type="button" className="hero-rally-title" onClick={open}>
        <div className="hebbig" dir="rtl">{current.title}</div>
        <div className="date" dir="rtl">
          {current.date}
          {current.year ? ` · ${current.year}` : ''}
        </div>
      </button>
      <RallyLinks rally={current} />
      <label className="rally-check">
        <input type="checkbox" checked={current.learnt} disabled={busy} onChange={() => void toggle()} />
        Learnt
      </label>
    </>
  ) : null;

  const inHero = current && hero ? <div className="hero-rally">{words}</div> : null;

  const card = current && !hero ? (
    <div className="rally-home-wrap">
      <div className="wrap">
        <div className="rally-home">
          <div className="eyebrow">Rally of the Week</div>
          <button type="button" className="hero-rally-title" onClick={open}>
            <div className="heb" dir="rtl">{current.title}</div>
            <div className="date" dir="rtl">
              {current.date}
              {current.year ? ` · ${current.year}` : ''}
            </div>
          </button>
          <RallyLinks rally={current} />
          <label className="rally-check">
            <input type="checkbox" checked={current.learnt} disabled={busy} onChange={() => void toggle()} />
            Learnt
          </label>
        </div>
      </div>
    </div>
  ) : null;

  const plain = !current && hasList ? (
    <div className="rally-plain">
      <div className="wrap">
        <button type="button" className="btn btn-s" onClick={open}>
          Rallies
        </button>
      </div>
    </div>
  ) : null;

  return (
    <>
      {hero && inHero && createPortal(inHero, hero)}
      {below && (card || plain) && createPortal(card || plain, below)}
    </>
  );
}
