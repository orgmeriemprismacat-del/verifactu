#!/usr/bin/env node
/**
 * Hermetic Node >=18 test for check-css-http.mjs. No DNS/HTTP requests:
 * fetch is mocked and the smoke script is imported once per scenario.
 *
 * node web/tests/css-http-smoke-offline-test.mjs
 */
import assert from 'node:assert/strict';
const core = '/css1619773569/prisma-core-legacy.bundle.css?ver=69f2b0c8';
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
    const href = name === 'wrong-host' ? 'https://www.prisma.cat' + core : core;
    const link = '<link rel="stylesheet" href="' + href + '">';
    const head = name === 'duplicate' ? link + link :
      name === 'preload-only' ? '<link rel="preload" href="' + core + '" as="style">' : link;
    const legacyHeader = name === 'legacy-header' ? '<script>var headerCSS="legacy";var footerCSS="legacy";</script>' : '';
    return new Response('<!doctype html><html><head>' + head + '</head><body><main>OK</main>' + legacyHeader + '</body></html>', {
      status: 200, headers: {'Content-Type':'text/html; charset=utf-8'}
    });
  };
  process.argv = ['node', 'check-css-http.mjs', 'https://web-dev.prisma.cat'];
  let actualPass = false;
  const output = [];
  const originalLog = console.log;
  const originalError = console.error;
  console.log = (...args) => { output.push(args.map(String).join(' ')); };
  console.error = (...args) => { output.push(args.map(String).join(' ')); };
  try {
    await import(smoke.href + '?offline-case=' + encodeURIComponent(name));
    actualPass = true;
  } catch (error) {
    if (shouldPass) throw error;
    assert.ok(String(error).includes('page(s) failed the CSS smoke contract'),
      name + ' must fail for an HTTP CSS contract reason');
  } finally {
    console.log = originalLog;
    console.error = originalError;
    globalThis.fetch = originalFetch;
    process.argv = originalArgv;
  }
  assert.equal(actualPass, shouldPass,
    name + ' should ' + (shouldPass ? 'succeed' : 'reject'));
  const combined = output.join(' | ');
  if (name === 'redirect') assert.ok(combined.includes('"resolvedPath":"/cursos/"'));
  if (name === 'duplicate') assert.ok(combined.includes('"coreStylesheetsInHead":2'));
  if (name === 'preload-only') assert.ok(combined.includes('"coreStylesheetsInHead":0'));
  if (name === 'external-redirect') assert.ok(combined.includes('Cross-origin or non-HTTPS redirect blocked'));
  if (name === 'wrong-host') assert.ok(combined.includes('"coreFromCurrentHost":false'));
  if (name === 'legacy-header') assert.ok(combined.includes('"hasLateCssInjector":true'));
  reports.push(name + ': PASS');
}
await scenario('redirect', true);
await scenario('duplicate', false);
await scenario('preload-only', false);
await scenario('external-redirect', false);
await scenario('wrong-host', false);
await scenario('legacy-header', true);
console.log(reports.join('\n'));
