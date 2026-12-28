import { useEffect, useState } from 'react';
import { useTzhUser } from '@/components/AuthGate';
import { canMarkRalliesLearnt } from '@/lib/rallies';
import { fetchRallies, setRallyLearnt } from '@/lib/siteApi';
import { rallyStatus, type RallyItem, type RallyProgress } from '@/lib/siteApiParse';

/** The rally list and this person's learnt checks, shared by the Rallies page and the Rally of the Week page. */
export function useRallies() {
  const canMark = canMarkRalliesLearnt(Boolean(useTzhUser()));
  /** null while loading; empty when there are none or the admin can't be reached. */
  const [rallies, setRallies] = useState<RallyItem[] | null>(null);
  const [progress, setProgress] = useState<RallyProgress | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  useEffect(() => {
    let alive = true;
    fetchRallies().then((list) => {
      if (!alive) return;
      setRallies(list?.rallies ?? []);
      setProgress(list?.progress ?? null);
    });
    return () => {
      alive = false;
    };
  }, []);

  async function toggle(rally: RallyItem) {
    if (!canMark) return;
    const next = !rally.learnt;
    setBusyId(rally.id);
    setRallies((rows) => rows?.map((row) => (row.id === rally.id ? withLearnt(row, next) : row)) ?? rows);
    const ok = await setRallyLearnt(rally.id, next);
    if (!ok) {
      setRallies((rows) => rows?.map((row) => (row.id === rally.id ? rally : row)) ?? rows);
    } else {
      const list = await fetchRallies();
      if (list) {
        setRallies(list.rallies);
        setProgress(list.progress);
      }
    }
    setBusyId(null);
  }

  return { rallies, progress, busyId, canMark, toggle };
}

function withLearnt(rally: RallyItem, learnt: boolean): RallyItem {
  return { ...rally, learnt, status: rallyStatus({ ...rally, learnt }) };
}
