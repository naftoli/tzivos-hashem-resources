import { RallyLinks } from '@/components/RallyMedia';
import { isUpcoming, type RallyItem, type RallyStatus } from '@/lib/siteApiParse';

export const RALLY_STATUS_LABEL: Record<RallyStatus, string> = {
  learned: 'Learned',
  this_week: 'This week',
  missed: 'Missed',
  upcoming: 'Upcoming',
  not_scheduled: 'Not scheduled yet',
};

interface RallyCardProps {
  rally: RallyItem;
  /** Signed in, so this person's own status and learnt check are shown. */
  canMark: boolean;
  busy: boolean;
  onToggle: (rally: RallyItem) => Promise<void>;
}

export function RallyCard({ rally, canMark, busy, onToggle }: RallyCardProps) {
  return (
    <article className={`rally-card${rally.current ? ' current' : ''}${rally.learnt ? ' learnt' : ''}`}>
      <div className="rally-top">
        <div>
          {rally.current && <div className="eyebrow">Rally of the Week</div>}
          <h3 dir="rtl">{rally.title}</h3>
          <div className="meta" dir="rtl">
            {rally.date}
            {rally.year ? ` · ${rally.year}` : ''}
          </div>
          {rally.week && (
            <div className="rally-week">
              {isUpcoming(rally) && <span className="rally-status upcoming">{RALLY_STATUS_LABEL.upcoming}</span>}
              {rally.week.name && <bdi dir="ltr">{rally.week.name}</bdi>}
              <span>{rally.week.dates}</span>
            </div>
          )}
          {canMark && rally.status !== 'upcoming' && (
            <span className={`rally-status ${rally.status}`}>{RALLY_STATUS_LABEL[rally.status]}</span>
          )}
        </div>
        {canMark && (
          <label className="rally-check">
            <input type="checkbox" checked={rally.learnt} disabled={busy} onChange={() => void onToggle(rally)} />
            Learnt
          </label>
        )}
      </div>
      <RallyLinks rally={rally} />
    </article>
  );
}
