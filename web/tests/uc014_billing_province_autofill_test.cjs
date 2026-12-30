'use strict';
// UC014: browser-local postcode suggestion must never overwrite fiscal edits.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const provinceApi = require(sourcePath(path.join(root,'web/js1619773569/prisma-fiscal-province.js')));
const script = fs.readFileSync(sourcePath(path.join(root,
  'web/js1619773569/pay-billing-confirmation-shell.js')), 'utf8');
const mirror = fs.readFileSync(path.join(root,
  'sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js'), 'utf8');
assert.equal(script, mirror, 'WEB and PAY tracked copies must match');
function field(value) {
  return {value:value || '',listeners:{},hidden:false,
    addEventListener(name,fn){this.listeners[name]=fn;},removeAttribute(){},
    setAttribute(){},focus(){},checkValidity(){return true;}};
}
function scenario(cp,country,province) {
  const postal = field(cp), nation = field(country), region = field(province);
  const rendered = {textContent:province || 'Pendent de completar'};
  const warning = {hidden:false};
  const notice = {hidden:false,querySelectorAll(){return [warning];}};
  const summary = {hidden:true};
  const editor = {hidden:false,inert:false,addEventListener(){}};
  const toggle = {hidden:true,setAttribute(){},addEventListener(){}};
  const els = {
    '#bill-cp':postal,'#bill-country':nation,'#bill-province':region,
    '#billing-summary-province':rendered,'[data-billing-province-warning]':warning,
    '.billing-prefill-warning':notice,'#billing-initial-summary':summary,
    '#billing-editable-fields':editor,'#billing-edit-toggle':toggle,
    '#billing-edit-message':{hidden:true},'#billing-client-error':{hidden:true},
    '.billing-actions button[type="submit"]':field()
  };
  const form = {dataset:{},classList:{add(){},remove(){}},
    querySelector(selector){return els[selector] || null;},
    getAttribute(){return '0';},addEventListener(){}};
  const document = {body:{dataset:{prismaShell:'fallback'}},
    getElementById(id){return id === 'billing-edit-form' ? form : null;}};
  vm.runInNewContext(script,{document,window:{history:{length:0},PrismaFiscalProvince:provinceApi}},{timeout:1000});
  const type = (el,value) => {el.value=value;assert.equal(typeof el.listeners.input,'function');el.listeners.input();};
  return {postal,nation,region,rendered,warning,notice,summary,editor,type};
}
let s = scenario('17486','ES','');
assert.equal(s.region.value,'Girona');
assert.equal(s.region.required,true);
assert.equal(s.rendered.textContent,'Girona');
assert.equal(s.warning.hidden,true);
assert.equal(s.notice.hidden,true);
assert.equal(s.summary.hidden,false);
assert.equal(s.editor.hidden,true);
s.type(s.postal,'08001');
assert.equal(s.region.value,'Barcelona');
s.type(s.region,'Àlaba');
s.type(s.postal,'17486');
assert.equal(s.region.value,'Àlaba','manual corrections must win');
assert.equal(s.rendered.textContent,'Àlaba');
s = scenario('08001','ES','Provincia declarada');
assert.equal(s.region.value,'Provincia declarada','existing fiscal data must win');
s = scenario('1700','ES','');
assert.equal(s.region.value,'','no proposal for partial CP');
s.type(s.postal,'99999');
assert.equal(s.region.value,'','no proposal for invalid prefix');
s.type(s.postal,'17001');
assert.equal(s.region.value,'Girona');
s.type(s.nation,'FR');
assert.equal(s.region.value,'','only automatic ES proposal may be cleared');
assert.equal(s.region.required,false);
s.type(s.nation,'ES');
assert.equal(s.region.value,'Girona');
assert.equal(s.region.required,true);
s = scenario('17486','FR','');
assert.equal(s.region.value,'','no ES province in foreign addresses');
s = scenario('17486','FR','Région saisie');
assert.equal(s.region.value,'Région saisie','preserve foreign declared region');
assert.ok(!/checkout_token|billing_csrf|billing_confirmation_nonce|localStorage|sessionStorage/.test(script));
console.log('UC014 ES postal province auto-suggestion and manual override PASS');
