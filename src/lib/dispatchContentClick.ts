import type { MouseEvent } from 'react';
import { hkCardShouldHide } from '@/lib/contentFilters';
import { downloadCoverFrom } from '@/lib/tefCover';
import { openTefPdf } from '@/lib/tefPdf';
import { openPdfViewer } from '@/lib/pdfViewer';
import TEFN from '@/data/static/TEFN.json';

const TEFN_TYPED = TEFN as Record<string, number>;

export interface ContentClickHandlers {
  openSched: (id: string) => void;
  openOlder: (key: string) => void;
  openLightbox: (ids: string) => void;
  navigateBack: (fallback: string) => void;
  go: (id: string) => void;
}

type ClickEvent = MouseEvent<HTMLElement>;

/**
 * Clicks inside a saved page: schedules, filters, jumps, pictures, PDFs, and links.
 * Returns true when the click was handled.
 */
export function dispatchContentClick(
  event: ClickEvent,
  scope: ParentNode,
  handlers: ContentClickHandlers,
): boolean {
  const el = event.target as HTMLElement;
  return (
    onSchedule(event, el, handlers) ||
    onOlder(event, el, handlers) ||
    onCategory(event, el) ||
    onHkFilter(event, el, scope) ||
    onMvTab(event, el, scope) ||
    onMvFilter(event, el, scope) ||
    onJump(event, el) ||
    onZoom(event, el, handlers) ||
    onFull(event, el, handlers) ||
    onTefView(event, el, handlers) ||
    onPdfView(event, el) ||
    onTefPdf(event, el) ||
    onCover(event, el) ||
    onBack(event, el, handlers) ||
    onTopicLightbox(event, el, handlers) ||
    onGo(event, el, handlers)
  );
}

function onSchedule(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const schBtn = el.closest<HTMLElement>('.schbtn');
  if (!schBtn) return false;
  const id = schBtn.getAttribute('data-sch');
  if (!id) return false;
  event.preventDefault();
  handlers.openSched(id);
  return true;
}

function onOlder(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const olderBtn = el.closest<HTMLElement>('[data-older]');
  if (!olderBtn) return false;
  event.preventDefault();
  handlers.openOlder(olderBtn.getAttribute('data-older') ?? '');
  return true;
}

function onCategory(event: ClickEvent, el: HTMLElement): boolean {
  const catTog = el.closest<HTMLElement>('.cattog');
  if (!catTog) return false;
  event.preventDefault();
  const cat = catTog.getAttribute('data-cat');
  if (cat) {
    const on = document.documentElement.classList.toggle(`on-${cat}`);
    document.querySelectorAll(`.cattog[data-cat="${cat}"]`).forEach((b) => {
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }
  return true;
}

function onHkFilter(event: ClickEvent, el: HTMLElement, scope: ParentNode): boolean {
  const hkTog = el.closest<HTMLElement>('.hktog');
  if (!hkTog) return false;
  event.preventDefault();
  const filterScope = hkTog.closest('.wrap') ?? scope;
  const v = hkTog.getAttribute('data-hk') ?? '';
  filterScope.querySelectorAll('.hktog').forEach((b) => {
    b.setAttribute('aria-pressed', b === hkTog ? 'true' : 'false');
  });
  filterScope.querySelectorAll('.hkcard').forEach((c) => {
    c.classList.toggle('mvhide', hkCardShouldHide(c.getAttribute('data-hk'), v));
  });
  return true;
}

function onMvTab(event: ClickEvent, el: HTMLElement, scope: ParentNode): boolean {
  const mvTab = el.closest<HTMLElement>('.mvtab');
  if (!mvTab) return false;
  event.preventDefault();
  selectMvTab(mvTab, scope);
  return true;
}

/** Show one tab's cards on a tabbed page, and clear any filter over them. */
function selectMvTab(mvTab: HTMLElement, scope: ParentNode): void {
  const filterScope = mvTab.closest('.wrap') ?? scope;
  filterScope.querySelectorAll('.mvtog').forEach((b) => b.setAttribute('aria-pressed', 'false'));
  filterScope.querySelectorAll('.mvcard').forEach((c) => c.classList.remove('mvhide'));
  filterScope.querySelectorAll('.mvtab').forEach((b) => b.classList.toggle('on', b === mvTab));
  const id = mvTab.getAttribute('data-mvtab');
  filterScope.querySelectorAll('.mvgrid').forEach((g) => g.classList.toggle('off', g.id !== id));
}

/** Open a page on the tab its link names (`cYomTov?tab=ytg3`). An unknown tab leaves the page as it is. */
export function openLinkedTab(scope: ParentNode, id: string): void {
  const tab = Array.from(scope.querySelectorAll<HTMLElement>('.mvtab')).find((b) => b.getAttribute('data-mvtab') === id);
  if (!tab) return;
  selectMvTab(tab, scope);
  // Back returns to the page that linked here, not to the one the button names.
  scope.querySelector('.crumb .back .bn')?.remove();
}

function onMvFilter(event: ClickEvent, el: HTMLElement, scope: ParentNode): boolean {
  const mvTog = el.closest<HTMLElement>('.mvtog');
  if (!mvTog) return false;
  event.preventDefault();
  const filterScope = mvTog.closest('.wrap') ?? scope;
  const was = mvTog.getAttribute('aria-pressed') === 'true';
  filterScope.querySelectorAll('.mvtog').forEach((b) => b.setAttribute('aria-pressed', 'false'));
  if (was) {
    filterScope.querySelectorAll('.mvcard').forEach((c) => c.classList.remove('mvhide'));
    const activeTab = filterScope.querySelector('.mvtab.on');
    const id = activeTab ? activeTab.getAttribute('data-mvtab') : null;
    filterScope.querySelectorAll('.mvgrid').forEach((g) => g.classList.toggle('off', id !== null && g.id !== id));
  } else {
    mvTog.setAttribute('aria-pressed', 'true');
    const mv = mvTog.getAttribute('data-mv');
    filterScope.querySelectorAll('.mvgrid').forEach((g) => g.classList.remove('off'));
    filterScope.querySelectorAll('.mvcard').forEach((c) => c.classList.toggle('mvhide', c.getAttribute('data-mv') !== mv));
  }
  return true;
}

function onJump(event: ClickEvent, el: HTMLElement): boolean {
  const jumpBtn = el.closest<HTMLElement>('.yjbtn,.chumjump');
  if (!jumpBtn) return false;
  const targetId = jumpBtn.getAttribute('data-jump') ?? jumpBtn.getAttribute('data-cj');
  const targetEl = targetId ? document.getElementById(targetId) : null;
  if (targetEl) {
    event.preventDefault();
    targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  return true;
}

function zoomIds(img: HTMLImageElement): string | null {
  const row = img.closest('.pagerow');
  if (row) {
    const ids = Array.from(row.querySelectorAll('img.zoom'))
      .map((x) => x.getAttribute('data-img') ?? x.getAttribute('src'))
      .filter((v): v is string => Boolean(v));
    return ids.join(',');
  }
  return img.getAttribute('data-img') ?? img.getAttribute('src');
}

function onZoom(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const zoomImg = el.closest<HTMLImageElement>('img.zoom');
  if (!zoomImg) return false;
  event.preventDefault();
  event.stopPropagation();
  const ids = zoomIds(zoomImg);
  if (ids) handlers.openLightbox(ids);
  return true;
}

function onFull(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const fullBtn = el.closest<HTMLElement>('[data-full]');
  if (!fullBtn) return false;
  event.preventDefault();
  event.stopPropagation();
  const ids = fullBtn.getAttribute('data-full');
  if (ids) handlers.openLightbox(ids);
  return true;
}

function onTefView(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const tefView = el.closest<HTMLElement>('[data-tefview]');
  if (!tefView) return false;
  event.preventDefault();
  event.stopPropagation();
  const sg = tefView.getAttribute('data-tefview');
  if (sg) {
    const n = TEFN_TYPED[sg] || 0;
    const ids: string[] = [];
    for (let p = 1; p <= n; p++) ids.push(`tefp_${sg}_${p < 10 ? '0' + p : p}`);
    if (ids.length) handlers.openLightbox(ids.join(','));
  }
  return true;
}

function onPdfView(event: ClickEvent, el: HTMLElement): boolean {
  const pdfView = el.closest<HTMLAnchorElement>('a[data-pdfview]');
  if (!pdfView) return false;
  event.preventDefault();
  event.stopPropagation();
  const bar = pdfView.closest('.hachayolbar');
  const label = bar?.querySelector('.hb-i')?.textContent ?? 'Hachayol';
  void openPdfViewer(pdfView.href, label.trim());
  return true;
}

function onTefPdf(event: ClickEvent, el: HTMLElement): boolean {
  const tefPdfBtn = el.closest<HTMLElement>('[data-tefpdf]');
  if (!tefPdfBtn) return false;
  event.preventDefault();
  event.stopPropagation();
  const slug = tefPdfBtn.getAttribute('data-tefpdf');
  if (slug) openTefPdf(slug);
  return true;
}

function onCover(event: ClickEvent, el: HTMLElement): boolean {
  const coverBtn = el.closest<HTMLElement>('[data-tefcover]');
  if (!coverBtn) return false;
  event.preventDefault();
  event.stopPropagation();
  downloadCoverFrom(coverBtn);
  return true;
}

function onBack(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const backBtn = el.closest<HTMLElement>('[data-back]');
  if (!backBtn) return false;
  event.preventDefault();
  const fallback = backBtn.getAttribute('data-back');
  if (fallback) handlers.navigateBack(fallback);
  return true;
}

function onTopicLightbox(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const tpLb = el.closest<HTMLElement>('.tp-lb');
  if (!tpLb) return false;
  event.preventDefault();
  const ids = tpLb.getAttribute('data-lb');
  if (ids) handlers.openLightbox(ids);
  return true;
}

function onGo(event: ClickEvent, el: HTMLElement, handlers: ContentClickHandlers): boolean {
  const goBtn = el.closest<HTMLElement>('[data-go]');
  if (!goBtn) return false;
  event.preventDefault();
  const id = goBtn.getAttribute('data-go');
  if (id) handlers.go(id);
  return true;
}
