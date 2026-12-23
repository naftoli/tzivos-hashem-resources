import assert from 'node:assert/strict';
import { previewRequest } from '../src/lib/filePreviewUrl.ts';

const uploaded = previewRequest('/resources/siteApi.php?file=12');
assert.equal(uploaded.url.includes('file=12'), true);
assert.equal(uploaded.url.includes('view=1'), true);
assert.equal(uploaded.headers['X-Resources-View'], '1');

const already = previewRequest('/resources/siteApi.php?file=12&view=1');
assert.equal(already.url.includes('view=1'), true);
assert.equal(already.headers['X-Resources-View'], '1');

assert.equal(uploaded.url.includes('preview=1'), true);
assert.equal(new URL(uploaded.url, 'https://mashpia.com').searchParams.get('file'), '12');

const magazine = previewRequest('pdfs/666.pdf');
assert.equal(magazine.url, '/resources/siteApi.php?pdf=pdfs%2F666.pdf&preview=1');
assert.equal(magazine.headers['X-Resources-View'], '1');

// siteApi.php only answers for Hachayol magazines, so any other page PDF is read where it is.
const sitePdf = previewRequest('yomadepagra/comic/08-679-Bo.pdf');
assert.equal(sitePdf.url, 'yomadepagra/comic/08-679-Bo.pdf');
assert.deepEqual(sitePdf.headers, {});

const plain = previewRequest('https://example.com/notes.pdf');
assert.equal(plain.url, 'https://example.com/notes.pdf');
