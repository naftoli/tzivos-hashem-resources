/**
 * Covers on the Biur Tefillah page. A school picks one grade and downloads
 * only that grade's cover: the first page of the grade PDF the site already
 * opens (`pirush-hamilos/<slug>.pdf`, the same file as Open PDF).
 *
 * There is no separate cover file. When the admin replaces a grade's PDF,
 * the next download reads that new file, so the cover stays the cover of the book.
 */

export const TEF_GRADES: readonly { slug: string; label: string }[] = [
  { slug: 'pre1a', label: 'Pre-1A' },
  { slug: 'g1', label: '1st Grade' },
  { slug: 'g2', label: '2nd Grade' },
  { slug: 'g3', label: '3rd Grade' },
  { slug: 'g4', label: '4th Grade' },
  { slug: 'g5', label: '5th Grade' },
  { slug: 'g6', label: '6th Grade' },
  { slug: 'g7', label: '7th Grade' },
];

export const COVER_BUTTON_IDLE = 'Download cover';

/** Same relative path TEFPDF.json uses for this grade. */
export function gradePdfPath(slug: string): string {
  return `pirush-hamilos/${slug}.pdf`;
}

export function coverFileName(label: string): string {
  return `${label} cover.pdf`;
}

/** The Covers item: pick one grade, download that cover. */
export function biurCoversHtml(): string {
  const options = TEF_GRADES.map((g) => `<option value="${g.slug}">${g.label}</option>`).join('');
  return `<div class="btcovers" role="group" aria-label="Covers"><div class="btcovers-name">Covers</div><select data-tefcover-grade aria-label="Grade">${options}</select><button type="button" class="bt-btn bt-cover" data-tefcover>${COVER_BUTTON_IDLE}</button></div>`;
}

/**
 * Put the Covers item on the Biur Tefillah page when the HTML does not have it yet
 * (the admin's saved copy of the page can be older than this build).
 */
export function ensureBiurCovers(root: ParentNode): void {
  const page = root.querySelector('[data-page="cBiurTefillah"]');
  if (!page || page.querySelector('.btcovers')) return;
  const html = biurCoversHtml();
  const grid = page.querySelector('.btgrid');
  if (grid) {
    grid.insertAdjacentHTML('afterend', html);
    return;
  }
  page.querySelector('.sec .wrap')?.insertAdjacentHTML('beforeend', html);
}

/** A one-page PDF that is the first page of the grade's book. */
export async function coverPdfFromBook(bytes: ArrayBuffer | Uint8Array): Promise<Uint8Array> {
  const { PDFDocument } = await import('pdf-lib');
  const src = await PDFDocument.load(bytes, { ignoreEncryption: true });
  if (src.getPageCount() < 1) {
    throw new Error('This PDF has no pages.');
  }
  const out = await PDFDocument.create();
  const [page] = await out.copyPages(src, [0]);
  out.addPage(page);
  return out.save();
}

export async function downloadTefCover(slug: string): Promise<void> {
  const grade = TEF_GRADES.find((g) => g.slug === slug);
  if (!grade) throw new Error('Unknown grade.');
  // Revalidate so a PDF just replaced in the admin is the one this cover comes from.
  const response = await fetch(gradePdfPath(slug), { cache: 'no-cache' });
  if (!response.ok) throw new Error('The cover could not be downloaded.');
  const pdf = await coverPdfFromBook(await response.arrayBuffer());
  const blob = new Blob([pdf.slice()], { type: 'application/pdf' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = coverFileName(grade.label);
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

/** Click handler for the Covers item's download button. */
export function downloadCoverFrom(button: HTMLElement): void {
  const slug = button.closest('.btcovers')?.querySelector<HTMLSelectElement>('[data-tefcover-grade]')?.value ?? '';
  if (!slug || button.hasAttribute('disabled')) return;
  button.setAttribute('disabled', '');
  button.textContent = 'Downloading…';
  void downloadTefCover(slug)
    .then(() => {
      button.textContent = COVER_BUTTON_IDLE;
    })
    .catch(() => {
      button.textContent = 'Try again';
    })
    .finally(() => {
      button.removeAttribute('disabled');
    });
}
