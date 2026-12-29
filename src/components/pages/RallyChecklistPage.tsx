import { useEffect, useMemo, useState } from 'react';
import { Crumb } from '@/components/Crumb';
import { RALLY_STATUS_LABEL, RallyCard } from '@/components/RallyCard';
import type { RallyStatus } from '@/lib/siteApiParse';
import { groupRallies, scheduledRallies, type RallySort } from '@/lib/rallies';
import { useRallies } from '@/lib/useRallies';

type Filter = 'all' | 'scheduled' | Exclude<RallyStatus, 'upcoming'>;

const FILTERS: { id: Filter; label: string }[] = [
  { id: 'all', label: 'All' },
  { id: 'this_week', label: RALLY_STATUS_LABEL.this_week },
  { id: 'learned', label: RALLY_STATUS_LABEL.learned },
  { id: 'missed', label: RALLY_STATUS_LABEL.missed },
  { id: 'scheduled', label: 'Scheduled' },
  { id: 'not_scheduled', label: RALLY_STATUS_LABEL.not_scheduled },
];

const SORTS: { id: RallySort; label: string }[] = [
  { id: 'date', label: 'Sort by Date' },
  { id: 'year', label: 'By Year' },
  { id: 'yom_tov', label: 'By Yom Tov' },
];

export function RallyChecklistPage() {
  const { rallies, progress, busyId, canMark, toggle } = useRallies();
  const [filter, setFilter] = useState<Filter>('all');
  const [sort, setSort] = useState<RallySort>('date');

  useEffect(() => {
    document.title = 'Tzivos Hashem · Rallies';
  }, []);

  const shown = useMemo(() => {
    if (!rallies) return [];
    if (filter === 'all') return rallies;
    if (filter === 'scheduled') return scheduledRallies(rallies);
    // By rally, not status: this week's rally stays here after it is learned.
    if (filter === 'this_week') return rallies.filter((rally) => rally.current);
    return rallies.filter((rally) => rally.status === filter);
  }, [rallies, filter]);
  const groups = useMemo(() => groupRallies(shown, sort), [shown, sort]);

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
            </div>
          )}
          {rallies != null && rallies.length > 0 && (
            <div className="rally-controls">
              {canMark && (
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
              <div className="rally-sort">
                {SORTS.map((item) => (
                  <button key={item.id} type="button" aria-pressed={sort === item.id} onClick={() => setSort(item.id)}>
                    {item.label}
                  </button>
                ))}
              </div>
            </div>
          )}
          {groups.map((group) => (
            <div key={group.heading} className="rally-group">
              {group.heading && (
                <h2>
                  <bdi>{group.heading}</bdi>
                </h2>
              )}
              <div className="rally-list">
                {group.rallies.map((rally) => (
                  <RallyCard key={rally.id} rally={rally} canMark={canMark} busy={busyId === rally.id} onToggle={toggle} />
                ))}
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
