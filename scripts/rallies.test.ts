import assert from 'node:assert/strict';
import { canMarkRalliesLearnt, learnsRallies, rallyLinkParts } from '../src/lib/rallies.ts';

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

assert.deepEqual(rallyLinkParts('אידיש'), { kind: 'text', name: 'אידיש', detail: '' });
assert.deepEqual(rallyLinkParts('לה"ק'), { kind: 'text', name: 'לה"ק', detail: '' });
assert.deepEqual(rallyLinkParts('Audio (1:29:32)'), { kind: 'audio', name: 'Audio', detail: '1:29:32' });
assert.deepEqual(rallyLinkParts('Video (56:00) [subtitled]'), { kind: 'video', name: 'Video', detail: '56:00 · subtitled' });
assert.deepEqual(rallyLinkParts('Video'), { kind: 'video', name: 'Video', detail: '' });

console.log('rallies ok');
