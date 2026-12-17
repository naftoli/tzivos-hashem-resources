import IMG from '@/data/static/IMG.json';
import HW from '@/data/static/HW.json';
import NP from '@/data/static/NP.json';

const IMG_TYPED = IMG as Record<string, string>;
const HW_TYPED = HW as Record<string, string>;
const NP_TYPED = NP as Record<string, string>;

/**
 * Port of the monolith's boot-time image pass (right after `branchOf`):
 * `<img data-img>` / `data-hw` / `data-np` have no `src` in the extracted
 * fragments — the maps hold the real `/resources/assets/img/...` URLs.
 * Missing keys remove the picture (or its `.handimg` / `.nigpanel` wrapper),
 * same as the original.
 */
function fill(
  root: ParentNode,
  attr: string,
  map: Record<string, string>,
  missing: (im: HTMLImageElement) => void,
  found?: (im: HTMLImageElement) => void,
): void {
  root.querySelectorAll<HTMLImageElement>(`[${attr}]`).forEach((im) => {
    const u = map[im.getAttribute(attr) ?? ''];
    if (u) {
      im.src = u;
      found?.(im);
    } else {
      missing(im);
    }
  });
}

export function hydrateImages(root: ParentNode): void {
  fill(root, 'data-img', IMG_TYPED, (im) => im.remove());
  fill(root, 'data-hw', HW_TYPED, (im) => im.closest('.handimg')?.remove());
  fill(root, 'data-np', NP_TYPED, (im) => im.closest('.nigpanel')?.remove(), (im) => {
    im.className = 'zoom';
  });
}
