import { featureSichosFor, type FeatureSichaPair } from './featureSichosMap.ts';
import { isChildrenSichaFile, sichosFileNameFromHref, sichosPdfHref } from './sichosPdf.ts';

const YIDDISH_NAME = 'Der Rebbe Ret Tzu Kinder';
const ENGLISH_NAME = 'The Rebbe Speaks to Children';
const YIDDISH_LABEL = '<span dir="rtl" lang="yi">דער רבי רעדט צו קינדער</span>';

function pairButtons(pair: FeatureSichaPair): string {
  const yHref = pair.yHref ? sichosPdfHref(pair.yHref) : '';
  const eHref = pair.eHref ? sichosPdfHref(pair.eHref) : '';
  const yiddish = yHref
    ? `<a class="os-item" href="${yHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b>${YIDDISH_LABEL}</b><span>${YIDDISH_NAME} · ${escapeHtml(pair.yVolume || pair.yFile)}</span></span></a>`
    : '';
  const english = eHref
    ? `<a class="os-item" href="${eHref}" target="_blank" rel="noopener"><span class="os-ic">📖</span><span><b>${ENGLISH_NAME}</b><span>${escapeHtml(pair.eVolume || pair.eFile)}</span></span></a>`
    : '';
  const volumes = [pair.yVolume, pair.eVolume].filter(Boolean).join(' · ');
  const library = `<button type="button" class="os-item feature-sicha-lib" data-go="${pair.pageId}"><span class="os-ic">📚</span><span><b>Open this sicha in the library</b><span>${escapeHtml(volumes)}</span></span></button>`;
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
    `<div class="os-h">${YIDDISH_NAME} · ${ENGLISH_NAME}</div>` +
    `<div class="os-list">${items}</div></div>`
  );
}

function sichaLinks(container: HTMLElement): HTMLAnchorElement[] {
  return Array.from(container.querySelectorAll<HTMLAnchorElement>('a[href*="sichos/"]'));
}

function linkedFile(link: Element): string {
  return sichosFileNameFromHref(link.getAttribute('href') ?? '');
}

/** Existing sichos PDF links used %2C for commas, older DRRTK file names, and a relative folder. */
export function rewriteSichaPdfHrefs(container: HTMLElement): void {
  sichaLinks(container).forEach((link) => {
    const href = link.getAttribute('href') ?? '';
    const next = sichosPdfHref(href);
    if (next && next !== href) link.setAttribute('href', next);
  });
}

/** `DRRTK vol 4 - p 32-34.pdf` is the Yiddish children's booklet, `TRSTC ...` the English one. */
function isYiddishFile(name: string): boolean {
  return /^DRRTK\b/i.test(name);
}

function pagesOf(name: string): string {
  return name
    .replace(/\.pdf$/i, '')
    .replace(/^(DRRTK|TRSTC)\s+/i, '')
    .replace(/^vol\.?\s*(\d+)\s*[-,]\s*p\.?\s*/i, 'vol. $1, p. ');
}

/**
 * Name every sicha link after the PDF it opens. Pages were printed with `Sicha 1`, `Sicha 2`, which does not say
 * which one is Yiddish, and some Orders pages call a Likkutei Sichos PDF "The Rebbe Speaks to Children".
 */
export function relabelMislabeledSichaButtons(container: HTMLElement): void {
  sichaLinks(container).forEach((link) => {
    const name = linkedFile(link);
    if (!name) return;
    const title = link.querySelector('b');
    if (!title) {
      if (!/^Sicha( \d+)?$/i.test((link.textContent ?? '').trim())) return;
      link.textContent = isChildrenSichaFile(name)
        ? `${isYiddishFile(name) ? YIDDISH_NAME : ENGLISH_NAME} · ${pagesOf(name)}`
        : name.replace(/\.pdf$/i, '');
      return;
    }
    const label = (title.textContent ?? '').trim();
    const saysEnglish = /rebbe speaks to children/i.test(label);
    const saysYiddish = /rebbe ret tzu kinder|דער רבי רעדט/i.test(label);
    if (!saysEnglish && !saysYiddish) return;
    if (isChildrenSichaFile(name)) {
      if (isYiddishFile(name) && saysEnglish) title.innerHTML = YIDDISH_LABEL;
      else if (!isYiddishFile(name) && saysYiddish) title.textContent = ENGLISH_NAME;
      return;
    }
    title.textContent = name.replace(/\.pdf$/i, '');
    const subtitle = Array.from(title.parentElement?.children ?? []).find((el) => el.tagName === 'SPAN');
    if (subtitle && /adapted for children/i.test(subtitle.textContent ?? '')) subtitle.textContent = 'PDF';
  });
}

/**
 * The page's own buttons already are the mapped sichos: every mapped PDF has a labelled button,
 * and there is no children's sicha that belongs to another page.
 */
function pageAlreadyRight(container: HTMLElement, pairs: FeatureSichaPair[]): boolean {
  const want = new Set(
    pairs
      .flatMap((pair) => [pair.yHref, pair.eHref])
      .filter(Boolean)
      .map((href) => sichosFileNameFromHref(href)),
  );
  const links = sichaLinks(container).filter((link) => isChildrenSichaFile(linkedFile(link)));
  const have = new Set(links.filter((link) => link.classList.contains('os-item')).map(linkedFile));
  return links.every((link) => want.has(linkedFile(link))) && [...want].every((name) => have.has(name));
}

/** The mapped buttons replace the page's own children's sichos. Links to other seforim stay. */
function removeOldChildrenSichos(container: HTMLElement): void {
  sichaLinks(container).forEach((link) => {
    if (!isChildrenSichaFile(linkedFile(link))) return;
    const box = link.closest('.ordersub, .sichrow');
    link.remove();
    if (box && !box.querySelector('a, button')) box.remove();
  });
}

/** Put the matched sicha buttons at the bottom of a feature page. */
export function applyFeatureSichaButtons(container: HTMLElement, pageId: string): void {
  container.querySelectorAll('.feature-sichos').forEach((node) => node.remove());
  rewriteSichaPdfHrefs(container);
  relabelMislabeledSichaButtons(container);
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (!pairs.length || pageAlreadyRight(container, pairs)) return;
  removeOldChildrenSichos(container);
  const wrap =
    container.querySelector('.sec .wrap') ??
    container.querySelector('.wrap') ??
    container.querySelector('.page') ??
    container;
  wrap.insertAdjacentHTML('beforeend', featureSichaButtonsHtml(pageId));
}
