import { previewRequest } from './filePreviewUrl';
import { pdfjsWasmUrl } from './pdfViewer';

/** PDFs drawn at the same time. A page can hold dozens, and each one is a whole file to download. */
const AT_ONCE = 2;

/**
 * Draw page 1 of a PDF onto resource cards that have no picture yet.
 * Hachayol cards already carry a page picture (`cardimg` + `data-img`); uploaded
 * PDFs use `data-pdf-preview`. Cards saved before previews existed get a preview tag here as well.
 * A PDF is only asked for when its card is near the screen. A picture that cannot be
 * shown becomes a tile with the file type, so a card never has a blank slot.
 */
export function hydrateFilePreviews(root: ParentNode): () => void {
  ensureCardPreviews(root);
  root.querySelectorAll<HTMLImageElement>('img.cardimg').forEach((img) => {
    img.addEventListener('error', () => showFileTile(img), { once: true });
    if (!img.getAttribute('src') && !img.hasAttribute('data-pdf-preview')) showFileTile(img);
  });
  const waiting = Array.from(root.querySelectorAll<HTMLImageElement>('img.cardimg[data-pdf-preview]')).filter(
    (img) => !img.getAttribute('src'),
  );
  if (!waiting.length) return () => {};

  const queue: HTMLImageElement[] = [];
  let running = 0;
  let stopped = false;
  const next = (): void => {
    while (!stopped && running < AT_ONCE && queue.length) {
      const img = queue.shift() as HTMLImageElement;
      running++;
      void drawPreview(img, () => stopped).finally(() => {
        running--;
        next();
      });
    }
  };
  if (typeof IntersectionObserver === 'undefined') {
    queue.push(...waiting);
    next();
    return () => {
      stopped = true;
    };
  }
  const near = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        near.unobserve(entry.target);
        queue.push(entry.target as HTMLImageElement);
      }
      next();
    },
    { rootMargin: '400px' },
  );
  waiting.forEach((img) => near.observe(img));
  return () => {
    stopped = true;
    near.disconnect();
  };
}

async function drawPreview(img: HTMLImageElement, stopped: () => boolean): Promise<void> {
  try {
    const data = await fetchPdf(img.getAttribute('data-pdf-preview') ?? '');
    if (stopped()) return;
    if (!data) throw new Error('No PDF');
    const pdfjs = await loadPdfjs();
    const task = pdfjs.getDocument({ data, wasmUrl: await pdfjsWasmUrl() });
    try {
      const page = await (await task.promise).getPage(1);
      const view = page.getViewport({ scale: 360 / page.getViewport({ scale: 1 }).width });
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(view.width));
      canvas.height = Math.max(1, Math.round(view.height));
      await page.render({ canvas, viewport: view }).promise;
      img.src = canvas.toDataURL('image/jpeg', 0.72);
    } finally {
      void task.destroy();
    }
  } catch {
    if (!stopped()) showFileTile(img);
  }
}

async function loadPdfjs(): Promise<typeof import('pdfjs-dist')> {
  const pdfjs = await import('pdfjs-dist');
  if (!pdfjs.GlobalWorkerOptions.workerPort) {
    const PdfWorker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?worker')).default;
    if (!pdfjs.GlobalWorkerOptions.workerPort) pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker();
  }
  return pdfjs;
}

/** The same tile the admin sends for files with nothing to draw (Word, audio, ...). */
function showFileTile(img: HTMLImageElement): void {
  const tile = document.createElement('span');
  tile.className = 'cardimg filetile';
  tile.setAttribute('aria-hidden', 'true');
  tile.textContent = img.hasAttribute('data-pdf-preview') ? 'PDF' : 'File';
  img.replaceWith(tile);
}

/** Cards stored without a preview still get a preview slot from their file link. */
export function ensureCardPreviews(root: ParentNode): void {
  root.querySelectorAll<HTMLAnchorElement>('a.boxfile[href], a.file-card[href]').forEach((card) => {
    if (card.querySelector('.cardimg')) return;
    const href = card.getAttribute('href');
    if (!href) return;
    const img = document.createElement('img');
    img.alt = '';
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

async function fetchPdf(href: string): Promise<Uint8Array | null> {
  const { url, headers } = previewRequest(href);
  const response = await fetch(url, { credentials: 'include', cache: 'no-store', headers });
  if (!response.ok) return null;
  const type = response.headers.get('content-type') || '';
  if (type.includes('application/json') || type.includes('text/html')) return null;
  return new Uint8Array(await response.arrayBuffer());
}
