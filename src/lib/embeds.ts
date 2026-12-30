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
