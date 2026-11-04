#!/usr/bin/env node
/**
 * Hermetic Node >=18 test for check-css-http.mjs. No DNS/HTTP requests:
 * fetch is mocked and the smoke script is imported once per scenario.
 *
 * node web/tests/css-http-smoke-offline-test.mjs
 */
import assert from 'node:assert/strict';
const core = '/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a';
const smoke = new URL('../tools/check-css-http.mjs', import.meta.url);
const originalFetch = globalThis.fetch;
const originalArgv = process.argv;
const reports = [];

async function scenario(name, shouldPass) {
  globalThis.fetch = async request => {
    const url = new URL(request);
    if (url.hostname !== 'web-dev.prisma.cat') throw new Error('Unexpected external fetch');
    if (url.pathname === '/css1619773569/prisma-core-legacy.bundle.css') {
      return new Response('body{margin:0}.container{width:100%}', {
        status: 200, headers: {'Content-Type':'text/css; charset=utf-8'}
      });
    }
    if (url.pathname === '/cursos' && name === 'redirect') {
      return new Response(null, {status: 301, headers: {Location:'/cursos/'}});
    }
    if (url.pathname === '/cursos' && name === 'external-redirect') {
      return new Response(null, {status: 302, headers: {Location:'https://example.org/not-allowed'}});
    }
    const link = '<link rel="stylesheet" href="' + core + '">';
    const head = name === 'duplicate' ? link + link :
      name === 'preload-only' ? '<link rel="preload" href="' + core + '" as="style">' : link;
    return new Response('<!doctype html><html><head>' + head + '</head><body><main>OK</main></body></html>', {
      status: 200, headers: {'Content-Type':'text/html; charset=utf-8'}
    });
  };
  process.argv = ['node', 'check-css-http.mjs', 'https://web-dev.prisma.cat'];
  let actualPass = false;
  try {
    await import(smoke.href + '?offline-case=' + encodeURIComponent(name));
    actualPass = true;
  } catch (error) {
    if (shouldPass) throw error;
  } finally {
    globalThis.fetch = originalFetch;
    process.argv = originalArgv;
  }
  assert.equal(actualPass, shouldPass,
    name + ' should ' + (shouldPass ? 'succeed' : 'reject'));
  reports.push(name + ': PASS');
}
await scenario('redirect', true);
await scenario('duplicate', false);
await scenario('preload-only', false);
await scenario('external-redirect', false);
console.log(reports.join('\n'));
