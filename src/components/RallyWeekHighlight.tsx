import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useNavigate } from 'react-router-dom';
import { useTzhUser } from '@/components/AuthGate';
import { learnsRallies } from '@/lib/rallies';
import { fetchRallies } from '@/lib/siteApi';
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

  const words = current ? (
    <>
      <div className="eyebrow">Rally of the Week</div>
      <div className="hebbig" dir="rtl">{current.parsha}</div>
      <div className="date" dir="rtl">{current.date}</div>
      <div className="week">{current.week}</div>
    </>
  ) : null;

  const inHero = current && hero ? (
    <button type="button" className="hero-rally" onClick={open}>
      {words}
    </button>
  ) : null;

  // The yellow card is the same words when the blue hero is not on the page.
  // With a hero, those words live in the hero, so the card is not repeated below.
  const card = current && !hero ? (
    <div className="rally-home-wrap">
      <div className="wrap">
        <button type="button" className="rally-home" onClick={open}>
          <div className="eyebrow">Rally of the Week</div>
          <div className="heb" dir="rtl">{current.parsha}</div>
          <div className="date" dir="rtl">{current.date}</div>
          <div className="week">{current.week}</div>
        </button>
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
