'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'public/js/sif-payment-link-admin.js'), 'utf8');
const css = fs.readFileSync(path.join(root, 'public/css/sif-payment-link-admin.css'), 'utf8');

function browser(reply) {
  const elements = new Map();
  const requests = [];
  const element = id => {
    if (!elements.has(id)) {
      elements.set(id, {
        id,
        dataset: id === 'payment-link-admin'
          ? {api:'/ajax/facturacio/sifBloquejarEnllacPagament.php', csrf:'a'.repeat(64), linkEnabled:'0'}
          : {},
        value: '',
        checked:false,
        disabled:false,
        hidden:false,
        textContent:'',
        attributes:{},
        handlers:{},
        setAttribute(key,val) { this.attributes[key] = val; },
        addEventListener(key,fn) { this.handlers[key] = fn; },
        querySelectorAll() { return []; }
      });
    }
    return elements.get(id);
  };
  element('id_insc').value = '123';
  element('idpag').value = '456';
  element('reason_code').value = 'WITHDRAWAL';
  const document = {getElementById:element};
  const fetch = async (url,options) => {
    requests.push({url,options});
    return typeof reply === 'function' ? reply(options) : reply;
  };
  vm.runInNewContext(js, {document, fetch}, {filename:'sif-payment-link-admin.js', timeout:1000});
  return {element,requests,click:async id => element(id).handlers.click()};
}

async function run() {
  assert.match(css, /\.payment-link-status\[data-state="error"\]/);
  assert.match(css, /background:#fff0ee/);
  assert.match(css, /\.payment-link-status\[data-state="success"\]/);

  const serviceError = browser({ok:false,status:503,async json() {
    return {ok:false,reference:'b'.repeat(16),
      error:'No s’ha pogut establir la comunicació amb el SIF. Referència: ' + 'b'.repeat(16)};
  }});
  await serviceError.click('preview-link');
  const status = serviceError.element('preview-result');
  assert.equal(status.dataset.state, 'error');
  assert.equal(status.attributes.role, 'alert');
  assert.match(status.textContent, /Referència: b{16}/);
  assert.equal(serviceError.requests.length,1);
  const request = serviceError.requests[0].options;
  assert.equal(request.headers['X-CSRF-Token'], 'a'.repeat(64));
  assert.equal(JSON.parse(request.body).csrf_token,'a'.repeat(64));

  const valid = browser({ok:true,status:200,async json() {
    return {ok:true, read_only:true, anchor_enrollment_id:123, idpag:456, link_blocked:false};
  }});
  await valid.click('preview-link');
  assert.equal(valid.element('preview-result').dataset.state, 'success');
  assert.equal(valid.element('preview-result').attributes.role, 'status');
  assert.equal(valid.element('confirm-link').disabled, false);

  const generic503 = browser({ok:false,status:503,async json() {
    return {ok:false,error:'Synthetic unsafe proxy payload'};
  }});
  await generic503.click('preview-link');
  assert.equal(generic503.element('preview-result').dataset.state,'error');
  assert.doesNotMatch(generic503.element('preview-result').textContent,/Synthetic/);

  const unexpected = browser({ok:false,status:503,async json() { throw new SyntaxError('invalid JSON'); }});
  await unexpected.click('preview-link');
  assert.equal(unexpected.element('preview-result').dataset.state,'error');
  assert.match(unexpected.element('preview-result').textContent,/No es pot confirmar el resultat/);

  const badInput = browser({status:200,async json(){return {ok:true};}});
  badInput.element('id_insc').value = 'invalid';
  await badInput.click('preview-link');
  assert.equal(badInput.element('preview-result').dataset.state,'error');
  assert.equal(badInput.requests.length,0);

  process.stdout.write('INTRA_PAYMENT_LINK_ALERTS PASS: 5 browser scenarios + CSS\n');
}
run().catch(error => {console.error(error);process.exitCode = 1;});
