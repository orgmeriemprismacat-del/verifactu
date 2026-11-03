#!/usr/bin/env node
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const {sourcePath}=require('./support/source-tree.cjs');
const root=path.resolve(__dirname,'../..');
const source=fs.readFileSync(sourcePath(path.join(root,
  'web/public/js1619773569/mostrarDescompteGrup.min.js')),'utf8');
const first=source.indexOf('function tipusDocumentContacte() {');
const lastStart=source.indexOf('function mostrarDocumentacio(id) {',first);
const last=source.indexOf('\nfunction ',lastStart+10);
assert.ok(first>0 && lastStart>first && last>lastStart);
const funcs=source.slice(first,last);
assert.match(source,/paisEmissorPersonaContacte = 'ES'/);
assert.match(source,/contacteDocumentId = 'doc-dni'/);
assert.match(source,/pais_emissor_document: paisEmissorPersonaContacte/);
assert.match(source,/if \(pagina !== 3\) return/);
const state={label:'',html:'',number:'',issuer:'',readonly:false,error:''};
const jQuery=selector=>{
  if(selector==='#doc .element-selected')return{text:x=>{state.label=x}};
  if(selector==='#input_doc')return{html:x=>{state.html=x}};
  if(selector==='#input_doc input')return{
    val:x=>x===undefined?state.number:(state.number=x)
  };
  if(selector==='#contact-issuer-country')return{
    val:x=>x===undefined?state.issuer:(state.issuer=x,{
      prop:(name,val)=>{assert.equal(name,'readonly');state.readonly=val}
    }),
    prop:(name,val)=>{assert.equal(name,'readonly');state.readonly=val},
    attr:key=>key==='data-uc087-issuer-countries'?'ES FR DE':undefined
  };
  if(selector==='#contact-issuer-error')return{text:x=>{state.error=x}};
  throw new Error('Unexpected selector: '+selector);
};
const ctx={
  pagina:3,tipusInsc:'grup',contacteDocumentId:'doc-dni',
  dniPersonaContacte:'12345678Z',paisEmissorPersonaContacte:'ES',
  $:jQuery,eliminarError:()=>{},mostrarError:()=>{},
  validarDocumentGrup:(number,type,country,countries)=>
    countries.includes(country) && (type==='PASSAPORT'?number.length>=3:true) ? '' : 'Indica el país emissor del document',
  validarCif:()=>'',console
};
vm.createContext(ctx);
vm.runInContext(funcs,ctx,{timeout:1000});
vm.runInContext("mostrarDocumentacio('doc-dni')",ctx);
assert.equal(state.label,'DNI / NIF');
assert.equal(state.issuer,'ES');assert.equal(state.readonly,true);
assert.equal(state.number,'12345678Z');
vm.runInContext("mostrarDocumentacio('doc-nie')",ctx);
assert.equal(state.label,'NIE');
assert.equal(state.issuer,'ES');assert.equal(state.number,'');
vm.runInContext("mostrarDocumentacio('doc-passaport')",ctx);
assert.equal(state.label,'Passaport');assert.equal(state.issuer,'');
assert.equal(state.readonly,false);assert.equal(state.number,'');
assert.match(state.html,/id='pass'/);
state.number='AB-1234';state.issuer='FR';
assert.equal(vm.runInContext('validarDocumentContacte()',ctx),'');
assert.equal(vm.runInContext('tipusDocumentContacte()',ctx),'PASSAPORT');
ctx.pagina=4;vm.runInContext("mostrarDocumentacio('doc-altre')",ctx);
assert.equal(state.label,'Passaport','student step must not change contact fields');
assert.equal(vm.runInContext('tipusDocumentContacte()',ctx),'PASSAPORT');
console.log('UC118 typed contact UI: PASS (client simulation; no HTTP/DB/payment)');
