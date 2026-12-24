import { useEffect, useMemo, useState } from 'react';
import { Crumb } from '@/components/Crumb';
import { RALLY_STATUS_LABEL, RallyCard } from '@/components/RallyCard';
import type { RallyStatus } from '@/lib/siteApiParse';
import { useRallies } from '@/lib/useRallies';

type Filter = 'all' | RallyStatus;

const FILTERS: { id: Filter; label: string }[] = [
  { id: 'all', label: 'All' },
  { id: 'this_week', label: RALLY_STATUS_LABEL.this_week },
  { id: 'learned', label: RALLY_STATUS_LABEL.learned },
  { id: 'missed', label: RALLY_STATUS_LABEL.missed },
  { id: 'not_scheduled', label: RALLY_STATUS_LABEL.not_scheduled },
];

export function RallyChecklistPage() {
  const { rallies, progress, busyId, canMark, toggle } = useRallies();
  const [filter, setFilter] = useState<Filter>('all');

  useEffect(() => {
    document.title = 'Tzivos Hashem · Rallies';
  }, []);

  const shown = useMemo(() => {
    if (!rallies) return [];
    if (filter === 'all') return rallies;
    // By rally, not status: this week's rally stays here after it is learned.
    if (filter === 'this_week') return rallies.filter((rally) => rally.current);
    return rallies.filter((rally) => rally.status === filter);
  }, [rallies, filter]);

  return (
    <section className="page on" data-page="rally-week">
      <Crumb trail={['Rallies']} backToPrevious />
      <div className="sec">
        <div className="wrap">
          {rallies == null && <p className="loading-note">Loading…</p>}
          {rallies != null && rallies.length === 0 && <p className="loading-note">No rallies.</p>}
          {canMark && progress && (
            <div className="rally-progress">
              <p>
                {progress.scheduled_learned} of {progress.scheduled_total} scheduled weeks learned
              </p>
              <p>
                {progress.total_learned} of {progress.total} total rallies learned
              </p>
              <p>
                Learned {progress.learned} · This week {progress.this_week} · Missed {progress.missed} · Not scheduled yet{' '}
                {progress.not_scheduled}
              </p>
            </div>
          )}
          {rallies != null && rallies.length > 0 && canMark && (
            <div className="rally-filters">
              {FILTERS.map((item) => (
                <button
                  key={item.id}
                  type="button"
                  className={filter === item.id ? 'on' : ''}
                  onClick={() => setFilter(item.id)}
                >
                  {item.label}
                </button>
              ))}
            </div>
          )}
          <div className="rally-list">
            {shown.map((rally) => (
              <RallyCard key={rally.id} rally={rally} canMark={canMark} busy={busyId === rally.id} onToggle={toggle} />
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}
