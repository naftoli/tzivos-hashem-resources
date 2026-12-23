import { useEffect, useMemo, useState } from 'react';
import { Crumb } from '@/components/Crumb';
import { useTzhUser } from '@/components/AuthGate';
import { RallyLinks } from '@/components/RallyMedia';
import { canMarkRalliesLearnt } from '@/lib/rallies';
import { fetchRallies, setRallyLearnt } from '@/lib/siteApi';
import type { RallyItem, RallyProgress, RallyStatus } from '@/lib/siteApiParse';

type Filter = 'all' | RallyStatus;

const FILTERS: { id: Filter; label: string }[] = [
  { id: 'all', label: 'All' },
  { id: 'learned', label: 'Learned' },
  { id: 'missed', label: 'Missed' },
  { id: 'not_scheduled', label: 'Not scheduled yet' },
];

const STATUS_LABEL: Record<RallyStatus, string> = {
  learned: 'Learned',
  missed: 'Missed',
  not_scheduled: 'Not scheduled yet',
};

export function RallyChecklistPage() {
  const user = useTzhUser();
  const canMark = canMarkRalliesLearnt(Boolean(user));
  const [rallies, setRallies] = useState<RallyItem[] | null>(null);
  const [progress, setProgress] = useState<RallyProgress | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [filter, setFilter] = useState<Filter>('all');

  useEffect(() => {
    let alive = true;
    fetchRallies().then((list) => {
      if (!alive) return;
      setRallies(list?.rallies ?? []);
      setProgress(list?.progress ?? null);
    });
    return () => {
      alive = false;
    };
  }, []);

  const current = rallies?.find((rally) => rally.current) ?? null;
  useEffect(() => {
    document.title = current ? 'Tzivos Hashem · Rally of the Week' : 'Tzivos Hashem · Rallies';
  }, [current]);

  const shown = useMemo(() => {
    if (!rallies) return [];
    if (filter === 'all') return rallies;
    return rallies.filter((rally) => rally.status === filter);
  }, [rallies, filter]);

  async function toggle(rally: RallyItem) {
    if (!canMark) return;
    const next = !rally.learnt;
    setBusyId(rally.id);
    setRallies((rows) => rows?.map((row) => (row.id === rally.id ? withLearnt(row, next) : row)) ?? rows);
    const ok = await setRallyLearnt(rally.id, next);
    if (!ok) {
      setRallies((rows) => rows?.map((row) => (row.id === rally.id ? rally : row)) ?? rows);
    } else {
      const list = await fetchRallies();
      if (list) {
        setRallies(list.rallies);
        setProgress(list.progress);
      }
    }
    setBusyId(null);
  }

  return (
    <section className="page on" data-page="rally-week">
      <Crumb trail={['Rallies']} />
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
                Learned {progress.learned} · Missed {progress.missed} · Not scheduled yet {progress.not_scheduled}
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
              <article key={rally.id} className={`rally-card${rally.current ? ' current' : ''}${rally.learnt ? ' learnt' : ''}`}>
                <div className="rally-top">
                  <div>
                    {rally.current && <div className="eyebrow">Rally of the Week</div>}
                    <h3 dir="rtl">{rally.title}</h3>
                    <div className="meta" dir="rtl">
                      {rally.date}
                      {rally.year ? ` · ${rally.year}` : ''}
                    </div>
                    {canMark && <span className={`rally-status ${rally.status}`}>{STATUS_LABEL[rally.status]}</span>}
                  </div>
                  {canMark && (
                    <label className="rally-check">
                      <input
                        type="checkbox"
                        checked={rally.learnt}
                        disabled={busyId === rally.id}
                        onChange={() => void toggle(rally)}
                      />
                      Learnt
                    </label>
                  )}
                </div>
                <RallyLinks rally={rally} />
              </article>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

function withLearnt(rally: RallyItem, learnt: boolean): RallyItem {
  const status: RallyStatus = learnt ? 'learned' : rally.used ? 'missed' : 'not_scheduled';
  return { ...rally, learnt, status };
}
