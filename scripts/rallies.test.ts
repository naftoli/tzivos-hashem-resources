import assert from 'node:assert/strict';
import { learnsRallies } from '../src/lib/rallies.ts';

for (const role of ['Teacher', ' principal ', 'Headquarters', '  HQ  ', 'HQ admin', 'HQ staff', 'hq_admin', 'hq-staff']) {
  assert.equal(learnsRallies(role), true, role);
}

for (const role of [
  undefined,
  '',
  'Base Commander',
  'Base commanders',
  'Director',
  'Multiple Positions',
  'News site',
  'News Site',
  'Field Marshal',
]) {
  assert.equal(learnsRallies(role), false, String(role));
}

console.log('rallies ok');
