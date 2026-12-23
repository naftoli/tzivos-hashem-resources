import { featureSichosFor, type FeatureSichaPair } from './featureSichosMap';

function pairButtons(pair: FeatureSichaPair): string {
  const yiddish = pair.yHref
    ? `<a class="os-item" href="${pair.yHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b><span dir="rtl" lang="yi">דער רבי רעדט צו קינדער</span></b><span>Der Rebbe Ret Tzu Kinder · ${escapeHtml(pair.yVolume || pair.yFile)}</span></span></a>`
    : '';
  const english = pair.eHref
    ? `<a class="os-item" href="${pair.eHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b>The Rebbe Speaks to Children</b><span>${escapeHtml(pair.eVolume || pair.eFile)}</span></span></a>`
    : '';
  const library = `<button type="button" class="os-item feature-sicha-lib" data-go="${pair.pageId}"><span class="os-ic">📚</span><span><b>${escapeHtml(pair.yid)} · ${escapeHtml(pair.eid)}</b><span>Open this sicha in the library</span></span></button>`;
  return yiddish + english + library;
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/** Bottom-of-page Yiddish and English sicha buttons for a mapped feature spread. */
export function featureSichaButtonsHtml(pageId: string): string {
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (!pairs.length) return '';
  const items = pairs.map(pairButtons).join('');
  return (
    `<div class="ordersub feature-sichos" data-feature-sichos="${pageId}">` +
    `<div class="os-h">Der Rebbe Ret Tzu Kinder · The Rebbe Speaks to Children</div>` +
    `<div class="os-list">${items}</div></div>`
  );
}

function decodeHref(href: string): string {
  try {
    return decodeURIComponent(href);
  } catch {
    return href;
  }
}

function dropboxSichaName(fileName: string): string {
  return fileName
    .replace(/^DRRTK vol\.\s*(\d+),\s*p\.\s*/i, 'DRRTK vol $1 - p ')
    .replace(/^DRRTK vol\s+(\d+)\s+p\s+/i, 'DRRTK vol $1 - p ');
}

/** Existing sichos PDF links used %2C for commas and older DRRTK file names. */
export function rewriteSichaPdfHrefs(container: HTMLElement): void {
  container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]').forEach((link) => {
    const href = link.getAttribute('href') ?? '';
    const decoded = decodeHref(href.replace(/%2C/gi, ','));
    const slash = decoded.lastIndexOf('/');
    if (slash < 0) return;
    const folder = decoded.slice(0, slash + 1);
    const name = dropboxSichaName(decoded.slice(slash + 1));
    const next = folder + encodeURI(name).replace(/%2C/gi, ',');
    if (next !== href) link.setAttribute('href', next);
  });
}

function pageAlreadyLinks(container: HTMLElement, href: string): boolean {
  if (!href) return true;
  const want = decodeHref(href);
  return Array.from(container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]')).some((link) => {
    return decodeHref(link.getAttribute('href') ?? '') === want;
  });
}

/** Put the matched sicha buttons at the bottom of a feature page. */
export function applyFeatureSichaButtons(container: HTMLElement, pageId: string): void {
  container.querySelectorAll('.feature-sichos').forEach((node) => node.remove());
  rewriteSichaPdfHrefs(container);
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (!pairs.length) return;
  const alreadyShown = pairs.every((pair) => pageAlreadyLinks(container, pair.yHref) && pageAlreadyLinks(container, pair.eHref));
  if (alreadyShown) return;
  const html = featureSichaButtonsHtml(pageId);
  if (!html) return;
  const wrap =
    container.querySelector('.sec .wrap') ??
    container.querySelector('.wrap') ??
    container.querySelector('.page') ??
    container;
  wrap.insertAdjacentHTML('beforeend', html);
}
