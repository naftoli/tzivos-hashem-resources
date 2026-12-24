import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import {
  bookByPage,
  cellHasSichaId,
  englishIdFor,
  generalByPage,
  SICHOS_CATALOG,
  sectionByPage,
  sichaById,
  specificByPage,
  yiddishIdsFromCell,
} from '../src/lib/sichos.ts';
import { FEATURE_SICHOS, featureSichosFor } from '../src/lib/featureSichosMap.ts';
import { isSichosPage } from '../src/lib/sichosPage.ts';
import {
  dropboxSichaName,
  sichosPdfBase,
  sichosPdfHref,
} from '../src/lib/sichosPdf.ts';

const buttonSource = readFileSync(resolve('src/lib/featureSichaButtons.ts'), 'utf8');
assert.match(buttonSource, /Der Rebbe Ret Tzu Kinder/);
assert.match(buttonSource, /The Rebbe Speaks to Children/);
assert.match(buttonSource, /דער רבי רעדט צו קינדער/);

// The Y001 / E001 codes are for lookup only and never shown
const pageSource = readFileSync(resolve('src/components/pages/SichosLibraryPage.tsx'), 'utf8');
assert.doesNotMatch(pageSource, /\.(yid|eid)\b/);

assert.equal(SICHOS_CATALOG.books.length, 6);
assert.equal(SICHOS_CATALOG.sichos.length, 614);
assert.equal(isSichosPage('sichos'), true);
assert.equal(isSichosPage('sichos-b1'), true);
assert.equal(isSichosPage('sichos-y001'), true);
assert.equal(isSichosPage('hkT4'), false);

const book = SICHOS_CATALOG.books[0];
assert.equal(book.number, '1');
assert.equal(book.topicYi, "חיילי צבאות ה'");
assert.equal(bookByPage('sichos-b1')?.id, 'sichos-b1');

const section = book.sections[0];
assert.equal(section.yi, "ארגון צבאות ה'");
assert.equal(section.en, 'The Organization of Tzivos Hashem');
assert.equal(sectionByPage(section.id)?.section.id, section.id);

const general = section.generals[0];
assert.equal(general.yi, "די גרינדונג פון צבאות ה'");
assert.equal(general.en, 'The Establishment Of Tzivos Hashem');
assert.equal(generalByPage(general.id)?.general.id, general.id);

const specific = general.specifics[0];
assert.equal(specific.yi, 'הקהל - צו פאַראייניקן אידישע קינדער');
assert.equal(specific.en, '“Hakhel” — Bringing Jewish Children Together');
assert.equal(specificByPage(specific.id)?.specific.id, specific.id);
assert.deepEqual(specific.sichos, ['Y001']);

const y001 = sichaById('Y001');
assert.ok(y001);
assert.equal(y001.eid, 'E001');
assert.equal(englishIdFor('Y517'), 'E517');
assert.equal(sichaById('E517')?.yid, 'Y517');
assert.equal(y001.yFile, 'DRRTK vol 1 - p 3-4.pdf');
assert.equal(y001.eFile, 'TRSTC vol. 1, p. 50-51.pdf');
assert.ok(y001.yOverview.length > 0);
assert.ok(y001.eOverview.length > 0);
assert.equal(y001.yText, '');
assert.equal(y001.eText, '');
assert.equal(existsSync(resolve('public/sichos', y001.yFile)), true);
assert.equal(existsSync(resolve('public/sichos', y001.eFile)), true);

assert.deepEqual(yiddishIdsFromCell('Y517'), ['Y517']);
assert.deepEqual(yiddishIdsFromCell('Y154, Y155'), ['Y154', 'Y155']);
assert.deepEqual(yiddishIdsFromCell('Y161, Toras Menachem 5742 vol. 1, p. 14-22'), ['Y161']);
assert.deepEqual(yiddishIdsFromCell('Likkutei Sichos vol. 1, p. 68-70'), []);
assert.equal(cellHasSichaId('Toras Menachem 5742 vol. 2, p. 654-657'), false);
assert.equal(cellHasSichaId('Y524'), true);

assert.ok(FEATURE_SICHOS.skipped.length >= 30);
for (const row of FEATURE_SICHOS.skipped) {
  assert.equal(cellHasSichaId(row.cell), false);
}

const orders = featureSichosFor('i662orders');
assert.equal(orders.length, 1);
assert.equal(orders[0].yid, 'Y524');
assert.equal(orders[0].eid, 'E524');
assert.equal(sichaById('Y524')?.eid, 'E524');

const living = featureSichosFor('yt08661roshhashanapdf');
assert.deepEqual(living.map((row) => row.yid), ['Y154', 'Y155']);
assert.deepEqual(living.map((row) => row.eid), ['E154', 'E155']);

assert.equal(orders[0].yHref, 'sichos/DRRTK%20vol%205%20-%20p%20195-196.pdf');
assert.equal(orders[0].eHref, 'sichos/TRSTC%20vol.%205,%20p.%20270-272.pdf');
assert.equal(featureSichosFor('i675orders').length, 0);
assert.equal(featureSichosFor('i676orders').length, 0);
assert.equal(featureSichosFor('home').length, 0);

const y099 = sichaById('Y099');
assert.ok(y099);
assert.equal(y099.eFile, '');
assert.equal(y099.eHref, '');

assert.equal(sichosPdfBase({ dev: true }), '/sichos/');
assert.equal(
  sichosPdfBase({ dev: false, hostname: 'localhost', baseUrl: '/resources/site/dist/' }),
  '/resources/site/dist/sichos/',
);
assert.equal(
  sichosPdfBase({ dev: false, hostname: 'mashpia.com', baseUrl: '/resources/site/dist/' }),
  '/resources/site/public/sichos/',
);
assert.equal(
  sichosPdfHref('DRRTK vol 1 - p 103.pdf', '/resources/site/public/sichos/'),
  '/resources/site/public/sichos/DRRTK%20vol%201%20-%20p%20103.pdf',
);
assert.equal(
  sichosPdfHref('sichos/TRSTC%20vol.%205%2C%20p.%20270-272.pdf', '/resources/site/public/sichos/'),
  '/resources/site/public/sichos/TRSTC%20vol.%205,%20p.%20270-272.pdf',
);
assert.equal(dropboxSichaName('DRRTK vol. 4, p. 64-65.pdf'), 'DRRTK vol 4 - p 64-65.pdf');
assert.equal(
  sichosPdfHref('sichos/DRRTK%20vol.%204%2C%20p.%2064-65.pdf', '/sichos/'),
  '/sichos/DRRTK%20vol%204%20-%20p%2064-65.pdf',
);

const vayechiSkip = FEATURE_SICHOS.skipped.find((row) => row.spread === '06 676 Vayechi');
assert.ok(vayechiSkip);
assert.equal(vayechiSkip.cell, 'Likkutei Sichos vol. 10, p. 160-163');

console.log('sichos ok');
