/**
 * Sichos PDFs live in `public/sichos/`.
 * Vite dev serves that folder at `/sichos/`.
 * A production build served from localhost (`vite preview`) keeps them under the
 * Vite base (`/resources/site/dist/sichos/`).
 * mashpia.com serves the same files at `/resources/site/public/sichos/`.
 */

function viteEnv(): { baseUrl: string; dev: boolean } {
  const env = (import.meta as ImportMeta & { env?: { BASE_URL?: string; DEV?: boolean } }).env;
  return {
    baseUrl: env?.BASE_URL ?? '/',
    dev: env?.DEV ?? false,
  };
}

function decodeHref(href: string): string {
  try {
    return decodeURIComponent(href);
  } catch {
    return href;
  }
}

/** Older page HTML used `DRRTK vol. 5, p. 195-196.pdf`; Dropbox files use `DRRTK vol 5 - p 195-196.pdf`. */
export function dropboxSichaName(fileName: string): string {
  return fileName
    .replace(/^DRRTK vol\.\s*(\d+),\s*p\.\s*/i, 'DRRTK vol $1 - p ')
    .replace(/^DRRTK vol\s+(\d+)\s+p\s+/i, 'DRRTK vol $1 - p ');
}

/** A page that links the wrong pages of the right volume. The sichos sheet lists Vayigash as p. 827-830. */
const CORRECTED_FILES: Record<string, string> = {
  'Likkutei Sichos vol. 3, p. 823-827.pdf': 'Likkutei Sichos vol. 3, p. 827-830.pdf',
};

export function sichosFileNameFromHref(href: string): string {
  const decoded = decodeHref(String(href || '').replace(/%2C/gi, ','));
  const slash = decoded.lastIndexOf('/');
  const name = slash >= 0 ? decoded.slice(slash + 1) : decoded;
  const file = dropboxSichaName(name.split('?')[0].split('#')[0]);
  return CORRECTED_FILES[file] ?? file;
}

export function encodeSichaFileName(fileName: string): string {
  return encodeURI(fileName).replace(/%2C/gi, ',');
}

interface PdfBaseOptions {
  baseUrl?: string;
  dev?: boolean;
  hostname?: string;
}

/** Where the site serves one folder of `public/`. */
function publicFolderBase(folder: string, options: PdfBaseOptions): string {
  const env = viteEnv();
  const dev = options.dev ?? env.dev;
  const baseUrl = options.baseUrl ?? env.baseUrl;
  const hostname = options.hostname ?? (typeof location !== 'undefined' ? location.hostname : '');
  if (dev) return `/${folder}/`;
  const local = hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '';
  if (local) {
    const base = baseUrl.endsWith('/') ? baseUrl : `${baseUrl}/`;
    return `${base}${folder}/`;
  }
  return `/resources/site/public/${folder}/`;
}

export function sichosPdfBase(options: PdfBaseOptions = {}): string {
  return publicFolderBase('sichos', options);
}

/**
 * A rally's English PDF, from its article key (`sie-2518358`). The files are in
 * `public/rally-english/`, made by `scripts/buildRallyEnglishPdfs.mjs`.
 */
export function rallyEnglishPdfHref(article: string, options: PdfBaseOptions = {}): string {
  return `${publicFolderBase('rally-english', options)}${encodeURIComponent(article)}.pdf`;
}

/** Absolute URL for a sichos PDF, from a file name or any existing sichos href. */
export function sichosPdfHref(fileOrHref: string, base = sichosPdfBase()): string {
  const name = sichosFileNameFromHref(fileOrHref);
  if (!name) return '';
  const prefix = base.endsWith('/') ? base : `${base}/`;
  return prefix + encodeSichaFileName(name);
}

export function isChildrenSichaFile(fileName: string): boolean {
  return /^(DRRTK|TRSTC)\b/i.test(fileName);
}
