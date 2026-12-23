import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { phpUrl } from '@/lib/phpUrl';
import { setWatermarkText } from '@/lib/pdfViewer';
import type { TzhUser } from '@/types';

const UserContext = createContext<TzhUser | null>(null);

export function useTzhUser() {
  return useContext(UserContext);
}

/**
 * Ports the inline <script> that used to sit at the very top of <head> in the
 * legacy monolith: gate the page behind checkAuth.php before rendering anything,
 * same as every other mobile/reg page in this app.
 */
export function AuthGate({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<TzhUser | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    fetch(phpUrl('checkAuth.php'), { credentials: 'include' })
      .then((response) => {
        if (!response.ok) throw new Error(`HTTP error! Status: ${response.status}`);
        return response.json();
      })
      .then((data: TzhUser) => {
        if (data.success) {
          setWatermarkText(data.email);   // View PDF watermark (falls back to "Tzivos Hashem")
          setUser(data);
        } else {
          // Signed-out visitors can still read the Rally of the Week and the rallies list.
          setWatermarkText('');
          setUser(null);
        }
        setReady(true);
      })
      .catch(() => {
        // In dev, a broken/absent checkAuth.php (no local PHP server) shouldn't
        // block the whole app behind a permanent blank screen — let the
        // developer in with a stand-in user instead of gating on auth.
        if (import.meta.env.DEV) {
          console.warn('checkAuth.php unreachable — skipping auth for local dev.');
          setUser({ success: true, name: 'Dev User', role: 'Headquarters', initials: 'DU' });
          setReady(true);
        } else {
          setWatermarkText('');
          setUser(null);
          setReady(true);
        }
      });
  }, []);

  if (!ready) return null;

  return <UserContext.Provider value={user}>{children}</UserContext.Provider>;
}
