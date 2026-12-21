import assert from 'node:assert/strict';
import { learnsRallies } from '../src/lib/rallies.ts';

for (const role of ['Teacher', ' principal ', 'Headquarters', 'HQ admin', 'HQ staff', 'hq_admin', 'hq-staff']) {
  assert.equal(learnsRallies(role), true, role);
}

for (const role of ['Base Commander', 'News Site', 'Director', 'Multiple Positions', 'Field Marshal', '', undefined]) {
  assert.equal(learnsRallies(role), false, String(role));
}

console.log('rallies ok');
