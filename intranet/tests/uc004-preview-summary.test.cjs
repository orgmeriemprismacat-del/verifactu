'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/js/alumnes-genera-factura-abans-pagar.js'), 'utf8');
class Node {
    constructor(markup) { this.markup=markup; this.children=[]; this.value=''; this.attrs={}; }
    addClass(value) { this.className=value; return this; }
    attr(key,value) { this.attrs[key]=value; return this; }
    append(...children) { this.children.push(...children); return this; }
    text(value) { this.value=value; return this; }
    flatten() { return this.value+this.children.map(n=>n.flatten()).join(''); }
}
const ctx=vm.createContext({$:value=>typeof value==='function'?undefined:new Node(value), window:{addEventListener(){}}, document:{}});
vm.runInContext(source,ctx);
const billing={name:'Entitat de prova',nif:'12345678Z',address:'Carrer de prova 1',cp:'08001',city:'Barcelona',province:'Barcelona',country:'ES',email:'qa@example.invalid'};
test('summary shows fiscal identity and only three right-column facts; no visible column titles',()=>{
    const response={e_fact:0,selection:{count:3},lines:[{}],totals:{iva_regim:'EXEMPT',exemption_reason:'E1'}};
    const previous=JSON.stringify({billing,response});
    const summary=ctx.renderUc004PreviewIdentity(billing,response,{});
    assert.equal(summary.children.length,2);
    const [left,right]=summary.children;
    assert.deepEqual(left.children.map(n=>n.flatten()),['Entitat de prova','12345678Z','Carrer de prova 1, 08001 Barcelona','Barcelona · ES']);
    assert.deepEqual(right.children.map(n=>n.flatten()),['Factura electrònica: No','Inscripcions: 3','Correu de contacte: qa@example.invalid']);
    assert.doesNotMatch(summary.flatten(),/Receptor fiscal|Dades de la factura|Línies|Règim IVA|Exempció/);
    assert.equal(JSON.stringify({billing,response}),previous);
});
test('electronic choice, missing contact and address, and invoice-only provenance remain accurate',()=>{
    const response={e_fact:1,selection:{count:1}};
    const result=ctx.renderUc004PreviewIdentity({name:'Entitat',country:'FR'},response,{});
    assert.deepEqual(result.children[1].children.map(n=>n.flatten()),['Factura electrònica: Sí','Inscripcions: 1','Correu de contacte: No indicat']);
    assert.equal(result.children[0].children[2].flatten(),'');
    assert.equal(result.children[0].children[3].flatten(),'FR');
    const contact=ctx.renderUc004PreviewIdentity(billing,response,{responsible_contact_source:'OPERATOR_DECLARED'});
    assert.equal(contact.children[1].children[2].flatten(),'Correu de contacte: qa@example.invalid · Només per aquesta factura');
});
