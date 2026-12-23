/**
 * One-shot: strip empty placeholder cards and put Date / Campaign Yoma Depagra
 * on the same file cards. Safe to re-run.
 */
import fs from 'fs';
import { DATE_TO_CAMPAIGN } from '../src/lib/dateCampaign.ts';

function encode(bundle) {
  const parts = [];
  for (const [k, v] of Object.entries(bundle)) {
    parts.push(JSON.stringify(k) + ': ' + JSON.stringify(v));
  }
  return '{' + parts.join(', ') + '}';
}

function endOf(html, start, tag) {
  const openEnd = html.indexOf('>', start);
  if (openEnd < 0) return null;
  let depth = 1;
  let i = openEnd + 1;
  const open = '<' + tag;
  const close = '</' + tag + '>';
  while (i < html.length && depth > 0) {
    const nextOpen = html.toLowerCase().indexOf(open, i);
    const nextClose = html.toLowerCase().indexOf(close, i);
    if (nextClose < 0) return null;
    if (nextOpen >= 0 && nextOpen < nextClose) {
      const after = html[nextOpen + open.length] ?? '';
      if (after === '>' || after === ' ' || after === '\n' || after === '\t' || after === '/') depth++;
      i = nextOpen + open.length;
    } else {
      depth--;
      if (depth === 0) return nextClose + close.length;
      i = nextClose + close.length;
    }
  }
  return null;
}

function stripEmpty(html) {
  const re = /<(div|button|a)\b[^>]*\bempty-card\b[^>]*>/i;
  while (true) {
    const m = re.exec(html);
    if (!m) break;
    const end = endOf(html, m.index, m[1].toLowerCase());
    if (end == null) break;
    html = html.slice(0, m.index) + html.slice(end);
  }
  return html.replace(/<div class="cards">\s*<\/div>/g, '');
}

function filesFrom(html, pageKey) {
  const out = [];
  const seen = new Set();
  const headingM = html.match(/<h2>(.*?)<\/h2>/s);
  const heading = headingM ? headingM[1].replace(/<[^>]+>/g, '').trim() : '';
  for (const m of html.matchAll(/<img\b[^>]*\bdata-img="([^"]+)"[^>]*>/gi)) {
    const img = m[1];
    if (seen.has('img:' + img)) continue;
    seen.add('img:' + img);
    const altM = m[0].match(/\balt="([^"]*)"/);
    const alt = altM ? altM[1].replace(/&amp;/g, '&') : '';
    const kind = img.startsWith('ydc') ? 'Comic' : img.startsWith('ydt') ? 'Timeline' : 'File';
    const at = html.indexOf(m[0]);
    const slice = html.slice(at, at + 800);
    const pdfM = slice.match(/href=(["'])([^"']+\.pdf)\1/);
    const pdf = pdfM ? pdfM[2] : '';
    out.push({ title: alt || kind, kick: (heading ? heading + ' · ' : 'Yoma Depagra · ') + kind, img, pdf, go: pageKey });
  }
  return out;
}

function already(html, file) {
  if (file.img && html.includes(`data-img="${file.img}"`)) return true;
  if (!file.img && file.pdf && html.includes(file.pdf)) return true;
  return false;
}

function esc(s) {
  return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function card(file) {
  const preview = file.img
    ? `<img class="cardimg zoom" data-img="${file.img}" alt="" loading="lazy">`
    : file.pdf
      ? `<img class="cardimg" data-pdf-preview="${file.pdf}" alt="" loading="lazy">`
      : '';
  const open = file.go ? ` data-go="${file.go}"` : '';
  const pdfAttr = file.pdf ? ` data-pdf="${file.pdf}"` : '';
  return `<button class="card"${open}${pdfAttr} style="--cc:var(--gold)"><div class="ctop"></div>${preview}<div class="in"><div class="kick">${esc(file.kick)}</div><div class="rw" style="padding-left:0"><span class="ribbon c-gold">${esc(file.title)}</span></div><div class="foot"><span class="go">Open →</span></div></div></button>`;
}

function insert(html, cards) {
  if (!cards) return html;
  const m = html.match(/<div class="cards"[^>]*>/);
  if (m) {
    const open = html.indexOf(m[0]);
    let depth = 1;
    let i = open + m[0].length;
    while (i < html.length && depth) {
      const nOpen = html.indexOf('<div', i);
      const nClose = html.indexOf('</div>', i);
      if (nClose < 0) break;
      if (nOpen >= 0 && nOpen < nClose) {
        depth++;
        i = nOpen + 4;
      } else {
        depth--;
        if (!depth) return html.slice(0, nClose) + cards + html.slice(nClose);
        i = nClose + 6;
      }
    }
  }
  const grid = `<div class="cards">${cards}</div>`;
  if (/<\/div><\/div><\/section>\s*$/.test(html)) {
    return html.replace(/<\/div><\/div><\/section>\s*$/, grid + '</div></div></section>');
  }
  return html.replace(/<\/section>(?![\s\S]*<\/section>)/, grid + '</section>');
}

const date = JSON.parse(fs.readFileSync('src/data/pages/date.json', 'utf8'));
const campaign = JSON.parse(fs.readFileSync('src/data/pages/campaign.json', 'utf8'));
let stripped = 0;
let added = 0;
for (const [k, html] of Object.entries(date)) {
  const next = stripEmpty(html);
  if (next !== html) stripped++;
  date[k] = next;
}
for (const [k, html] of Object.entries(campaign)) {
  campaign[k] = stripEmpty(html);
}
for (const [dateKey, camps] of Object.entries(DATE_TO_CAMPAIGN)) {
  let html = date[dateKey];
  if (!html) continue;
  let cards = '';
  for (const camp of camps) {
    const src = campaign[camp] || '';
    for (const file of filesFrom(src, camp)) {
      if (already(html + cards, file)) continue;
      cards += card(file);
      added++;
    }
  }
  date[dateKey] = insert(html, cards);
}
for (const [dateKey, camps] of Object.entries(DATE_TO_CAMPAIGN)) {
  const src = date[dateKey] || '';
  const dateCards = [...src.matchAll(/<button class="card\b[^"]*"[^>]*\bdata-go="([^"]+)"[^>]*>[\s\S]*?<\/button>/g)];
  for (const camp of camps) {
    let html = campaign[camp];
    if (!html) continue;
    let cards = '';
    for (const m of dateCards) {
      if (!m[0].includes('cardimg')) continue;
      const go = m[1];
      if (camps.includes(go) || go === dateKey) continue;
      const imgM = m[0].match(/\bdata-img="([^"]+)"/);
      const img = imgM ? imgM[1] : '';
      if (img && html.includes(`data-img="${img}"`)) continue;
      if (html.includes(`data-go="${go}"`)) continue;
      const titleM = m[0].match(/<span class="ribbon[^"]*">([\s\S]*?)<\/span>/);
      const title = titleM ? titleM[1].replace(/<[^>]+>/g, '').trim() : go;
      cards += card({ title, kick: 'Yoma Depagra', img, pdf: '', go });
      added++;
    }
    campaign[camp] = insert(html, cards);
  }
}

fs.writeFileSync('src/data/pages/date.json', encode(date));
fs.writeFileSync('src/data/pages/campaign.json', encode(campaign));
const left = Object.values(date).join('').includes('empty-card') || Object.values(campaign).join('').includes('empty-card');
console.log({ stripped, added, emptyLeft: left });
console.log('dyd10Shevat', date.dyd10Shevat);
