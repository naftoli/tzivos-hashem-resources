import { useEffect, useState } from 'react';
import { isStaffPage } from '@/data/pageMeta';
import { loadPageHtml, markPageOn, peekPageHtml } from '@/data/pageBodies';
import { fetchRemotePageHtml } from '@/lib/siteApi';

/**
 * The page HTML to show. A branch that is already loaded is used at once.
 * The admin's copy replaces it when the admin answers. A Library page has no
 * built-in HTML, so it stays empty until the admin answers.
 */
export function usePageHtml(pageId: string): string | null {
  const [html, setHtml] = useState<string | null>(() => peekPageHtml(pageId));

  useEffect(() => {
    let alive = true;
    let fromAdmin = false;
    const ready = peekPageHtml(pageId);
    if (ready != null) {
      setHtml(ready);
    } else {
      setHtml(null);
      loadPageHtml(pageId).then((h) => {
        if (!alive || fromAdmin) return;
        if (h != null) setHtml(h);
        else if (!isStaffPage(pageId)) setHtml('');
      });
    }
    fetchRemotePageHtml(pageId).then((remote) => {
      if (!alive) return;
      if (remote != null) {
        fromAdmin = true;
        setHtml(markPageOn(remote));
        return;
      }
      if (isStaffPage(pageId) && peekPageHtml(pageId) == null) setHtml('');
    });
    return () => {
      alive = false;
    };
  }, [pageId]);

  return html;
}
