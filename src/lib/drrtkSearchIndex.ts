import indexUrl from '@/data/drrtkSearchIndex.json?url';
import { readPassages, type DrrtkIndexFile, type Passage } from '@/lib/drrtkSearch';

const CHUNK = 800;

let loading: Promise<Passage[]> | null = null;

async function fetchPassages(): Promise<Passage[]> {
  const response = await fetch(indexUrl);
  if (!response.ok) throw new Error(`Search index: ${response.status}`);
  const index = (await response.json()) as DrrtkIndexFile;
  const passages: Passage[] = [];
  // In steps, so typing and scrolling stay smooth on a slow phone.
  for (let from = 0; from < index.passages.length; from += CHUNK) {
    passages.push(...readPassages(index, from, from + CHUNK));
    await new Promise((resolve) => setTimeout(resolve, 0));
  }
  return passages;
}

/** All the passages, downloaded once per visit. A failed download can be tried again. */
export function loadPassages(): Promise<Passage[]> {
  loading ??= fetchPassages().catch((error: unknown) => {
    loading = null;
    throw error;
  });
  return loading;
}
