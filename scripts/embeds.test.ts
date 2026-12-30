import assert from 'node:assert/strict';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { DOMParser, parseHTML } from 'linkedom';
import { createServer } from 'vite';
import { allowFrameFullscreen, isJemPlayer, jemFrameRoom } from '../src/lib/embeds.ts';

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

  // JEM's page has its own header, so its frame is taller than the video. Ashreinu's is not.
  assert.match(render('https://videos.jem.tv/video-player?clip=12671'), /class="jem-player" style="--jem-room:\d+px"/);
  assert.doesNotMatch(render('https://ashreinu.app/player?event=1'), /jem-player/);

  const stream = render('https://hls-vod-cdn.chabad.org/vod/playlist.m3u8?v=1');
  assert.match(stream, /^<video\b/);
  assert.match(stream, / controls=""/);
  assert.doesNotMatch(stream, /nofullscreen/i);
} finally {
  await server.close();
  rmSync(cacheDir, { recursive: true, force: true });
}

assert.equal(isJemPlayer('https://videos.jem.tv/video-player?produced=704'), true);
assert.equal(isJemPlayer('https://example.com/?u=https://videos.jem.tv/'), false);
const phones = [
  'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
  'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
];
const mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15';
for (const phone of phones) assert.equal(jemFrameRoom(phone) < jemFrameRoom(mac), true, phone);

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
