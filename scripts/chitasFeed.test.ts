import assert from 'node:assert/strict';
import { parseHTML } from 'linkedom';
import { createElement } from 'react';
import { createServer } from 'vite';

// The Daily Chitas feed on the page, clicked through against a stand-in for the news feed.

const { window, document } = parseHTML('<!doctype html><html><body><div id="root"></div></body></html>');
Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
Object.assign(globalThis, { window, document, HTMLElement: window.HTMLElement, IS_REACT_ACT_ENVIRONMENT: true });

const RealDate = Date;
let now = '';
globalThis.Date = class extends RealDate {
  constructor(...args: unknown[]) {
    // @ts-expect-error the same arguments as Date
    super(...(args.length ? args : [now || RealDate.now()]));
  }
} as DateConstructor;

const post = (posted: string, title: string) => ({ posted, title, content: `<p>${title} text</p>` });
const THURSDAY_NIGHT = [
  post('2026-12-24 19:30:00', 'Chitas for Shabbos, Tes-Zayin Teves'),
  post('2026-12-24 19:30:00', 'Chitas for Friday, Tes-Vov Teves'),
  post('2026-12-23 19:30:00', 'Chitas for Thursday, Yud-Daled Teves'),
  post('2026-12-22 19:30:00', 'Chitas for Wednesday, Yud-Gimmel Teves'),
  post('2026-12-14 19:30:00', 'Chitas for Tuesday, Hey Teves'),
];
const OLDER = [
  post('2025-12-03 03:49:30', 'Chitas for Wednesday, Yud-Gimmel Kislev'),
  post('2025-11-20 03:33:12', 'Chitas for Thursday, Chof-Tes Cheshvan'),
];
let feed: typeof THURSDAY_NIGHT = [];
let answers = true;
globalThis.fetch = (async (url: string, init?: { body?: string }) => {
  if (!String(url).includes('getPosts.php')) return { ok: false, status: 404, json: async () => null };
  const page = Number(new URLSearchParams(init?.body).get('page'));
  return { ok: answers, status: answers ? 200 : 500, text: async () => JSON.stringify({ data: page === 1 ? feed : page === 2 ? OLDER : [] }) };
}) as unknown as typeof fetch;

const vite = await createServer({
  server: { middlewareMode: true, ws: false },
  appType: 'custom',
  logLevel: 'error',
  optimizeDeps: { noDiscovery: true },
});
try {
  const { act } = await import('react');
  const { createRoot } = await import('react-dom/client');
  const { LanguageProvider } = await vite.ssrLoadModule('/src/components/LanguageProvider.tsx');
  const { ChitasFeed } = await vite.ssrLoadModule('/src/components/pages/ChitasFeed.tsx');
  const host = document.getElementById('root')!;

  async function open(at: string, posts: typeof THURSDAY_NIGHT) {
    now = at;
    feed = posts;
    const root = createRoot(host);
    await act(async () => root.render(createElement(LanguageProvider, null, createElement(ChitasFeed))));
    return () => act(async () => root.unmount());
  }
  const text = (selector: string) => [...host.querySelectorAll(selector)].map((el) => el.textContent);
  const button = (label: string) =>
    [...host.querySelectorAll('button')].find((el) => el.textContent!.includes(label)) as HTMLButtonElement;
  const click = (label: string) =>
    act(async () => {
      assert.equal(button(label).hasAttribute('disabled'), false, `${label} is off`);
      button(label).dispatchEvent(new window.Event('click', { bubbles: true }));
    });

  // Thursday night, with Friday and Shabbos already up: Thursday is still the one shown.
  let close = await open('2026-12-25T01:00:00Z', THURSDAY_NIGHT);
  assert.deepEqual(text('.chpost h3'), ['Chitas for Thursday, Yud-Daled Teves']);
  assert.deepEqual(text('.chdate'), ['Thursday, December 24, 2026']);
  assert.equal(button('Today').getAttribute('aria-pressed'), 'true');
  assert.equal(host.querySelector('.otherday'), null);

  await click('Previous day');
  assert.deepEqual(text('.chdate'), ['Wednesday, December 23, 2026']);
  assert.equal(button('Today').getAttribute('aria-pressed'), 'false');
  assert.ok(host.querySelector('.otherday'));
  await click('Previous day');
  assert.deepEqual(text('.chdate'), ['Tuesday, December 15, 2026']);
  await click('Today');
  assert.deepEqual(text('.chdate'), ['Thursday, December 24, 2026']);
  assert.equal(host.querySelector('.otherday'), null);

  await click('Next day');
  await click('Next day');
  assert.deepEqual(text('.chpost h3'), ['Chitas for Shabbos, Tes-Zayin Teves']);
  assert.deepEqual(text('.chdate'), ['Shabbos, December 26, 2026']);
  assert.equal(button('Next day').hasAttribute('disabled'), true);
  await click('Today');

  // The page stays open past midnight and someone comes back to it.
  now = '2026-12-25T14:59:00Z';
  await act(async () => document.dispatchEvent(new window.Event('visibilitychange')));
  assert.deepEqual(text('.chdate'), ['Friday, December 25, 2026']);
  await close();

  // A date typed by hand passes through others first. The read one of them starts is overtaken, and still counts.
  close = await open('2026-12-25T01:00:00Z', THURSDAY_NIGHT);
  const input = host.querySelector('input')!;
  const props = Object.entries(input).find(([key]) => key.startsWith('__reactProps'))![1] as {
    onChange: (e: { target: { value: string } }) => void;
  };
  await act(async () => {
    for (const value of ['2026-01-24', '2026-12-24', '0002-12-24']) props.onChange({ target: { value } });
  });
  await act(async () => props.onChange({ target: { value: '2025-12-03' } }));
  assert.deepEqual(text('.chpost h3'), ['Chitas for Wednesday, Yud-Gimmel Kislev']);
  assert.deepEqual(text('.chdate'), ['Wednesday, December 3, 2025']);
  await close();

  // Sunday morning, before Sunday's is up: the page says so and does not show Shabbos as today.
  close = await open('2026-12-27T14:00:00Z', THURSDAY_NIGHT);
  assert.deepEqual(text('.chpost'), []);
  assert.match(text('.note')[0]!, /^Sunday, December 27, 2026Today’s Chitas isn’t up yet\./);
  await click('See the last one posted');
  assert.deepEqual(text('.chdate'), ['Shabbos, December 26, 2026']);
  await click('Today');
  assert.deepEqual(text('.chpost'), []);
  await close();

  answers = false;
  close = await open('2026-12-27T14:00:00Z', THURSDAY_NIGHT);
  assert.match(text('.note')[0]!, /^Couldn’t load/);
  await close();
} finally {
  await vite.close();
}

console.log('chitas feed ok');
