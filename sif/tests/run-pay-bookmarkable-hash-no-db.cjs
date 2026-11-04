'use strict';
// Pay/browser transport regression (no PHP, HTTP, DB, Redsys or real tokens).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const privacy = read('web/public/js1619773569/pay-browser-privacy.js');
const payment = read('web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
const confirmation = read('web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js');
const page = read('web/public/pagina_confirmacio_grup_automatic.php');
const gateway = read('sif/src/Http/PayBrowserPrivacy.php');

new vm.Script(privacy);
new vm.Script(payment);
new vm.Script(confirmation);
const start = page.indexOf('(function uc015FragmentMigration() {');
const end = page.indexOf('})();', start);
assert.ok(start >= 0 && end > start, 'PACK fragment bridge present');
const inline = page.slice(start, end + '})();'.length);
new vm.Script(inline);

assert.ok(privacy.includes('window.prismaPaymentAccessReady = fetch('));
assert.ok(payment.includes('window.prismaPaymentAccessReady.then('));
assert.ok(page.includes('window.prismaPackTokenReady = fetch('));
assert.ok(confirmation.includes('window.prismaPackTokenReady.then('));
assert.ok(privacy.includes('fragment.length > 1'));
assert.ok(!inline.includes('window.history.replaceState'), 'PACK fragment preserved');
assert.ok(!inline.includes('form.submit()'), 'PACK uses no navigation POST form');
assert.ok(gateway.includes('self::cookieName($endpoint, $view)'),
  'PAY still stores token in a per-view HttpOnly cookie');
assert.ok(gateway.includes("'httponly' => true"), 'HttpOnly still enabled');

(async () => {
  const url = 'https://pay-dev.prisma.cat';
  const paymentLinkFragment = '#syntheticABCD+/==';
  let replacement = '';
  let request = null;
  const win = {
    location: {pathname: '/pagaments/', search: '', hash: paymentLinkFragment, origin: url},
    history: {replaceState(_a, _b, value) {replacement = value;}}
  };
  const fetch = (target, options) => {
    request = {target, options};
    return Promise.resolve({
      ok: true, url: url + '/pagaments/?view=0123456789abcdef'
    });
  };
  vm.runInNewContext(privacy, {window: win, document:{}, fetch,
    URL, URLSearchParams, Promise, decodeURIComponent, encodeURIComponent, Error});
  assert.ok(win.prismaPaymentAccessReady, 'payment exchange promise installed');
  await win.prismaPaymentAccessReady;
  assert.equal(request.target, '/pagaments/');
  assert.equal(request.options.method, 'POST');
  assert.equal(request.options.credentials, 'same-origin');
  assert.equal(request.options.body, 'accessToken=' + encodeURIComponent(paymentLinkFragment.slice(1)));
  assert.equal(replacement, '/pagaments/?view=0123456789abcdef' + paymentLinkFragment);

  const packWin = {location:{hash:'#v2.synthetic-ABCD',origin:url}};
  let packRequest = null;
  vm.runInNewContext(inline, {window:packWin, fetch:(target, options)=>{
    packRequest = {target,options};
    return Promise.resolve({ok:true,redirected:true,url:url+'/packs/confirmacio/'});
  }, URL, Promise, decodeURIComponent, encodeURIComponent, Error});
  await packWin.prismaPackTokenReady;
  assert.equal(packRequest.target, '/packs/confirmacio/');
  assert.equal(packRequest.options.method, 'POST');
  assert.equal(packRequest.options.body, 'confirmationToken=v2.synthetic-ABCD');
  assert.equal(packWin.location.hash, '#v2.synthetic-ABCD');
  console.log('PAY bookmarkable hash/HttpOnly exchange: PASS (no HTTP/PHP)');
})().catch(error => {console.error(error); process.exitCode = 1;});
