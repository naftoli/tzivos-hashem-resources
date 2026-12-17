import { useEffect, useMemo, useRef, useState } from 'react';
import { buildSearchIndex, norm, searchSite, type SearchEntry, type SearchResult } from '@/lib/search';
import { fetchRemoteSearch } from '@/lib/siteApi';
import { useEscapeToClose } from '@/lib/useEscapeToClose';
import SIDX from '@/data/static/SIDX.json';

/**
 * The header search box. The admin list (pages and files this person may open)
 * replaces the built-in page list when it answers. A short query closes the panel.
 */
export function useSiteSearch() {
  const searchIndex = useMemo(() => buildSearchIndex(SIDX), []);
  const [query, setQuery] = useState('');
  const [open, setOpen] = useState(false);
  const searchRef = useRef<HTMLDivElement>(null);
  const localResults: SearchResult[] = useMemo(() => searchSite(query, searchIndex), [query, searchIndex]);
  const [remoteResults, setRemoteResults] = useState<SearchEntry[] | null>(null);

  useEffect(() => {
    if (norm(query).length < 2) {
      setRemoteResults(null);
      return;
    }
    setRemoteResults(null);
    let alive = true;
    const timer = setTimeout(() => {
      fetchRemoteSearch(query).then((hits) => {
        if (alive) setRemoteResults(hits);
      });
    }, 200);
    return () => {
      alive = false;
      clearTimeout(timer);
    };
  }, [query]);

  useEffect(() => {
    setOpen(norm(query).length >= 2);
  }, [query]);

  useEscapeToClose(open, () => setOpen(false));

  useEffect(() => {
    if (!open) return;
    function onDocClick(e: MouseEvent) {
      if (searchRef.current && !searchRef.current.contains(e.target as Node)) setOpen(false);
    }
    document.addEventListener('click', onDocClick);
    return () => document.removeEventListener('click', onDocClick);
  }, [open]);

  const results: SearchResult[] = remoteResults
    ? remoteResults.map((entry) => ({ score: 0, entry }))
    : localResults;

  return { query, setQuery, open, setOpen, searchRef, results };
}
