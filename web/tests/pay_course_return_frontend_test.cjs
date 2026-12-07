'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const vm = require('node:vm');
const source = fs.readFileSync(sourcePath(path.join(__dirname,'../js1619773569/pay-course-return.js')),'utf8');
const privacy = fs.readFileSync(sourcePath(path.join(__dirname,'../js1619773569/pay-browser-privacy.js')),'utf8');
const view = '0123456789abcdef0123456789abcdef';
let cases=0;

// The checked-in PAY private runtime is a deployable copy, not a second
// implementation. An updated WEB source alone must never pass this test.
const mirrorRoot = path.resolve(__dirname, '../../sif/private/checkout-release');
const mirrorManifest = JSON.parse(fs.readFileSync(path.join(mirrorRoot, 'release-manifest.json'), 'utf8'));
assert.equal(mirrorManifest.environment, 'development');
const returnMirrorFiles = [
    'respostaOkPagamentAutomatic.php',
    'respostaKoPagamentAutomatic.php',
    'js1619773569/pay-course-return.js',
    'css1619773569/mostrarRespostaOkPagamentAutomatic.min.css',
    'css1619773569/mostrarRespostaKoPagamentAutomatic.min.css',
];
for (const relative of returnMirrorFiles) {
    const sourceBytes = fs.readFileSync(path.join(__dirname, '../public', relative));
    const privateBytes = fs.readFileSync(path.join(mirrorRoot, relative));
    assert.ok(sourceBytes.equals(privateBytes), 'PAY private checkout is stale: ' + relative);
    const entries = mirrorManifest.files.filter(item => item.path === relative);
    assert.equal(entries.length, 1, 'Expected one private release hash: ' + relative);
    assert.equal(entries[0].sha256, crypto.createHash('sha256').update(privateBytes).digest('hex'),
        'Stale private release hash: ' + relative);
    cases++;
}

class Element {
    constructor(tag){this.tag=tag;this.children=[];this.textContent='';this.events={};this.hidden=false;this.disabled=false;this.attrs={};}
    setAttribute(k,v){this.attrs[k]=v;}
    appendChild(node){this.children.push(node);}
    addEventListener(event,fn){this.events[event]=fn;}
}
function fixture(search='?view='+view, route='/respostaOkPagamentAutomatic.php',host='pay-dev.prisma.cat') {
    const title=new Element('h1'), text=new Element('p'), panel=new Element('div');
    const advice=new Element('p'),progress=new Element('p'),contact=new Element('p'),retry=new Element('button'),documentNote=new Element('p');
    const nodes={'h1':title,'.prisma-course-return-message':text,
        '.prisma-course-return-advice':advice,'.prisma-course-return-progress':progress,
        '.prisma-course-return-contact':contact,'#pay-course-return-retry':retry,
        '.prisma-course-return-document-note':documentNote};
    panel.querySelector=key=>nodes[key]||null;
    const timers=new Map(),events={},documentEvents={},requests=[];let seq=0,now=0;
    class FakeDate extends Date{static now(){return now;}}
    const window={location:{hostname:host,pathname:route,search,hash:''},
        document:{getElementById:()=>panel,createElement:tag=>new Element(tag),hidden:false,
            addEventListener:(key,fn)=>{documentEvents[key]=fn;}},
        setTimeout:(fn,ms)=>{timers.set(++seq,{fn,ms});return seq;},clearTimeout:id=>timers.delete(id),
        addEventListener:(key,fn)=>{events[key]=fn;},AbortController,
        fetch:(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject}))};
    vm.runInNewContext(source,{window,URLSearchParams,Date:FakeDate});
    return {window,title,text,panel,timers,events,documentEvents,requests,
        retry:()=>retry,advance:ms=>{now+=ms;}};
}
function documentNoteOf(f){return f.panel.querySelector('.prisma-course-return-document-note');}
const flush=()=>new Promise(resolve=>setImmediate(resolve));
async function answer(f,state,index=f.requests.length-1,override={}) {
    f.requests[index].resolve({ok:true,status:200,json:async()=>({ok:true,payment:{status:state,document_status:'NOT_CHECKED',secret:'PII_CANARY',...override}})});
    await flush();
}
function poll(f){const entry=[...f.timers.entries()].find(([,t])=>t.ms<10000);assert.ok(entry);f.timers.delete(entry[0]);f.advance(entry[1].ms);entry[1].fn();}
(async()=>{
    for(const route of ['/respostaOkPagamentAutomatic.php','/respostaKoPagamentAutomatic.php']) {
        const f=fixture('?view='+view,route);
        await answer(f,'PENDING');assert.match(f.title.textContent,/confirmant/);assert.equal(f.panel.attrs['data-payment-status'],'PENDING');assert.equal(documentNoteOf(f).hidden,true);poll(f);
        await answer(f,'PROCESSING');assert.match(f.title.textContent,/confirmant/);assert.equal(f.panel.attrs['data-payment-status'],'PROCESSING');assert.equal(documentNoteOf(f).hidden,true);poll(f);
        await answer(f,'CONFIRMED');assert.match(f.title.textContent,/registrat correctament/);
        assert.match(f.text.textContent,/Hem confirmat el cobrament/);
        assert.equal(documentNoteOf(f).textContent,'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.');
        assert.doesNotMatch(documentNoteOf(f).textContent,/PDF|SIF|enviat/);
        assert.equal(documentNoteOf(f).hidden,false);
        assert.equal(f.timers.size,0);assert.equal(f.retry().hidden,true);
        for(const r of f.requests){assert.equal(r.url,'/ajax/consultar_estat_pagament_curs.php?view='+view);assert.equal(r.options.method,'GET');assert.equal(r.options.credentials,'same-origin');assert.equal(r.options.redirect,'error');assert.equal(r.options.body,undefined);}
        assert.doesNotMatch(f.text.textContent,/PII_CANARY/);cases++;
    }
    for(const state of ['REJECTED','REVIEW','CANCELLED']) {
        const f=fixture();await answer(f,state);assert.equal(f.requests.length,1);assert.equal(f.timers.size,0);assert.equal(f.retry().hidden,state!=='REVIEW');assert.equal(documentNoteOf(f).hidden,true);assert.equal(documentNoteOf(f).textContent,'');cases++;
    }
    for(const code of [400,401,403,404,409,410,422]) {
        const f=fixture();f.requests[0].resolve({ok:false,status:code});await flush();
        assert.equal(f.retry().hidden,true);assert.match(f.text.textContent,/caducat/);assert.equal(f.requests.length,1);cases++;
    }
    for(const code of [408,429,500,502,503,504]) {
        const f=fixture();f.requests[0].resolve({ok:false,status:code});await flush();
        assert.equal(f.retry().hidden,false);f.retry().events.click();f.retry().events.click();
        assert.equal(f.requests.length,2);await answer(f,'CONFIRMED');cases++;
    }
    for(const fault of ['network','json','unknown','shape']) {
        const f=fixture();
        if(fault==='network')f.requests[0].reject(new Error('SECRET_CANARY'));
        else if(fault==='json')f.requests[0].resolve({ok:true,json:async()=>{throw Error('PII_CANARY');}});
        else await answer(f,fault==='unknown'?'PAID':'CONFIRMED',0,fault==='shape'?{document_status:'AVAILABLE'}:{});
        await flush();assert.equal(f.retry().hidden,false);assert.doesNotMatch(f.text.textContent,/CANARY|confirmat/);assert.equal(f.requests.length,1);cases++;
    }
    for(const search of ['', '?view=wrong','?view[]='+view,'?view='+view+'&view='+view]) {
        const f=fixture(search);assert.equal(f.requests.length,0);cases++;
    }
    const wrongHost=fixture('?view='+view,undefined,'www.prisma.cat');assert.equal(wrongHost.requests.length,0);cases++;
    {
        const f=fixture();
        for(let i=0;i<24;i++){
            await answer(f,'PENDING');
            if (!f.retry().hidden) break;
            poll(f);
        }
        assert.match(f.title.textContent,/Encara/);
        assert.equal(f.timers.size,0);assert.equal(f.retry().hidden,false);cases++;
    }
    {
        const f=fixture();f.events.pagehide();assert.equal(f.requests[0].options.signal.aborted,true);
        f.events.pageshow({persisted:true});assert.equal(f.requests.length,2);
        await answer(f,'CONFIRMED',1);await answer(f,'REJECTED',0);
        assert.match(f.title.textContent,/registrat correctament/);cases++;
    }
    {
        const f=fixture();
        await answer(f,'PROCESSING');
        const initial=f.requests.length;
        f.window.document.hidden=true;
        f.documentEvents.visibilitychange();
        assert.equal(f.timers.size,0);
        f.window.document.hidden=false;
        f.documentEvents.visibilitychange();
        assert.equal(f.requests.length,initial+1);
        await answer(f,'CONFIRMED');
        assert.match(f.title.textContent,/registrat correctament/);
        assert.equal(f.timers.size,0);
        cases++;
    }
    for(const [query,expected] of [['?view='+view,'?view='+view],['?order=BUSINESS&view='+view,'?view='+view],['?view='+view+'&view='+view,''],['?view[]=x','']]) {
        let rewritten;const location={pathname:'/respostaKoPagamentAutomatic.php',search:query,hash:'#ACCESS_TOKEN'};
        vm.runInNewContext(privacy,{window:{location,history:{replaceState:(_,__,value)=>{rewritten=value;}}},URLSearchParams});
        assert.equal(rewritten,location.pathname+expected);assert.doesNotMatch(rewritten,/BUSINESS|ACCESS_TOKEN/);cases++;
    }
    console.log(JSON.stringify({ok:true,cases,real_browser:false,network:false,payment_posts:0}));
})().catch(error=>{console.error(error);process.exitCode=1;});
