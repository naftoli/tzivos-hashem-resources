import { featureSichosFor, type FeatureSichaPair } from './featureSichosMap';
import { isChildrenSichaFile, sichosFileNameFromHref, sichosPdfHref } from './sichosPdf';

function pairButtons(pair: FeatureSichaPair): string {
  const yHref = pair.yHref ? sichosPdfHref(pair.yHref) : '';
  const eHref = pair.eHref ? sichosPdfHref(pair.eHref) : '';
  const yiddish = yHref
    ? `<a class="os-item" href="${yHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b><span dir="rtl" lang="yi">דער רבי רעדט צו קינדער</span></b><span>Der Rebbe Ret Tzu Kinder · ${escapeHtml(pair.yVolume || pair.yFile)}</span></span></a>`
    : '';
  const english = eHref
    ? `<a class="os-item" href="${eHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b>The Rebbe Speaks to Children</b><span>${escapeHtml(pair.eVolume || pair.eFile)}</span></span></a>`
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

/** Existing sichos PDF links used %2C for commas, older DRRTK file names, and a relative folder. */
export function rewriteSichaPdfHrefs(container: HTMLElement): void {
  container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]').forEach((link) => {
    const href = link.getAttribute('href') ?? '';
    const next = sichosPdfHref(href);
    if (next && next !== href) link.setAttribute('href', next);
  });
}

/**
 * Some Orders pages label a Likkutei Sichos PDF as "The Rebbe Speaks to Children".
 * That is the source sicha for the week, not the English children's booklet.
 */
export function relabelMislabeledSichaButtons(container: HTMLElement): void {
  container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]').forEach((link) => {
    const name = sichosFileNameFromHref(link.getAttribute('href') ?? '');
    if (!name || isChildrenSichaFile(name)) return;
    const title = link.querySelector('b');
    if (!title) return;
    const label = (title.textContent ?? '').trim();
    if (!/rebbe speaks to children/i.test(label) && !/rebbe ret tzu kinder/i.test(label)) return;
    title.textContent = name.replace(/\.pdf$/i, '');
    const subtitle = title.parentElement?.querySelector('span');
    if (subtitle && /adapted for children/i.test(subtitle.textContent ?? '')) {
      subtitle.textContent = 'PDF';
    }
  });
}

function resolvedPairHrefs(pair: FeatureSichaPair): { yHref: string; eHref: string } {
  return {
    yHref: pair.yHref ? sichosPdfHref(pair.yHref) : '',
    eHref: pair.eHref ? sichosPdfHref(pair.eHref) : '',
  };
}

function pageAlreadyLinks(container: HTMLElement, href: string): boolean {
  if (!href) return true;
  const want = decodeHref(href);
  const wantName = sichosFileNameFromHref(href);
  return Array.from(container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]')).some((link) => {
    const got = decodeHref(link.getAttribute('href') ?? '');
    return got === want || sichosFileNameFromHref(got) === wantName;
  });
}

function removeOldSichaOrdersubs(container: HTMLElement): void {
  container.querySelectorAll<HTMLElement>('.ordersub').forEach((box) => {
    if (box.classList.contains('feature-sichos')) return;
    if (box.querySelector('a[href*="sichos/"]')) box.remove();
  });
}

/** Put the matched sicha buttons at the bottom of a feature page. */
export function applyFeatureSichaButtons(container: HTMLElement, pageId: string): void {
  container.querySelectorAll('.feature-sichos').forEach((node) => node.remove());
  rewriteSichaPdfHrefs(container);
  relabelMislabeledSichaButtons(container);
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (!pairs.length) return;
  const alreadyShown = pairs.every((pair) => {
    const hrefs = resolvedPairHrefs(pair);
    return pageAlreadyLinks(container, hrefs.yHref) && pageAlreadyLinks(container, hrefs.eHref);
  });
  if (alreadyShown) return;
  removeOldSichaOrdersubs(container);
  const html = featureSichaButtonsHtml(pageId);
  if (!html) return;
  const wrap =
    container.querySelector('.sec .wrap') ??
    container.querySelector('.wrap') ??
    container.querySelector('.page') ??
    container;
  wrap.insertAdjacentHTML('beforeend', html);
}
