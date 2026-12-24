import { useEffect } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { Crumb } from '@/components/Crumb';
import { RALLY_STATUS_LABEL } from '@/components/RallyCard';
import { RallyLinks } from '@/components/RallyMedia';
import { useRallies } from '@/lib/useRallies';

/** Only the current rally, opened from the homepage. Every rally is on the Rallies page. */
export function RallyOfTheWeekPage() {
  const navigate = useNavigate();
  const { rallies, busyId, canMark, toggle } = useRallies();
  const current = rallies?.find((rally) => rally.current) ?? null;

  useEffect(() => {
    document.title = 'Tzivos Hashem · Rally of the Week';
  }, []);

  // No rally is picked (an old link, or HQ restored it), so there is no single rally to show.
  if (rallies != null && !current) return <Navigate to="/rally-week" replace />;

  return (
    <section className="page on" data-page="rally-of-the-week">
      <Crumb trail={['Rally of the Week']} backToPrevious />
      <div className="hero rally-hero">
        <div className="wrap">
          <div className="eyebrow">Rally of the Week</div>
          {current && (
            <>
              <h1 dir="rtl">{current.title}</h1>
              <div className="hebbig" dir="rtl">
                {current.date}
                {current.year ? ` · ${current.year}` : ''}
              </div>
              {(canMark || current.pages != null) && (
                <div className="rally-hero-facts">
                  {canMark && <span className={`rally-status ${current.status}`}>{RALLY_STATUS_LABEL[current.status]}</span>}
                  {current.pages != null && <span>Pages: {current.pages}</span>}
                </div>
              )}
            </>
          )}
          <div className="acts">
            {current && canMark && (
              <label className={`rally-learnt${current.learnt ? ' on' : ''}`}>
                <input
                  type="checkbox"
                  checked={current.learnt}
                  disabled={busyId === current.id}
                  onChange={() => void toggle(current)}
                />
                Learnt
              </label>
            )}
            <button type="button" className="btn btn-o" onClick={() => navigate('/rally-week')}>
              All Rallies
            </button>
          </div>
        </div>
      </div>
      <div className="sec">
        <div className="wrap">
          {current ? <RallyLinks rally={current} tiles /> : <p className="loading-note">Loading…</p>}
        </div>
      </div>
    </section>
  );
}
