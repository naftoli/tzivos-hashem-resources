import { useEffect, useRef, useState } from 'react';
import { useLanguage } from '@/components/LanguageProvider';
import { phpUrl } from '@/lib/phpUrl';
import { openPdfViewer, pdfDownloadName } from '@/lib/pdfViewer';
import { rallyLinkParts, type RallyLinkKind } from '@/lib/rallies';
import { fetchRallyArticle } from '@/lib/siteApi';
import type { RallyItem, RallyLink } from '@/lib/siteApiParse';

interface Playing {
  key: string;
  url: string;
  label: string;
}

interface RallyLinksProps {
  rally: RallyItem;
  /** Large tiles for the Rally of the Week page, which shows the page count in its own header. */
  tiles?: boolean;
}

export function RallyLinks({ rally, tiles = false }: RallyLinksProps) {
  const { t } = useLanguage();
  const [playing, setPlaying] = useState<Playing | null>(null);
  const [article, setArticle] = useState<{ key: string; html: string } | null>(null);
  const playerRef = useRef<HTMLDivElement>(null);
  const articleRef = useRef<HTMLDivElement>(null);

  // The tiles fill the screen, so what they open below would otherwise start out of view.
  useEffect(() => {
    if (tiles && playing) playerRef.current?.scrollIntoView({ block: 'nearest' });
  }, [tiles, playing]);
  useEffect(() => {
    if (tiles && article) articleRef.current?.scrollIntoView({ block: 'nearest' });
  }, [tiles, article]);

  async function openArticle(link: RallyLink) {
    if (!link.article) return;
    if (article?.key === link.article) {
      setArticle(null);
      return;
    }
    const html = await fetchRallyArticle(link.article);
    if (html) setArticle({ key: link.article, html });
  }

  const face = (link: RallyLink) => (tiles ? <TileFace label={link.label} /> : link.label);

  return (
    <div className={tiles ? 'rally-media' : 'rally-sicha'}>
      {!tiles && rally.pages != null && <p className="pages">Pages: {rally.pages}</p>}
      <div className={tiles ? 'rally-tiles' : 'rally-links'}>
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
                {face(link)}
              </button>
            );
          }
          if (link.article) {
            return (
              <button key={link.label} type="button" aria-pressed={article?.key === link.article} onClick={() => void openArticle(link)}>
                {face(link)}
              </button>
            );
          }
          if (link.embed) {
            const key = `${rally.id}:${link.label}`;
            const open = playing?.key === key;
            return (
              <button
                key={link.label}
                type="button"
                aria-pressed={open}
                onClick={() => setPlaying(open ? null : { key, url: link.embed || '', label: link.label })}
              >
                {face(link)}
              </button>
            );
          }
          if (link.href) {
            return (
              <a key={link.label} href={link.href} target="_blank" rel="noopener noreferrer">
                {face(link)}
              </a>
            );
          }
          return <span key={link.label}>{face(link)}</span>;
        })}
      </div>
      <div ref={playerRef}>{playing && <RallyPlayer url={playing.url} label={playing.label} />}</div>
      <div ref={articleRef}>
        {article && <div className="rally-article" dangerouslySetInnerHTML={{ __html: article.html }} />}
      </div>
    </div>
  );
}

const TILE_ICON: Record<RallyLinkKind, string> = {
  text: 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5M9 13h6M9 17h6',
  audio: 'M4 15v-3a8 8 0 0 1 16 0v3M4 15a2 2 0 0 1 2-2h1v7H6a2 2 0 0 1-2-2zM20 15a2 2 0 0 0-2-2h-1v7h1a2 2 0 0 0 2-2z',
  video: 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM10 9v6l5-3z',
};

function TileFace({ label }: { label: string }) {
  const { kind, name, detail } = rallyLinkParts(label);
  return (
    <>
      <i className={`rally-tile-icon ${kind}`}>
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d={TILE_ICON[kind]} />
        </svg>
      </i>
      <b>
        <bdi>{name}</bdi>
        {detail && <small>{detail}</small>}
      </b>
    </>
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
