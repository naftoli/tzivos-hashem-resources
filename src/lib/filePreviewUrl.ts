/** How the site asks for PDF bytes so a preview can be drawn. */
export function previewRequest(href: string): { url: string; headers: Record<string, string> } {
  try {
    const url = new URL(href, 'https://mashpia.com/resources/site/dist/');
    if (url.pathname.endsWith('siteApi.php')) {
      if (url.searchParams.has('file')) url.searchParams.set('view', '1');
      // The admin does not count a picture on a card as somebody opening the file.
      url.searchParams.set('preview', '1');
      return { url: url.pathname + url.search, headers: { 'X-Resources-View': '1' } };
    }
  } catch {
    return { url: href, headers: {} };
  }
  // A Hachayol magazine has its own who-can-see setting, so siteApi.php is asked. It answers only for those.
  if (/^pdfs\/[^?#]+\.pdf$/i.test(href)) {
    return { url: `/resources/siteApi.php?pdf=${encodeURIComponent(href)}&preview=1`, headers: { 'X-Resources-View': '1' } };
  }

  return { url: href, headers: {} };
}
