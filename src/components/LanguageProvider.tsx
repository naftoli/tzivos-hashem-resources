import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { fetchLanguage, fetchLanguages } from '@/lib/siteApi';
import { hasFilledTranslations, lookupTranslation, type LanguageFile, type SiteLanguage } from '@/lib/languages';

const STORAGE_KEY = 'th-resources-language';

interface LanguageState {
  languages: SiteLanguage[];
  currentId: number | null;
  strings: Record<string, string>;
  files: LanguageFile[];
  choose: (id: number | null) => void;
  t: (english: string) => string;
}

const LanguageContext = createContext<LanguageState | null>(null);

export function useLanguage(): LanguageState {
  const value = useContext(LanguageContext);
  if (!value) {
    throw new Error('useLanguage must be used inside LanguageProvider');
  }
  return value;
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const [languages, setLanguages] = useState<SiteLanguage[]>([]);
  const [currentId, setCurrentId] = useState<number | null>(null);
  const [strings, setStrings] = useState<Record<string, string>>({});
  const [files, setFiles] = useState<LanguageFile[]>([]);

  useEffect(() => {
    let alive = true;
    fetchLanguages().then(async (list) => {
      if (!alive || !list) return;
      const ready: SiteLanguage[] = [];
      for (const language of list) {
        const pack = await fetchLanguage(language.id);
        if (!alive) return;
        if (pack && !hasFilledTranslations(pack.strings)) continue;
        ready.push(language);
      }
      setLanguages(ready);
      const saved = Number(localStorage.getItem(STORAGE_KEY) || '');
      if (ready.some((language) => language.id === saved)) setCurrentId(saved);
    });
    return () => {
      alive = false;
    };
  }, []);

  useEffect(() => {
    const language = languages.find((item) => item.id === currentId) ?? null;
    document.documentElement.dir = language?.rtl ? 'rtl' : 'ltr';
    if (!language) {
      setStrings({});
      setFiles([]);
      return;
    }
    let alive = true;
    fetchLanguage(language.id).then((pack) => {
      if (!alive || !pack) return;
      if (!hasFilledTranslations(pack.strings)) {
        setLanguages((current) => current.filter((item) => item.id !== language.id));
        setCurrentId(null);
        localStorage.removeItem(STORAGE_KEY);
        setStrings({});
        setFiles([]);
        document.documentElement.dir = 'ltr';
        return;
      }
      setStrings(pack.strings);
      setFiles(pack.files);
      document.documentElement.dir = pack.rtl ? 'rtl' : 'ltr';
    });
    return () => {
      alive = false;
    };
  }, [currentId, languages]);

  const value = useMemo<LanguageState>(() => {
    const choose = (id: number | null) => {
      setCurrentId(id);
      if (id == null) localStorage.removeItem(STORAGE_KEY);
      else localStorage.setItem(STORAGE_KEY, String(id));
    };
    return {
      languages,
      currentId,
      strings,
      files,
      choose,
      t: (english: string) => lookupTranslation(english, strings),
    };
  }, [languages, currentId, strings, files]);

  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>;
}
