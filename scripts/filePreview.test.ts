import assert from 'node:assert/strict';
import { previewRequest } from '../src/lib/filePreviewUrl.ts';

const uploaded = previewRequest('/resources/siteApi.php?file=12');
assert.equal(uploaded.url.includes('file=12'), true);
assert.equal(uploaded.url.includes('view=1'), true);
assert.equal(uploaded.headers['X-Resources-View'], '1');

const already = previewRequest('/resources/siteApi.php?file=12&view=1');
assert.equal(already.url.includes('view=1'), true);
assert.equal(already.headers['X-Resources-View'], '1');

const sitePdf = previewRequest('yomadepagra/comic/08-679-Bo.pdf');
assert.equal(sitePdf.url.includes('siteApi.php?pdf='), true);
assert.equal(sitePdf.headers['X-Resources-View'], '1');

const plain = previewRequest('https://example.com/notes.pdf');
assert.equal(plain.url, 'https://example.com/notes.pdf');
