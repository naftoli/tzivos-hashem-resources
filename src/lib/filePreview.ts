import { pdfjsWasmUrl } from '@/lib/pdfViewer';

/**
 * Draw page 1 of a PDF onto resource cards that have no picture yet.
 * Hachayol cards already carry a page picture (`cardimg` + `data-img`); uploaded
 * PDFs and other files without a stored thumbnail use `data-pdf-preview`.
 */
export async function hydrateFilePreviews(root: ParentNode): Promise<void> {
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

async function loadPdfBytes(href: string): Promise<Uint8Array | null> {
  const response = await fetch(href, { credentials: 'include' });
  if (!response.ok) return null;
  const buf = await response.arrayBuffer();
  return new Uint8Array(buf);
}
