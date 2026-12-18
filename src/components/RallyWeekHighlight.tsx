import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTzhUser } from '@/components/AuthGate';
import { learnsRallies } from '@/lib/rallies';
import { fetchRallies } from '@/lib/siteApi';
import type { RallyItem } from '@/lib/siteApiParse';

/** On the homepage, the rally an HQ admin has set as current. No rally is chosen here. */
export function RallyWeekHighlight() {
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
  if (current) {
    return (
      <div className="rally-home-wrap">
        <div className="wrap">
          <button type="button" className="rally-home" onClick={() => navigate('/rally-week')}>
            <div className="eyebrow">Rally of the Week</div>
            <div className="heb" dir="rtl">{current.parsha}</div>
            <div className="date" dir="rtl">{current.date}</div>
            <div className="week">{current.week}</div>
          </button>
        </div>
      </div>
    );
  }
  if (!hasList) return null;
  return (
    <div className="rally-plain">
      <div className="wrap">
        <button type="button" className="btn btn-s" onClick={() => navigate('/rally-week')}>
          Rallies
        </button>
      </div>
    </div>
  );
}
