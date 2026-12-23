import assert from 'node:assert/strict';
import { canMarkRalliesLearnt, learnsRallies } from '../src/lib/rallies.ts';

for (const role of [
  'Teacher',
  ' principal ',
  'Headquarters',
  '  HQ  ',
  'HQ admin',
  'HQ staff',
  'hq_admin',
  'hq-staff',
  undefined,
  '',
  'Base Commander',
  'Base commanders',
  'Director',
  'Multiple Positions',
  'News site',
  'News Site',
  'Field Marshal',
  'Parent',
  'Student',
]) {
  assert.equal(learnsRallies(role), true, String(role));
}

assert.equal(canMarkRalliesLearnt(true), true);
assert.equal(canMarkRalliesLearnt(false), false);

console.log('rallies ok');
