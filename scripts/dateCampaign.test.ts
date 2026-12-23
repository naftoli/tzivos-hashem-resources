import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { counterparts, DATE_TO_CAMPAIGN } from '../src/lib/dateCampaign.ts';

const date = JSON.parse(readFileSync(new URL('../src/data/pages/date.json', import.meta.url), 'utf8')) as Record<string, string>;
const campaign = JSON.parse(readFileSync(new URL('../src/data/pages/campaign.json', import.meta.url), 'utf8')) as Record<string, string>;

assert.equal(Object.values(date).some((html) => html.includes('empty-card')), false);
assert.equal(Object.values(campaign).some((html) => html.includes('empty-card')), false);
assert.equal(date.dyd10Shevat.includes('Awaiting issue'), false);
assert.equal(date.dyd10Shevat.includes('data-img="ydc10shvat"'), true);
assert.equal(date.dyd10Shevat.includes('data-img="ydt10shvat"'), true);
assert.equal(date.dyd10Shevat.includes('cardimg'), true);
assert.equal(date.dyd19Kislev.includes('data-img="ydc1920kislev"'), true);
assert.equal(date.dyd11Nissan.includes('data-img="ydt11nissan"'), true);
assert.deepEqual(DATE_TO_CAMPAIGN.dyd10Shevat, ['cyd_10shvat', 'cyd_10shvat-2']);
assert.deepEqual(counterparts('cyd_10shvat'), ['dyd10Shevat']);
assert.equal(campaign.cyd_10shvat.includes('data-img="ydc10shvat"'), true);
assert.equal(campaign.cyd_5teves.includes('i674frames'), true);

const hachayol = date.dpToldos;
assert.equal(hachayol.includes('cardimg'), true);
assert.equal(/class="card[^"]*"[\s\S]*?cardimg/.test(hachayol), true);
