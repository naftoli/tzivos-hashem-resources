import { getCurrentMonth, getTodayHd, getWeekInfo } from '@/lib/hebrewWeek';

/**
 * Fill the date widgets on the page that is open: the home hero, the Chitas line,
 * this month, this week's parsha, and Today's cell on the year calendar.
 * Most of these ids exist on only one page, so a missing element is left alone.
 * hiskWkLabel, hiskWkCards, and ordWkLabel are not in the page HTML.
 */
function clearNowBadges(page: ParentNode): void {
  page.querySelectorAll('.now-badge').forEach((x) => {
    const b = x.closest('.sc');
    if (b) b.classList.remove('hasnow');
    x.remove();
  });
}

function markNow(page: HTMLElement, match: Element | null, label: string): void {
  clearNowBadges(page);
  if (!match) return;
  match.classList.add('hasnow');
  match.insertAdjacentHTML('afterbegin', `<span class="now-badge">${label}</span>`);
}

export function applyWeekState(root: ParentNode): void {
  const info = getWeekInfo();
  const { ph: rawPh, hdheb, yomTov } = info;

  // When a Yom Tov falls today or within the next 7 days, `setWeek()` re-points
  // every "this week" reference at it: the parsha name/Hebrew/page-id are all
  // swapped for the Yom Tov's (`ph` blanked, since a Yom Tov has no parsha line).
  const pe = yomTov ? yomTov.nm : info.pe;
  const ph = yomTov ? '' : rawPh;
  const sl = yomTov ? yomTov.sl : info.sl;

  // --- home hero widget ---
  const elHeb = root.querySelector<HTMLElement>('#wkHeb');
  const elP = root.querySelector<HTMLElement>('#wkParsha');
  const elDH = root.querySelector<HTMLElement>('#wkDateHeb');
  const elB = root.querySelector<HTMLElement>('#wkBtn');
  // The page's own HTML names the week it was made in, so these three are always
  // replaced: a missing name shows as empty, never as that old week's Parsha.
  if (elHeb) {
    if (yomTov) elHeb.textContent = yomTov.heb;
    else elHeb.textContent = ph ? `פָּרָשַׁת ${ph}` : '';
  }
  if (elP) elP.textContent = yomTov ? pe : pe ? `Parshas ${pe}` : 'This week';
  if (elDH) elDH.textContent = hdheb;
  if (sl && elP) elP.setAttribute('data-go', sl);
  if (sl && elB) elB.setAttribute('data-go', sl);

  // --- chitas tab's Chumash line ---
  const cC = root.querySelector<HTMLElement>('#chChumash');
  if (cC) cC.textContent = `${pe || 'This week'} — the day’s aliyah`;

  // --- promotions "this month" label ---
  const month = getCurrentMonth();
  if (month) {
    const pm = root.querySelector<HTMLElement>('#promoMonth');
    if (pm) pm.textContent = `This month · ${month.heb}`;

    // --- Month-list page: badge the current month ---
    const mpage = root.querySelector<HTMLElement>('[data-page="dMonth"]');
    if (mpage) markNow(mpage, mpage.querySelector(`[data-nk="${month.key}"]`), 'This month');
  }

  // --- Parsha-list page: badge the current week's parsha ---
  if (sl && sl.indexOf('dp') === 0 && sl !== 'dParsha') {
    const ppage = root.querySelector<HTMLElement>('[data-page="dParsha"]');
    if (ppage) markNow(ppage, ppage.querySelector(`[data-go="${sl}"]`), 'This week');
  }

  // --- full-year calendar: "Today" marker ---
  const hd = getTodayHd();
  if (hd) {
    root.querySelectorAll('.cal .d.today').forEach((c) => {
      c.classList.remove('today');
      const t = c.querySelector('.today-badge');
      if (t) t.remove();
    });
    root.querySelectorAll(`.cal [data-hd="${hd}"]`).forEach((c) => {
      c.classList.add('today');
      c.insertAdjacentHTML('afterbegin', '<span class="today-badge">Today</span>');
    });
  }
}
