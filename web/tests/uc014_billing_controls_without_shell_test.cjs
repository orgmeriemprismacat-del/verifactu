'use strict';
// Contract: a failed/unconfigured generic PrisMa header/footer must not
// suppress fiscal controls. Uses a minimal DOM stub, with no PAY token,
// cookies, network, external assets or checkout side effects.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const script = fs.readFileSync(sourcePath(path.join(root,
  'web/js1619773569/pay-billing-confirmation-shell.js')), 'utf8');
const mirror = fs.readFileSync(path.join(root,
  'sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js'), 'utf8');
assert.equal(script, mirror, 'PAY mirror must match canonical fiscal UI script');
assert.ok(script.indexOf('initializeFiscalControls();') <
  script.indexOf("if (!header || !footer || document.body.dataset.prismaShell !== 'enabled') return;"),
  'critical fiscal controls must initialize before optional shared shell gate');

function scenario(shellState, errorState) {
  const eventCallbacks = {};
  const summary = {hidden:true};
  const fields = {hidden:false, addEventListener(){}};
  const toggle = {hidden:true, attributes:{}, addEventListener(type, callback){
    eventCallbacks.toggle = callback;
  }, setAttribute(k,v){this.attributes[k]=v;}};
  const message = {hidden:true, textContent:''};
  const errorBox = {hidden:true, textContent:''};
  const button = {addEventListener(type, callback){eventCallbacks[type]=callback;}};
  const form = {
    classList: {add(){}, remove(){}}, dataset:{},
    getAttribute(name){return name === 'data-billing-input-error' ? (errorState ? '1' : '0') : null;},
    querySelector(q) {
      const parts = {
        '#billing-initial-summary':summary,
        '#billing-editable-fields':fields,
        '#billing-edit-toggle':toggle,
        '#billing-edit-message':message,
        '#billing-client-error':errorBox,
        '.billing-actions button[type="submit"]':button
      };
      return parts[q] || null;
    },
    addEventListener(){}
  };
  const document = {
    body:{dataset:{prismaShell:shellState}},
    getElementById(id){return id === 'billing-edit-form' ? form : null;}
  };
  const context = {document, window:{history:{length:0}}};
  vm.runInNewContext(script, context, {timeout:1000});
  return {summary,fields,toggle,form,eventCallbacks};
}
for (const shellState of ['fallback','enabled']) {
  const normal = scenario(shellState,false);
  assert.equal(normal.summary.hidden,false,
    shellState+': summary should render even without generic header/footer');
  assert.equal(normal.fields.hidden,true,
    shellState+': editable inputs must initially be hidden');
  assert.equal(normal.toggle.hidden,false,
    shellState+': edit button should be shown after summary');
  assert.equal(normal.form.dataset.billingUiReady,'1',
    shellState+': fiscal controls must report UI initialized');
  assert.equal(typeof normal.eventCallbacks.toggle,'function');
  normal.eventCallbacks.toggle();
  assert.equal(normal.summary.hidden,true);
  assert.equal(normal.fields.hidden,false);
  const invalid = scenario(shellState,true);
  assert.equal(invalid.fields.hidden,false,
    shellState+': 422 must keep fields editable for corrections');
  assert.equal(invalid.form.dataset.billingUiReady,'1');
}
console.log('UC014 fiscal controls initialize independently from generic header/footer PASS');
