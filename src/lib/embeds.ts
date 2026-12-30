/**
 * A browser lets a player from another site (JEM, YouTube) go full screen only when
 * the page around it says so. Without this its full screen button does nothing, and
 * the player shows no error. `allowFullScreen` is for browsers that do not read
 * `fullscreen` in `allow`.
 */
export const PLAYER_FRAME = {
  allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen',
  allowFullScreen: true,
} as const;

/** The same permission for players inside stored page HTML and news posts. */
export function allowFrameFullscreen(html: string): string {
  if (!/<iframe\b/i.test(html)) return html;
  // A separate document, so nothing in the HTML starts to load before it is on the page.
  const box = new DOMParser().parseFromString(`<!doctype html><html><body>${html}</body></html>`, 'text/html').body;
  box.querySelectorAll('iframe').forEach((frame) => {
    const allow = (frame.getAttribute('allow') ?? '').trim().replace(/;$/, '');
    if (!/\bfullscreen\b/i.test(allow)) frame.setAttribute('allow', allow ? `${allow}; fullscreen` : 'fullscreen');
    frame.setAttribute('allowfullscreen', '');
  });
  return box.innerHTML;
}

export function isJemPlayer(url: string): boolean {
  return /^https:\/\/videos\.jem\.tv\//i.test(url);
}

/**
 * JEM's page has its own header above a 16:9 video, so a 16:9 frame cuts off the
 * control bar with the full screen button. This is the room, in pixels, the frame
 * needs besides the video. JEM goes by the browser's name: a computer, and an iPad
 * that calls itself a Mac, also get a "Sign in" bar above the video.
 */
export function jemFrameRoom(userAgent: string): number {
  return /Android|iPhone|iPad|iPod/i.test(userAgent) ? 120 : 236;
}
