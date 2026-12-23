import featureJson from '../data/featureSichos.json' with { type: 'json' };

export interface FeatureSichaPair {
  yid: string;
  eid: string;
  yFile: string;
  eFile: string;
  yHref: string;
  eHref: string;
  yVolume: string;
  eVolume: string;
  pageId: string;
  missingEnglishPdf?: boolean;
  missing?: boolean;
}

export interface FeatureSichosMap {
  pages: Record<string, FeatureSichaPair[]>;
  mappings: Array<{
    feature: string;
    spread: string;
    fileName: string;
    cell: string;
    pageId: string | null;
    sichos: FeatureSichaPair[];
  }>;
  skipped: Array<{ feature: string; spread: string; fileName: string; cell: string; reason: string }>;
  unmatched: Array<{ feature: string; spread: string; fileName: string; cell: string }>;
}

export const FEATURE_SICHOS = featureJson as FeatureSichosMap;

export function featureSichosFor(pageId: string): FeatureSichaPair[] {
  return FEATURE_SICHOS.pages[pageId] ?? [];
}
