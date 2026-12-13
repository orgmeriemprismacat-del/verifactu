'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/js/registre-accessos.js'), 'utf8');
const old = ['0', '2026-11-12', '2026-12-11'];
const rolled = ['0', '2026-11-13', '2026-12-12'];
function panel(values, unavailable = false) {
    const fields = values && Object.fromEntries(['user','from','to'].map((n,i)=>[n,{value:values[i]}]));
    const nodes = {
        'presence-refresh-status': {textContent:''},
        'presence-results': {dataset: unavailable ? {presenceUnavailable:'1'} : {},textContent:'result'},
        'presence-filters': fields ? {elements:{namedItem:n=>fields[n]},contains:n=>Object.values(fields).includes(n)} : null
    };
    nodes['presence-panel'] = {nodes};
    return nodes;
}
function harness(initial = old) {
    let nodes = panel(initial, !initial), now = 0, tick, response, incoming, calls = 0;
    const document = {visibilityState:'visible',activeElement:null,getElementById:id=>nodes[id],addEventListener(){}};
    function wire() {
        nodes['presence-panel'].replaceWith = next=>{nodes=next.nodes;wire();};
        nodes['presence-results'].replaceWith = next=>{nodes['presence-results']=next;wire();};
    }
    wire();
    vm.runInNewContext(source, {document, location:{href:'https://intranet-dev.prisma.cat/developer/registre-accessos/'}, URL, AbortController,
        Date:{now:()=>now}, setInterval:fn=>{tick=fn;}, setTimeout:()=>0, clearTimeout(){},
        DOMParser:class {parseFromString(){return {getElementById:id=>incoming[id]};}},
        fetch:async url=>{calls++;assert.equal(url.searchParams.get('fragment'),'1');return {status:response,ok:response===200,text:async()=>''};}});
    return {document, get nodes(){return nodes;}, get calls(){return calls;}, async refresh(status=200, values=rolled, unavailable=false){response=status;incoming=panel(values,unavailable);now+=60000;await tick();}};
}
(async()=>{
    const a=harness(); await a.refresh(); assert.equal(a.nodes['presence-filters'].elements.namedItem('to').value,rolled[2]);
    const b=harness(); const edited=b.nodes['presence-filters']; edited.elements.namedItem('user').value='8'; await b.refresh(); assert.equal(b.nodes['presence-filters'],edited); assert.equal(edited.elements.namedItem('user').value,'8');
    const c=harness(); const focused=c.nodes['presence-filters']; c.document.activeElement=focused.elements.namedItem('to'); await c.refresh(); assert.equal(c.nodes['presence-filters'],focused); c.document.activeElement=null; await c.refresh(); assert.equal(c.nodes['presence-filters'].elements.namedItem('to').value,rolled[2]);
    const d=harness(null); await d.refresh(); assert.ok(d.nodes['presence-filters']);
    const e=harness(); await e.refresh(400); assert.match(e.nodes['presence-refresh-status'].textContent,/interval ja no és vàlid/); assert.match(e.nodes['presence-results'].textContent,/No es pot confirmar/); await e.refresh(); assert.equal(e.calls,1);
    const f=harness(); await f.refresh(503); assert.match(f.nodes['presence-results'].textContent,/No es pot confirmar/); await f.refresh(); assert.equal(f.calls,2); assert.equal(f.nodes['presence-filters'].elements.namedItem('to').value,rolled[2]);
    const g=harness(); await g.refresh(200,rolled,true); assert.match(g.nodes['presence-results'].textContent,/No es pot confirmar/); await g.refresh(); assert.equal(g.calls,2);
    const h=harness(); await h.refresh(403); await h.refresh(); assert.equal(h.calls,1);
    console.log('8 presence refresh scenarios OK (simulated DOM and HTTP)');
})().catch(error=>{console.error(error);process.exitCode=1;});
