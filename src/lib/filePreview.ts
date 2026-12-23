import { previewRequest } from './filePreviewUrl';
import { pdfjsWasmUrl } from './pdfViewer';

/**
 * Draw page 1 of a PDF onto resource cards that have no picture yet.
 * Hachayol cards already carry a page picture (`cardimg` + `data-img`); uploaded
 * PDFs and other files without a stored thumbnail use `data-pdf-preview`.
 * Cards saved before previews existed get a preview tag here as well.
 */
export async function hydrateFilePreviews(root: ParentNode): Promise<void> {
  ensureCardPreviews(root);
  const images = Array.from(root.querySelectorAll<HTMLImageElement>('img.cardimg[data-pdf-preview]'));
  if (!images.length) return;

  let pdfjs: typeof import('pdfjs-dist') | null = null;
  for (const img of images) {
    if (img.getAttribute('src')) continue;
    const href = img.getAttribute('data-pdf-preview');
    if (!href) continue;
    try {
      if (!pdfjs) {
        pdfjs = await import('pdfjs-dist');
        const PdfWorker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?worker')).default;
        if (!pdfjs.GlobalWorkerOptions.workerPort) pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker();
      }
      const data = await loadPdfBytes(href);
      if (!data) continue;
      const task = pdfjs.getDocument({ data, wasmUrl: await pdfjsWasmUrl() });
      const doc = await task.promise;
      const page = await doc.getPage(1);
      const viewport = page.getViewport({ scale: 1 });
      const scale = 360 / viewport.width;
      const view = page.getViewport({ scale });
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(view.width));
      canvas.height = Math.max(1, Math.round(view.height));
      const ctx = canvas.getContext('2d');
      if (!ctx) continue;
      await page.render({ canvas, viewport: view }).promise;
      img.src = canvas.toDataURL('image/jpeg', 0.72);
      void task.destroy();
    } catch {
      // Leave the card without a picture when the file cannot be read.
    }
  }
}

/** Cards stored without `img.cardimg` still get a preview slot from their file link. */
export function ensureCardPreviews(root: ParentNode): void {
  root.querySelectorAll<HTMLAnchorElement>('a.boxfile[href], a.file-card[href]').forEach((card) => {
    if (card.querySelector('img.cardimg')) return;
    const href = card.getAttribute('href');
    if (!href) return;
    const img = document.createElement('img');
    img.alt = '';
    img.loading = 'lazy';
    if (/\.(jpe?g|png|gif|webp)(\?|$)/i.test(href)) {
      img.className = 'cardimg zoom';
      img.src = href;
    } else {
      img.className = 'cardimg';
      img.setAttribute('data-pdf-preview', href);
    }
    card.insertBefore(img, card.firstChild);
  });
}

export { previewRequest } from './filePreviewUrl';

async function loadPdfBytes(href: string): Promise<Uint8Array | null> {
  const first = previewRequest(href);
  const data = await fetchPdf(first.url, first.headers);
  if (data) return data;
  if (first.url !== href) {
    return fetchPdf(href, {});
  }
  return null;
}

async function fetchPdf(url: string, headers: Record<string, string>): Promise<Uint8Array | null> {
  const response = await fetch(url, { credentials: 'include', cache: 'no-store', headers });
  if (!response.ok) return null;
  const type = response.headers.get('content-type') || '';
  if (type.includes('application/json') || type.includes('text/html')) return null;
  const buf = await response.arrayBuffer();
  return new Uint8Array(buf);
}
