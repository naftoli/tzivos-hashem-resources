import { featureSichosFor, type FeatureSichaPair } from './featureSichosMap.ts';
import { isChildrenSichaFile, sichosFileNameFromHref, sichosPdfHref } from './sichosPdf.ts';

const YIDDISH_NAME = 'Der Rebbe Ret Tzu Kinder';
const ENGLISH_NAME = 'The Rebbe Speaks to Children';
const YIDDISH_LABEL = '<span dir="rtl" lang="yi">דער רבי רעדט צו קינדער</span>';

/** One language of a sicha: its PDF button. `addSichaOverviews` puts the overview under it. */
function sichaCardHtml(fileOrHref: string): string {
  const file = sichosFileNameFromHref(fileOrHref);
  const yiddish = isYiddishFile(file);
  const source = `${yiddish ? `${YIDDISH_NAME} · DRRTK` : 'TRSTC'} ${pagesOf(file)}`;
  return (
    `<div class="sicha-overview"${yiddish ? ' dir="rtl" lang="yi"' : ''}>` +
    `<a class="os-item" href="${sichosPdfHref(file)}" target="_blank" rel="noopener"><span class="os-ic">📖</span>` +
    `<span><b>${yiddish ? YIDDISH_LABEL : ENGLISH_NAME}</b><span dir="ltr">${escapeHtml(source)}</span></span></a></div>`
  );
}

function pairCards(pair: FeatureSichaPair): string {
  return [pair.eHref, pair.yHref].filter(Boolean).map(sichaCardHtml).join('');
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/** Bottom-of-page English and Yiddish sicha cards for a mapped feature spread. */
export function featureSichaButtonsHtml(pageId: string): string {
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (!pairs.length) return '';
  const items = pairs.map(pairCards).join('');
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

/** Turn the page's own children's sicha buttons into the same cards, where they already are. */
function cardOwnButtons(container: HTMLElement): void {
  sichaLinks(container).forEach((link) => {
    const file = linkedFile(link);
    if (!isChildrenSichaFile(file) || link.closest('.sicha-overview')) return;
    if (link.classList.contains('os-item')) {
      link.insertAdjacentHTML('beforebegin', sichaCardHtml(file));
      link.remove();
      return;
    }
    // Small buttons sit in a row that is too narrow for a card, so the card goes under the row.
    const row = link.closest('.imgbtns');
    if (!row) return;
    (row.closest('.sichrow') ?? row.parentElement ?? container).insertAdjacentHTML('beforeend', sichaCardHtml(file));
    link.remove();
    if (!row.querySelector('a, button')) row.remove();
  });
}

/** Put the matched sicha cards at the bottom of a feature page. */
export function applyFeatureSichaButtons(container: HTMLElement, pageId: string): void {
  container.querySelectorAll('.feature-sichos').forEach((node) => node.remove());
  rewriteSichaPdfHrefs(container);
  relabelMislabeledSichaButtons(container);
  const pairs = featureSichosFor(pageId).filter((p) => !p.missing);
  if (pairs.length && !pageAlreadyRight(container, pairs)) {
    removeOldChildrenSichos(container);
    const wrap =
      container.querySelector('.sec .wrap') ??
      container.querySelector('.wrap') ??
      container.querySelector('.page') ??
      container;
    wrap.insertAdjacentHTML('beforeend', featureSichaButtonsHtml(pageId));
  }
  cardOwnButtons(container);
}

/**
 * Fill each sicha card with the overview of its own PDF and language. The library catalog is about 1 MB,
 * so it loads only for a page that has a card. Until then, or if it fails to load, the PDF buttons stand alone.
 */
export async function addSichaOverviews(container: HTMLElement): Promise<void> {
  if (!container.querySelector('.sicha-overview')) return;
  const catalog = await import('./sichos.ts').catch(() => null);
  if (!catalog) return;
  container.querySelectorAll('.sicha-overview').forEach((card) => {
    const link = card.querySelector('a.os-item');
    if (!link || card.querySelector('h3')) return;
    const file = linkedFile(link);
    const overview = catalog.overviewForFile(file);
    if (!overview) return;
    const heading = `Overview — ${isYiddishFile(file) ? 'Yiddish' : 'English'}`;
    card.insertAdjacentHTML('beforeend', `<h3>${heading}</h3><p>${escapeHtml(overview)}</p>`);
  });
}
