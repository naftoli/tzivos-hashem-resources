import featuresJson from '../data/static/sichaFeatures.json' with { type: 'json' };
import { FEATURE_SICHOS } from './featureSichosMap.ts';

export interface SichaFeature {
  id: string;
  title: string;
  /** The feature, its parsha or Yom Tov, and its Hachayol, e.g. `Parsha Podcast · Noach · Hachayol #586`. */
  context: string;
}

const FEATURES = featuresJson as Record<string, SichaFeature[]>;
const BUILT_IN = new Set(Object.values(FEATURES).flatMap((list) => list.map((feature) => feature.id)));

/** Built-in feature pages that have this sicha (see scripts/genPageMeta.mjs). */
export function featuresOfSicha(sichaPageId: string): SichaFeature[] {
  return FEATURES[sichaPageId] ?? [];
}

/** Pages the sichos sheet already lists for this sicha whose Hachayol is only on the site once the admin adds it. */
export function laterFeatureIds(sichaPageId: string): string[] {
  return Object.keys(FEATURE_SICHOS.pages).filter(
    (id) => !BUILT_IN.has(id) && FEATURE_SICHOS.pages[id].some((pair) => pair.pageId === sichaPageId && !pair.missing),
  );
}

/** A feature page's title and context from its own HTML, or null when it has no title. */
export function featureFromPage(id: string, page: ParentNode): SichaFeature | null {
  const text = (selector: string) => (page.querySelector(selector)?.textContent ?? '').trim();
  const title = text('h1');
  if (!title) return null;
  const issue = /^i(\d+)/.exec(id)?.[1];
  const context = [text('.ribbon'), text('.chip'), issue ? `Hachayol #${issue}` : ''].filter(Boolean).join(' · ');
  return { id, title, context };
}
