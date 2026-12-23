/** How the site asks for PDF bytes so a preview can be drawn. */
export function previewRequest(href: string): { url: string; headers: Record<string, string> } {
  const headers: Record<string, string> = {};
  try {
    const url = new URL(href, 'https://mashpia.com/resources/site/dist/');
    if (url.pathname.endsWith('siteApi.php') && url.searchParams.has('file')) {
      url.searchParams.set('view', '1');
      headers['X-Resources-View'] = '1';
      return { url: url.pathname + url.search, headers };
    }
    if (url.pathname.endsWith('siteApi.php') && (url.searchParams.has('pdf') || url.searchParams.has('rallyfile'))) {
      headers['X-Resources-View'] = '1';
      return { url: href, headers };
    }
  } catch {
    // Fall through to a site PDF path or the original address.
  }
  if (/\.pdf($|[?#])/i.test(href) && !/^[a-z][a-z0-9+.-]*:/i.test(href) && !href.startsWith('/')) {
    headers['X-Resources-View'] = '1';
    return { url: `/resources/siteApi.php?pdf=${encodeURIComponent(href)}`, headers };
  }
  if (href.includes('siteApi.php') && (href.includes('file=') || href.includes('pdf=') || href.includes('rallyfile='))) {
    headers['X-Resources-View'] = '1';
    const joined = href.includes('file=') && !/[?&]view=1(?:&|$)/.test(href)
      ? href + (href.includes('?') ? '&' : '?') + 'view=1'
      : href;
    return { url: joined, headers };
  }

  return { url: href, headers };
}
