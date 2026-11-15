#!/usr/bin/env node
/**
 * WEB-DEV CSS HTTP smoke — no npm dependencies, no credentials or write requests.
 *
 * Run on a machine with access to WEB-DEV AFTER uploading the CSS bundle
 * and the HTML/PHP entrypoints:
 *   node web/tools/check-css-http.mjs https://web-dev.prisma.cat
 *
 * Do not hardcode a course slug: public course URLs can change, and a 404
 * must not be misclassified as a CSS loading error. To check a known course:
 *   node web/tools/check-css-http.mjs https://web-dev.prisma.cat / /cursos /packs /cursos/<real-slug>
 * Optional: append route paths to narrow or extend the check. The shell and
 * the course/packs CMS routes may be gated; their HTTP errors are reported.
 *
 * This minimal CSS-core phase deliberately preserves the historical
 * jQuery header/footer styles. Report them as informational; do not fail
 * the smoke on that pre-existing loading behavior.
 *
 * Not a replacement for Lighthouse, screenshots, computed-style or UX QA.
 */
const base = process.argv[2] || 'https://web-dev.prisma.cat';
const url = new URL(base);
if (!['https:'].includes(url.protocol) ||
    !['web-dev.prisma.cat', 'web-pre.prisma.cat', 'www.prisma.cat'].includes(url.hostname) ||
    url.username || url.password || url.port || url.pathname !== '/' || url.search || url.hash) {
  throw new Error('Only the canonical Prisma WEB HTTPS hosts are supported');
}
const routes = process.argv.length > 3
  ? process.argv.slice(3)
  : ['/', '/cursos', '/packs'];
for (const route of routes) {
  if (!route.startsWith('/') || route.startsWith('//') || route.includes('..') || route.includes('?') ||
      route.includes('#') || route.includes('\\')) {
    throw new Error('Route must be a clean local path: ' + route);
  }
}
const core = '/css1619773569/prisma-core-legacy.bundle.css?ver=69f2b0c8';
const expect = (condition, message) => { if (!condition) throw new Error(message); };
async function get(path) {
  let target = new URL(path, url);
  expect(target.origin === url.origin, 'Cross-origin path blocked');
  for (let hops = 0; hops <= 3; hops++) {
    const res = await fetch(target, { signal: AbortSignal.timeout(15000), redirect: 'manual' });
    if ([301, 302, 303, 307, 308].includes(res.status)) {
      const location = res.headers.get('location');
      expect(location, 'HTTP redirect without Location for ' + target.pathname);
      const next = new URL(location, target);
      expect(next.origin === url.origin && next.protocol === 'https:', 'Cross-origin or non-HTTPS redirect blocked');
      target = next;
      continue;
    }
    return {
      status: res.status, finalUrl: target.pathname,
      headers: Object.fromEntries(['content-type','cache-control','content-encoding','etag','last-modified'].map(k=>[k,res.headers.get(k)])),
      content: await res.text()
    };
  }
  throw new Error('Too many same-origin redirects for ' + path);
}
const css = await get(core);
expect(css.status === 200, 'Core bundle did not return HTTP 200: ' + css.status);
expect((css.headers['content-type'] || '').includes('text/css'), 'Unexpected core MIME type: ' + css.headers['content-type']);
expect(css.content.includes('.container{'), 'Core bundle appears empty or is an HTML error page');
expect(!/@import\s+(?:url\s*\(|["'])/i.test(css.content), 'Bundle still has stylesheet @import');
console.log(JSON.stringify({type: 'core_css', path: core, status: css.status, chars: css.content.length, headers: css.headers}));
let failed = 0;
for (const route of routes) {
  try {
    const html = await get(route);
    const documentHead = html.content.match(/<head\b[^>]*>([\s\S]*?)<\/head>/i)?.[1] ?? '';
    const coreStyleLinks = [...documentHead.matchAll(/<link\b[^>]*>/gi)].filter(
      match => /\brel\s*=\s*(["'])stylesheet\1/i.test(match[0]) && match[0].includes(core)
    );

    // PrismaPayUrls::webBase() must point to the same host as this smoke.
    // A cross-environment absolute CSS href could otherwise pass a path-only
    // check while the browser is downloading the wrong site's CSS.
    const coreHref = coreStyleLinks[0]?.[0]?.match(/\bhref\s*=\s*(["'])([^"']+)\1/i)?.[2];
    const correctHost = coreHref ? new URL(coreHref, url).origin === url.origin : false;
    const count = coreStyleLinks.length;
    const note = {
      type: 'page', route, resolvedPath: html.finalUrl, status: html.status,
      coreStylesheetsInHead: count, coreFromCurrentHost: correctHost, hasLateCssInjector: /(?:headerCSS|footerCSS)/.test(html.content),
      oldCoreReferences: html.content.includes('/css1619773569/estructura.min.css'),
      headers: html.headers
    };
    console.log(JSON.stringify(note));
    if (html.status !== 200 || count !== 1 || !correctHost || note.oldCoreReferences) failed++;
  } catch(error) { failed++; console.error(JSON.stringify({route,error:String(error)})); }
}
expect(failed === 0, failed + ' page(s) failed the CSS smoke contract');
console.log('PASS HTTP smoke. Visual, Bootstrap JS and Lighthouse checks remain required.');
