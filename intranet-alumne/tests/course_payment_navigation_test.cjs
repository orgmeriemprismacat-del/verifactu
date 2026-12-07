'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');
let pass = 0;
function element() {
  return {children: [], dataset: {}, appendChild(child) {this.children.push(child);},
    setAttribute(key, value) {this[key] = value;}, prepend(child) {this.children.unshift(child);},
    querySelector(selector) {
      return this.children.find(c => selector.includes('data-uc106') && (c['data-uc106-navigation'] || c['data-uc106-secretary-navigation'])) || null;
    }, remove() {this.removed = true;}};
}
async function student({configured, contextOk = true, contextOrigin = 'https://pay-dev.prisma.cat', failContext = false} = {}) {
  const container = element(); let click, mutation, calls = [], destination;
  const doc = {
    body: {dataset: configured ? {payOrigin: configured} : {}}, currentScript: {src:'https://campus-dev.example.test/intranet-alumnes/js/course-payment.js'},
    documentElement: {}, querySelector(selector) {return selector === '#content-page' ? container : null;},
    createElement: element, getElementById() {return {textContent:''};}, addEventListener(type, fn) {if(type==='click')click=fn;}
  };
  const source=fs.readFileSync(path.join(__dirname,'../js/course-payment.js'),'utf8');
  vm.runInNewContext(source, {document:doc, URL, MutationObserver:class {constructor(fn){mutation=fn;}observe(){}},
    window:{location:{assign(url){destination=url;}},alert(){}},
    fetch:async function(url) {
      calls.push(url.href);
      if(url.pathname.endsWith('contextPagament.php')) {
        if(failContext)throw new Error('network');
        return {ok:contextOk,async json(){return {ok:contextOk,payOrigin:contextOrigin};}};
      }
      return {ok:true,async json(){return {ok:true,url:'https://pay-dev.prisma.cat/pagament/#v1.201.101.9999999999.'+'a'.repeat(43)};}};
    }
  });
  assert.equal(container.children.length,1);++pass;
  assert.equal(container.children[0].children[0].href,'https://campus-dev.example.test/intranet-alumnes/pagaments-cursos.php');++pass;
  mutation();assert.equal(container.children.length,1);++pass;
  const button={id:'pay-201-I',dataset:{},disabled:false};
  const event={target:{closest(){return button;}},preventDefault(){},stopImmediatePropagation(){}};
  await click(event);
  return {calls,destination,async again(){await click(event);return calls;}};
}
(async()=>{
  let result=await student();
  assert.equal(result.calls.length,2);++pass;
  assert.ok(result.calls[0].endsWith('/ajax/cursos/contextPagament.php'));++pass;
  assert.ok(result.calls[1].endsWith('/ajax/cursos/obtenirUrlPagament.php?idPag=201'));++pass;
  assert.ok(result.destination.startsWith('https://pay-dev.prisma.cat/pagament/#v1.201.101.'));++pass;
  assert.equal((await result.again()).length,3,'origin capability cached within page');++pass;
  result=await student({configured:'https://pay-dev.prisma.cat'});assert.equal(result.calls.length,1);++pass;
  for(const options of [{contextOk:false},{failContext:true},{contextOrigin:'https://pay-dev.prisma.cat.evil.test'}]) {
    result=await student(options);assert.equal(result.destination,undefined);++pass;assert.equal(result.calls.length,1);++pass;
  }
  let mutation;const panel=element();const field={textContent:'101'};const modal=element();
  modal.querySelector=selector=>selector==='#id-insc'?field:selector==='#dades-pagament'?panel:panel.children.find(c=>c['data-uc106-secretary-navigation']&&!c.removed)||null;
  const document={currentScript:{src:'https://intranet-dev.example.test/js/uc106-course-payment-navigation.js'},documentElement:{},
    querySelector(){return modal;},createElement:element,addEventListener(){}};
  vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../intranet/js/uc106-course-payment-navigation.js'),'utf8'),
    {document,URL,MutationObserver:class{constructor(fn){mutation=fn;}observe(){}}});
  assert.equal(panel.children.length,1);++pass;
  assert.equal(panel.children[0].href,'https://intranet-dev.example.test/enllac-pagament-curs.php?idInsc=101');++pass;
  field.textContent='102';mutation();assert.ok(panel.children[0].href.endsWith('idInsc=102'));++pass;
  mutation();assert.equal(panel.children.length,1);++pass;
  field.textContent='102&username=other';mutation();assert.equal(panel.children[0].removed,true);++pass;
  console.log(`UC106 navigation adapters: ${pass} PASS / 0 FAIL (DOM/fetch fixtures, no browser)`);
})().catch(error=>{console.error(error);process.exitCode=1;});
