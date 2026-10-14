'use strict';
// Execute the actual template's recovery script with a small jQuery/DOM double.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const template = fs.readFileSync(path.join(__dirname, '..', 'pagina_confirmacio_tastets_automatic.php'), 'utf8');
const script = template.match(/<script id="uc108-confirmation-recovery">([\s\S]*?)<\/script>/);
assert.ok(script, 'Recovery script exists');
assert.ok(template.indexOf(script[0]) < template.indexOf('<script async src="/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic'), 'Recovery is registered before the async consumer');
assert.match(template, /No tornis a enviar el formulari d'inscripció/, 'Static fallback survives missing JS/malformed fragment');
assert.match(template, /X-Robots-Tag: noindex, nofollow, noarchive/);
let checks = 4;
for (const host of ['pay-dev.prisma.cat', 'pay-pre.prisma.cat', 'pay.prisma.cat']) {
  const origin = `https://${host}`;
  const doc = {};
  let hook;
  let displayed = '';
  const $ = selector => {
    if (selector === doc) return {ajaxError: callback => { hook = callback; }};
    assert.equal(selector, '#cnt-inscripcio');
    return {text: message => { displayed = message; }};
  };
  vm.runInNewContext(script[1], {jQuery: $, document: doc, window: {location: {origin}}});
  assert.equal(typeof hook, 'function'); ++checks;
  const endpoint = '/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php';
  for (const status of [400, 403, 503, 500, 0]) {
    displayed = '';
    hook({}, {status, responseText: '<script>synthetic-secret</script>'}, {type: 'POST', url: origin + endpoint});
    assert.ok(displayed.includes('secretaria@prisma.cat')); ++checks;
    assert.ok(displayed.includes('No tornis a enviar')); ++checks;
    assert.ok(!displayed.includes('synthetic-secret') && !displayed.includes('https://')); ++checks;
    assert.equal(displayed.includes('recarregar'), status !== 400 && status !== 403); ++checks;
  }
  for (const settings of [
    {type: 'GET', url: origin + endpoint},
    {type: 'POST', url: origin + '/ajax/enviarInscripcioTastet.php'},
    {type: 'POST', url: 'https://untrusted.invalid' + endpoint},
    {type: 'POST', url: origin + '/ajax/mostrar_header_2.php'},
  ]) {
    displayed = 'unchanged';
    hook({}, {status: 500}, settings);
    assert.equal(displayed, 'unchanged'); ++checks;
  }
  displayed = '';
  hook({}, {status: 503}, {type: 'post', url: endpoint});
  assert.ok(displayed.includes('repetir només la consulta')); ++checks;
}
console.log(`UC-108 recovery PASS: ${checks}/${checks} (actual inline JS; DOM/AJAX double)`);
