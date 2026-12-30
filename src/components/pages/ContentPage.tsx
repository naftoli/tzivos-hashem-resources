import { useLayoutEffect, useRef, useState, type MouseEvent } from 'react';
import { createPortal } from 'react-dom';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { altCrumbBranch, hasPage, isStaffPage, pageBranch, STAFF_CAMPAIGN_PAGE, STAFF_SICHA_PAGE } from '@/data/pageMeta';
import { applyTranslations } from '@/lib/languages';
import { allowFrameFullscreen } from '@/lib/embeds';
import { usePageHtml } from '@/lib/usePageHtml';
import { useLanguage } from '@/components/LanguageProvider';
import { applyWeekState } from '@/lib/applyWeekState';
import { hydrateImages } from '@/lib/hydrateImages';
import { hydrateFilePreviews } from '@/lib/filePreview';
import { dispatchContentClick, openLinkedTab } from '@/lib/dispatchContentClick';
import { ensureBiurCovers } from '@/lib/tefCover';
import { useScheduleModal } from '@/components/ScheduleModal';
import { useLightbox } from '@/components/Lightbox';
import { navigateBack, setCtxFrom, wantedBranch } from '@/lib/navState';
import { PromotionsTable } from '@/components/pages/PromotionsTable';
import { ChitasFeed } from '@/components/pages/ChitasFeed';
import { RallyWeekHighlight } from '@/components/RallyWeekHighlight';
import { addSichaOverviews, applyFeatureSichaButtons } from '@/lib/featureSichaButtons';

interface ContentPageProps {
  pageId: string;
}

function swapLiveRegion(container: HTMLElement, selectors: string[]): HTMLElement | null {
  const nodes = selectors
    .map((sel) => container.querySelector(sel))
    .filter((n): n is Element => Boolean(n));
  if (!nodes.length || !nodes[0].parentNode) return null;
  const portalNode = document.createElement('div');
  portalNode.className = 'live-region';
  nodes[0].parentNode.insertBefore(portalNode, nodes[0]);
  nodes.forEach((n) => n.remove());
  return portalNode;
}

function applyAltCrumb(container: HTMLElement, pageId: string, fallbackBranch: string): void {
  const altBranch = altCrumbBranch[pageId];
  if (!altBranch) return;
  if (wantedBranch(fallbackBranch) !== altBranch) return;
  const altTemplate = container.querySelector<HTMLTemplateElement>('template.altcrumb');
  const bar = container.querySelector('.crumb .wrap');
  if (!altTemplate || !bar) return;
  const pdfBtn = bar.querySelector('.pdfbtn');
  const pdfHTML = pdfBtn ? pdfBtn.outerHTML : '';
  bar.innerHTML = altTemplate.innerHTML + pdfHTML;
}

/**
 * Generic renderer for the extracted content pages (date/campaign/rally/
 * promotions/chitas/home). Hydrates `data-img`/`data-hw` maps, then delegates
 * clicks to `dispatchContentClick`.
 */
export function ContentPage({ pageId }: ContentPageProps) {
  const navigate = useNavigate();
  const tab = useSearchParams()[0].get('tab');
  const { openSched, openOlder } = useScheduleModal();
  const { openLightbox } = useLightbox();
  const { strings, t } = useLanguage();
  const branch = pageBranch[pageId] ?? (STAFF_CAMPAIGN_PAGE.test(pageId) || STAFF_SICHA_PAGE.test(pageId) ? 'campaign' : undefined);
  const containerRef = useRef<HTMLDivElement>(null);
  const html = usePageHtml(pageId);
  const [promoPortalNode, setPromoPortalNode] = useState<HTMLElement | null>(null);
  const [chitasPortalNode, setChitasPortalNode] = useState<HTMLElement | null>(null);
  const [heroRallyMount, setHeroRallyMount] = useState<HTMLElement | null>(null);
  const [belowRallyMount, setBelowRallyMount] = useState<HTMLElement | null>(null);

  useLayoutEffect(() => {
    const container = containerRef.current;
    if (!container || html == null) return;

    // Assign HTML here, not via dangerouslySetInnerHTML. A React-managed
    // innerHTML host wipes the live-region node on the next render, so the
    // AJAX result painted into a detached portal while the page kept showing
    // the static "Loading…" placeholders.
    container.innerHTML = allowFrameFullscreen(html);
    applyTranslations(container, strings);
    if (pageId === 'cBiurTefillah') ensureBiurCovers(container);
    hydrateImages(container);
    const stopPreviews = hydrateFilePreviews(container);
    applyWeekState(container);
    applyAltCrumb(container, pageId, branch ?? pageId);
    if (tab) openLinkedTab(container, tab);
    applyFeatureSichaButtons(container, pageId);
    void addSichaOverviews(container);
    const promo = pageId === 'promotions' ? swapLiveRegion(container, ['#promoMonth', 'table.tbl']) : null;
    const chitas = pageId === 'chitas' ? swapLiveRegion(container, ['#chFeed']) : null;
    let heroRally: HTMLElement | null = null;
    let belowRally: HTMLElement | null = null;
    if (pageId === 'home') {
      const heroWrap = container.querySelector('.hero .wrap');
      if (heroWrap) {
        // Keep the Parsha text together on the left so the rally can sit beside it.
        const copy = document.createElement('div');
        copy.className = 'hero-copy';
        while (heroWrap.firstChild) copy.appendChild(heroWrap.firstChild);
        heroWrap.appendChild(copy);
        heroRally = document.createElement('div');
        heroRally.className = 'hero-rally-slot';
        heroWrap.appendChild(heroRally);
      }
      const anchor = container.querySelector('.band') || container.querySelector('.hero') || container.firstElementChild;
      if (anchor?.parentNode) {
        belowRally = document.createElement('div');
        anchor.parentNode.insertBefore(belowRally, anchor.nextSibling);
      }
    }
    setPromoPortalNode(promo);
    setChitasPortalNode(chitas);
    setHeroRallyMount(heroRally);
    setBelowRallyMount(belowRally);

    const h = container.querySelector('h1,h2');
    document.title = `Tzivos Hashem · ${h ? (h.textContent ?? '').trim() : 'Resources'}`;

    return () => {
      stopPreviews();
      setPromoPortalNode(null);
      setChitasPortalNode(null);
      setHeroRallyMount(null);
      setBelowRallyMount(null);
      container.innerHTML = '';
    };
  }, [html, pageId, branch, strings, tab]);

  function handleClick(event: MouseEvent<HTMLDivElement>) {
    if (!containerRef.current) return;
    dispatchContentClick(event, containerRef.current, {
      openSched,
      openOlder,
      openLightbox,
      navigateBack: (fallback) => navigateBack(navigate, fallback),
      go: (id) => {
        setCtxFrom(branch ?? pageId);
        navigate(`/${id}`);
      },
    });
  }

  if (!hasPage(pageId) || (html === '' && isStaffPage(pageId))) {
    return (
      <section className="page on" data-page={pageId}>
        <div className="sec">
          <div className="wrap">
            <div className="sec-h">
              <h2>{t('Page not found')}</h2>
            </div>
            <button className="btn btn-p" onClick={() => navigate('/home')}>
              {t('Back to Resources')}
            </button>
          </div>
        </div>
      </section>
    );
  }

  return (
    <>
      {/* Sibling, never a child of the innerHTML-managed container: shown only
          while a lazy branch chunk is still fetching (see the load effect). */}
      {html == null && (
        <section className="page on">
          <div className="sec">
            <div className="wrap">
              <p className="loading-note" role="status" aria-live="polite">
                {t('Loading…')}
              </p>
            </div>
          </div>
        </section>
      )}
      <div ref={containerRef} onClick={handleClick} />
      {promoPortalNode && createPortal(<PromotionsTable />, promoPortalNode)}
      {chitasPortalNode && createPortal(<ChitasFeed />, chitasPortalNode)}
      {(heroRallyMount || belowRallyMount) && (
        <RallyWeekHighlight hero={heroRallyMount} below={belowRallyMount} />
      )}
    </>
  );
}
