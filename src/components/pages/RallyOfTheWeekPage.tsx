import { useEffect } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { Crumb } from '@/components/Crumb';
import { RallyCard } from '@/components/RallyCard';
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
      <div className="sec">
        <div className="wrap">
          <button type="button" className="btn btn-s rally-all" onClick={() => navigate('/rally-week')}>
            All Rallies
          </button>
          {current ? (
            <RallyCard rally={current} canMark={canMark} busy={busyId === current.id} onToggle={toggle} />
          ) : (
            <p className="loading-note">Loading…</p>
          )}
        </div>
      </div>
    </section>
  );
}
