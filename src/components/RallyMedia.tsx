import { useEffect, useRef, useState } from 'react';
import { useLanguage } from '@/components/LanguageProvider';
import { phpUrl } from '@/lib/phpUrl';
import { openPdfViewer, pdfDownloadName } from '@/lib/pdfViewer';
import { fetchRallyArticle } from '@/lib/siteApi';
import type { RallyItem, RallyLink } from '@/lib/siteApiParse';

interface Playing {
  key: string;
  url: string;
  label: string;
}

export function RallyLinks({ rally }: { rally: RallyItem }) {
  const { t } = useLanguage();
  const [playing, setPlaying] = useState<Playing | null>(null);
  const [article, setArticle] = useState<{ key: string; html: string } | null>(null);

  async function openArticle(link: RallyLink) {
    if (!link.article) return;
    if (article?.key === link.article) {
      setArticle(null);
      return;
    }
    const html = await fetchRallyArticle(link.article);
    if (html) setArticle({ key: link.article, html });
  }

  return (
    <div className="rally-sicha">
      {rally.pages != null && <p className="pages">Pages: {rally.pages}</p>}
      <div className="rally-links">
        {rally.links.map((link) => {
          if (link.file) {
            return (
              <button
                key={link.label}
                type="button"
                onClick={() =>
                  void openPdfViewer(`${phpUrl('siteApi.php')}?rallyfile=${link.file}`, rally.title, {
                    fileName: pdfDownloadName(rally.title, link.label),
                    t,
                  })
                }
              >
                {link.label}
              </button>
            );
          }
          if (link.article) {
            return (
              <button key={link.label} type="button" aria-pressed={article?.key === link.article} onClick={() => void openArticle(link)}>
                {link.label}
              </button>
            );
          }
          if (link.embed) {
            const key = `${rally.id}:${link.label}`;
            return (
              <button
                key={link.label}
                type="button"
                aria-pressed={playing?.key === key}
                onClick={() => setPlaying({ key, url: link.embed || '', label: link.label })}
              >
                {link.label}
              </button>
            );
          }
          if (link.href) {
            return (
              <a key={link.label} href={link.href} target="_blank" rel="noopener noreferrer">
                {link.label}
              </a>
            );
          }
          return <span key={link.label}>{link.label}</span>;
        })}
      </div>
      {playing && <RallyPlayer url={playing.url} label={playing.label} />}
      {article && <div className="rally-article" dangerouslySetInnerHTML={{ __html: article.html }} />}
    </div>
  );
}

function isStream(url: string): boolean {
  return /\.m3u8(?:$|\?)/i.test(url);
}

function RallyPlayer({ url, label }: { url: string; label: string }) {
  const videoRef = useRef<HTMLVideoElement>(null);

  useEffect(() => {
    const video = videoRef.current;
    if (!video || !isStream(url)) return;
    let dead = false;
    let player: { destroy: () => void } | null = null;
    void import('hls.js').then(({ default: Hls }) => {
      const media = videoRef.current;
      if (dead || !media) return;
      if (!Hls.isSupported()) {
        if (media.canPlayType('application/vnd.apple.mpegurl')) {
          media.src = url;
          void media.play().catch(() => {});
        }
        return;
      }
      const next = new Hls({ testBandwidth: false, abrEwmaDefaultEstimate: 1_000_000 });
      next.loadSource(url);
      next.attachMedia(media);
      next.on(Hls.Events.MANIFEST_PARSED, () => {
        let best = 0;
        next.levels.forEach((level, index) => {
          if (level.bitrate >= next.levels[best].bitrate) best = index;
        });
        next.currentLevel = best;
        void videoRef.current?.play().catch(() => {});
      });
      player = next;
      if (dead) next.destroy();
    });
    return () => {
      dead = true;
      player?.destroy();
    };
  }, [url]);

  if (!isStream(url)) {
    return <iframe className="rally-frame" src={url} title={label} allow="autoplay; encrypted-media" />;
  }
  return (
    <video
      ref={videoRef}
      className="rally-frame"
      controls
      controlsList="nodownload"
      playsInline
      title={label}
    />
  );
}
