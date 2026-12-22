import assert from 'node:assert/strict';
import { hasFilledTranslations, isRtlName, lookupTranslation, normalizeText, translatedText } from '../src/lib/languages.ts';

assert.equal(normalizeText('Back  to\u00a0Resources'), 'Back to Resources');
assert.equal(lookupTranslation('Campaign', { Campaign: 'קאמפיין' }), 'קאמפיין');
assert.equal(lookupTranslation('Campaign', { Campaign: '  ' }), 'Campaign');
assert.equal(lookupTranslation('Campaign', {}), 'Campaign');
assert.equal(translatedText('  Connection to the Rebbe.  ', { 'Connection to the Rebbe.': 'די פארבינדונג מיטן רבין.' }), '  די פארבינדונג מיטן רבין.  ');
assert.equal(translatedText('Print PDF', {}), 'Print PDF');
assert.equal(isRtlName('Yiddish'), true);
assert.equal(isRtlName('  Heimishe   Yiddish '), true);
assert.equal(isRtlName('Hebrew'), true);
assert.equal(isRtlName('Spanish'), false);
assert.equal(isRtlName('English'), false);
assert.equal(hasFilledTranslations({ Campaign: 'מבצע' }), true);
assert.equal(hasFilledTranslations({ Campaign: '  ' }), false);
assert.equal(hasFilledTranslations({}), false);
assert.equal(hasFilledTranslations(null), false);

console.log('languages ok');
