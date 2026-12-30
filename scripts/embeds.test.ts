import assert from 'node:assert/strict';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { DOMParser, parseHTML } from 'linkedom';
import { createServer } from 'vite';
import { allowFrameFullscreen } from '../src/lib/embeds.ts';

const { document } = parseHTML('<!doctype html><html><body></body></html>');
Object.assign(globalThis, { document, DOMParser });

function frame(html: string): Element {
  const box = document.createElement('div');
  box.innerHTML = html;
  const found = box.querySelector('iframe');
  assert.ok(found, html);
  return found;
}

function features(el: Element): string[] {
  return (el.getAttribute('allow') ?? '').split(';').map((part) => part.trim()).filter(Boolean);
}

// The player under a rally's Video and Audio buttons, as the browser gets it.
// Its own cache: the usual one belongs to a dev server that may be running.
const cacheDir = mkdtempSync(path.join(tmpdir(), 'embeds-test-'));
const server = await createServer({
  cacheDir,
  root: path.resolve(import.meta.dirname, '..'),
  server: { middlewareMode: true, hmr: false, ws: false },
  optimizeDeps: { noDiscovery: true },
  appType: 'custom',
  logLevel: 'error',
});
try {
  const { RallyPlayer } = await server.ssrLoadModule('/src/components/RallyMedia.tsx');
  const render = (url: string) => renderToStaticMarkup(createElement(RallyPlayer, { url, label: 'Video (6:40)' }));

  for (const url of ['https://videos.jem.tv/video-player?clip=12671', 'https://ashreinu.app/player?parentEvent=4092&event=4093']) {
    const html = render(url);
    const player = frame(html);
    assert.equal(player.getAttribute('src'), url);
    assert.deepEqual(features(player).sort(), ['autoplay', 'encrypted-media', 'fullscreen', 'picture-in-picture']);
    assert.match(html, / allowfullscreen=""/i);
    assert.equal(player.hasAttribute('sandbox'), false);
  }

  const stream = render('https://hls-vod-cdn.chabad.org/vod/playlist.m3u8?v=1');
  assert.match(stream, /^<video\b/);
  assert.match(stream, / controls=""/);
  assert.doesNotMatch(stream, /nofullscreen/i);
} finally {
  await server.close();
  rmSync(cacheDir, { recursive: true, force: true });
}

// Players inside stored page HTML and news posts.
const plain = '<div class="cbar"><p>5 > 4 & more</p></div>';
assert.equal(allowFrameFullscreen(plain), plain);

const bare = frame(allowFrameFullscreen('<p>Watch</p><iframe src="https://www.youtube.com/embed/a" width="560"></iframe>'));
assert.deepEqual(features(bare), ['fullscreen']);
assert.equal(bare.hasAttribute('allowfullscreen'), true);
assert.equal(bare.getAttribute('src'), 'https://www.youtube.com/embed/a');
assert.equal(bare.getAttribute('width'), '560');

const some = frame(allowFrameFullscreen('<iframe src="https://player.vimeo.com/video/1" allow="autoplay; encrypted-media;"></iframe>'));
assert.deepEqual(features(some), ['autoplay', 'encrypted-media', 'fullscreen']);

const already = frame(allowFrameFullscreen('<iframe src="https://player.vimeo.com/video/1" allow="fullscreen *; autoplay"></iframe>'));
assert.deepEqual(features(already), ['fullscreen *', 'autoplay']);

console.log('embeds ok');
