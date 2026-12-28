import { useNavigate } from 'react-router-dom';
import { useLanguage } from '@/components/LanguageProvider';
import { navigateBack } from '@/lib/navState';

interface CrumbProps {
  /** Trail segments after "Resources", e.g. ['Calendar'] or ['Campaign', 'Hiskashrus']. */
  trail: string[];
  /** Back returns to the page the visitor came from, for a page that opens from several places. */
  backToPrevious?: boolean;
}

/**
 * Ports the `.crumb` breadcrumb bar markup that the extracted page fragments already
 * carry inline (see e.g. campaign.json's `<div class="crumb">...</div>`), for the
 * hand-written pages (CalendarPage, MarkingPage) that don't come from an extracted
 * HTML fragment and so need it built from scratch.
 */
export function Crumb({ trail, backToPrevious = false }: CrumbProps) {
  const navigate = useNavigate();
  const { t } = useLanguage();

  return (
    <div className="crumb">
      <div className="wrap">
        <button className="back" onClick={() => (backToPrevious ? navigateBack(navigate, 'home') : navigate('/home'))}>
          &#8592; {t('Back')}
          {!backToPrevious && <span className="bn"> {t('to Resources')}</span>}
        </button>
        <span className="csep" />
        <button onClick={() => navigate('/home')}>{t('Resources')}</button>
        {trail.map((label, i) => (
          <span key={i} style={{ display: 'contents' }}>
            <span className="sep">&#8250;</span>
            <span>{t(label)}</span>
          </span>
        ))}
      </div>
    </div>
  );
}
