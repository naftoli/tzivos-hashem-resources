/**
 * The site's own PDF reader for "View PDF" (the Hachayol bar) and a rally sicha.
 * It draws each page as a picture. The pages on screen are watermarked with the
 * signed-in person's email. Right-click, Ctrl+S, Ctrl+P and printing stay blocked.
 * The file comes from siteApi.php only when asked with X-Resources-View: 1
 * (a plain link or the address bar can't send that).
 *
 * Hachayol "Download PDF" stays a link outside this reader. The admin only puts
 * it in for levels allowed to download, and that file is the original PDF.
 * A rally sicha passes `fileName`: Download and Share with WhatsApp then hand
 * over that same original file. The watermark stays on the pages shown here.
 */

let open: HTMLDivElement | null = null;

/** The watermark: the signed-in person's email (set by AuthGate from checkAuth.php). Empty when nobody is signed in. */
let mark = 'Tzivos Hashem';
export function setWatermarkText(text: unknown): void {
  mark = typeof text === 'string' ? text.trim() : '';
}

export interface PdfViewerOptions {
  /** Rally sicha only: original-file name for Download and Share with WhatsApp. */
  fileName?: string;
  /** Translates those two labels the way the page lightbox translates its share button. */
  t?: (english: string) => string;
}

/** A download name. Slashes and other file-name marks become spaces. */
export function pdfDownloadName(title: string, label = ''): string {
  const parts = [title, label]
    .map((part) => part.replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim())
    .filter(Boolean);
  const base = parts.join(' — ') || 'sicha';
  return /\.pdf$/i.test(base) ? base : `${base}.pdf`;
}

/** Same mark the full-screen page viewer uses for Share with WhatsApp. */
const WHATSAPP_ICON =
  'M17.5 14.4c-.3-.15-1.7-.85-2-.95-.26-.1-.45-.15-.64.15-.19.28-.73.94-.9 1.13-.16.19-.33.21-.61.07-.3-.15-1.24-.46-2.36-1.46-.87-.78-1.46-1.73-1.63-2.02-.17-.29-.02-.44.13-.59.13-.13.29-.33.44-.5.15-.17.19-.29.29-.48.1-.19.05-.36-.02-.5-.08-.15-.64-1.55-.88-2.12-.23-.56-.47-.48-.64-.49h-.55c-.19 0-.5.07-.76.36-.26.28-1 .98-1 2.38s1.02 2.76 1.17 2.95c.15.19 2.02 3.08 4.9 4.32.68.29 1.22.47 1.63.6.69.22 1.31.19 1.81.11.55-.08 1.7-.69 1.94-1.36.24-.67.24-1.24.17-1.36-.07-.12-.26-.19-.55-.34zM12.05 21.5h-.01a9.44 9.44 0 0 1-4.8-1.32l-.34-.2-3.57.93.96-3.48-.22-.36a9.42 9.42 0 0 1-1.44-5.02c0-5.2 4.24-9.44 9.46-9.44 2.53 0 4.9.99 6.68 2.78a9.37 9.37 0 0 1 2.77 6.68c0 5.2-4.24 9.44-9.46 9.44zm8.05-17.49A11.36 11.36 0 0 0 12.05.5C5.8.5.72 5.58.72 11.82c0 2.08.55 4.11 1.58 5.9L.62 23.5l5.92-1.55a11.33 11.33 0 0 0 5.5 1.4h.01c6.24 0 11.32-5.08 11.32-11.32 0-3.03-1.18-5.87-3.32-8.02z';

/** Reader chrome. File actions are the rally sicha only; Hachayol View PDF stays Close. */
export function pdfViewerTopHtml(withFileActions: boolean): string {
  const fileActions = withFileActions
    ? '<button type="button" class="pdfv-dl"><span class="pdfv-dl-i" aria-hidden="true">&#11015;</span><span class="pdfv-dl-t"></span></button>' +
      `<button type="button" class="pdfv-wa"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="${WHATSAPP_ICON}"/></svg><span class="pdfv-wa-t"></span></button>`
    : '';
  return (
    '<div class="pdfv-top"><span class="pdfv-t"></span><div class="pdfv-acts">' +
    fileActions +
    '<button type="button" class="pdfv-x">Close</button></div></div>' +
    '<div class="pdfv-pages"><p class="pdfv-msg" role="status">Loading…</p></div>' +
    '<div class="pdfv-toast" role="status"></div>'
  );
}

function englishOrTranslated(options: PdfViewerOptions | undefined, english: string): string {
  return options?.t ? options.t(english) : english;
}

/**
 * Folders that can hold pdf.js JBIG2/JPEG2000 decoder files.
 * Production copies them next to the hashed build (`assets/build/pdfjs`) and
 * also under `pdfjs/` from `public/`. Dev serves `public/pdfjs` at `/pdfjs/`.
 */
export function pdfjsWasmCandidates(baseUrl = import.meta.env.BASE_URL): string[] {
  const base = baseUrl.endsWith('/') ? baseUrl : `${baseUrl}/`;
  return [`${base}assets/build/pdfjs/`, `${base}pdfjs/`];
}

/** True when the bytes are a WebAssembly module (`\\0asm`), not an HTML fallback page. */
export function isPdfjsWasm(bytes: Uint8Array): boolean {
  return bytes.length >= 4 && bytes[0] === 0x00 && bytes[1] === 0x61 && bytes[2] === 0x73 && bytes[3] === 0x6d;
}

/** The first decoder folder the site actually serves. */
export async function pdfjsWasmUrl(baseUrl = import.meta.env.BASE_URL): Promise<string> {
  const candidates = pdfjsWasmCandidates(baseUrl);
  for (const root of candidates) {
    try {
      const res = await fetch(`${root}jbig2.wasm`, { cache: 'force-cache' });
      if (!res.ok) continue;
      const bytes = new Uint8Array(await res.arrayBuffer());
      if (isPdfjsWasm(bytes)) return root;
    } catch {
      // try the next folder
    }
  }
  return candidates[candidates.length - 1];
}

/** The original PDF, not the watermarked page picture. */
function savePdf(bytes: Uint8Array, name: string): void {
  const blob = new Blob([bytes.slice()], { type: 'application/pdf' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  setTimeout(() => {
    URL.revokeObjectURL(url);
    a.remove();
  }, 1500);
}

/**
 * Same steps as the page lightbox's Share with WhatsApp, for one PDF file:
 * the device share sheet when it can take the file, otherwise WhatsApp Web
 * plus the file saved so it can be dragged into the chat.
 */
async function sharePdf(bytes: Uint8Array, name: string, title: string, toast: (msg: string) => void): Promise<void> {
  const file = new File([bytes.slice()], name, { type: 'application/pdf' });
  if (navigator.share) {
    try {
      await navigator.share({ files: [file], title: title || name });
      return;
    } catch (e) {
      if (e instanceof Error && e.name === 'AbortError') return;
    }
  }
  window.open('https://web.whatsapp.com/', '_blank', 'noopener');
  savePdf(bytes, name);
  toast('PDF saved to your downloads — drag it into your WhatsApp chat.');
}

function showToast(root: HTMLElement, msg: string): void {
  const toast = root.querySelector('.pdfv-toast');
  if (!toast) return;
  toast.textContent = msg;
  toast.classList.add('show');
  window.setTimeout(() => toast.classList.remove('show'), 6000);
}

/** Faint diagonal repeated text, drawn onto the page picture itself */
function bakeWatermark(canvas: HTMLCanvasElement): void {
  if (mark === '') return;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  const size = Math.max(14, Math.round(canvas.width / 28));
  ctx.save();
  ctx.font = `600 ${size}px system-ui, Arial, sans-serif`;
  ctx.fillStyle = 'rgba(20, 30, 60, 0.13)';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.translate(canvas.width / 2, canvas.height / 2);
  ctx.rotate(-Math.PI / 6);
  const stepX = ctx.measureText(mark).width + size * 3;
  const stepY = size * 5;
  const reach = Math.hypot(canvas.width, canvas.height);
  for (let y = -reach; y <= reach; y += stepY) {
    const shift = (Math.round(y / stepY) % 2) * (stepX / 2);
    for (let x = -reach; x <= reach; x += stepX) ctx.fillText(mark, x + shift, y);
  }
  ctx.restore();
}

/** The same watermark as a see-through layer over the page */
function overlayStyle(): string {
  if (mark === '') return 'none';
  const t = mark.replace(/[<>&"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const w = Math.max(260, mark.length * 11 + 80);
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="150"><text x="50%" y="50%" text-anchor="middle" dominant-baseline="middle" transform="rotate(-30 ${w / 2} 75)" font-family="system-ui, Arial, sans-serif" font-size="18" font-weight="600" fill="rgba(20,30,60,0.10)">${t}</text></svg>`;
  return `url("data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}")`;
}

function stopKeys(e: KeyboardEvent): void {
  if (!open) return;
  if (e.key === 'Escape') {
    closePdfViewer();
    return;
  }
  const k = e.key.toLowerCase();
  // save, print, view source
  if ((e.ctrlKey || e.metaKey) && (k === 's' || k === 'p' || k === 'u')) {
    e.preventDefault();
    e.stopPropagation();
  }
}

export function closePdfViewer(): void {
  if (!open) return;
  open.remove();
  open = null;
  document.documentElement.classList.remove('pdfv-on');
  document.removeEventListener('keydown', stopKeys, true);
}

export async function openPdfViewer(url: string, title: string, options?: PdfViewerOptions): Promise<void> {
  closePdfViewer();
  const withFileActions = Boolean(options?.fileName);
  const root = document.createElement('div');
  root.className = 'pdfv';
  root.setAttribute('role', 'dialog');
  root.setAttribute('aria-modal', 'true');
  root.setAttribute('aria-label', title || 'PDF');
  root.innerHTML = pdfViewerTopHtml(withFileActions);
  (root.querySelector('.pdfv-t') as HTMLElement).textContent = title;
  root.querySelector('.pdfv-x')!.addEventListener('click', closePdfViewer);
  const downloadBtn = root.querySelector<HTMLButtonElement>('.pdfv-dl');
  const shareBtn = root.querySelector<HTMLButtonElement>('.pdfv-wa');
  if (downloadBtn) {
    const downloadLabel = englishOrTranslated(options, 'Download');
    downloadBtn.querySelector('.pdfv-dl-t')!.textContent = downloadLabel;
    downloadBtn.setAttribute('aria-label', downloadLabel);
    downloadBtn.disabled = true;
  }
  if (shareBtn) {
    const shareLabel = englishOrTranslated(options, 'Share with WhatsApp');
    shareBtn.querySelector('.pdfv-wa-t')!.textContent = shareLabel;
    shareBtn.setAttribute('aria-label', shareLabel);
    shareBtn.disabled = true;
  }
  root.addEventListener('contextmenu', (e) => e.preventDefault());
  root.addEventListener('dragstart', (e) => e.preventDefault());
  document.body.appendChild(root);
  document.documentElement.classList.add('pdfv-on');
  document.addEventListener('keydown', stopKeys, true);
  open = root;

  const pages = root.querySelector('.pdfv-pages') as HTMLElement;
  const msg = pages.querySelector('.pdfv-msg') as HTMLElement;
  try {
    const res = await fetch(url, { credentials: 'include', cache: 'no-store', headers: { 'X-Resources-View': '1' } });
    if (!res.ok) {
      msg.textContent = res.status === 403 ? "You don't have access to this file right now." : 'The file could not be opened.';
      return;
    }
    const data = new Uint8Array(await res.arrayBuffer());
    // Kept apart from the copy pdf.js may hand to its worker. This is the original file.
    const original = withFileActions ? data.slice() : null;
    if (open !== root) return;
    if (original && downloadBtn && shareBtn && options?.fileName) {
      const name = options.fileName;
      downloadBtn.disabled = false;
      shareBtn.disabled = false;
      downloadBtn.addEventListener('click', () => savePdf(original, name));
      shareBtn.addEventListener('click', () => {
        void sharePdf(original, name, title, (text) => showToast(root, text));
      });
    }
    const pdfjs = await import('pdfjs-dist');
    // built as a plain .js worker file, so the server sends it with the right type
    const PdfWorker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?worker')).default;
    if (!pdfjs.GlobalWorkerOptions.workerPort) pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker();
    // Scanned sicha PDFs use JBIG2. pdf.js only decodes that with these wasm files.
    const task = pdfjs.getDocument({ data, wasmUrl: await pdfjsWasmUrl() });
    const doc = await task.promise;
    if (open !== root) return;
    msg.remove();
    const width = Math.min(pages.clientWidth - 24, 1000);
    const ratio = Math.min(window.devicePixelRatio || 1, 2);
    for (let n = 1; n <= doc.numPages; n++) {
      if (open !== root) return;
      const page = await doc.getPage(n);
      const base = page.getViewport({ scale: 1 });
      const viewport = page.getViewport({ scale: (width / base.width) * ratio });
      const canvas = document.createElement('canvas');
      canvas.className = 'pdfv-page';
      canvas.width = Math.floor(viewport.width);
      canvas.height = Math.floor(viewport.height);
      canvas.style.width = `${Math.floor(viewport.width / ratio)}px`;
      canvas.setAttribute('aria-label', `Page ${n}`);
      const sheet = document.createElement('div');
      sheet.className = 'pdfv-sheet';
      const layer = document.createElement('div');
      layer.className = 'pdfv-mark';
      layer.style.backgroundImage = overlayStyle();
      sheet.append(canvas, layer);
      pages.appendChild(sheet);
      await page.render({ canvas, viewport }).promise;
      bakeWatermark(canvas);
    }
    void task.destroy();
  } catch {
    if (msg.isConnected) msg.textContent = 'The file could not be opened.';
  }
}
