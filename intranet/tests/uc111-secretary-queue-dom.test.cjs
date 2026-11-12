'use strict';
// DOM integration fallback for environments that cannot launch a browser.
// npm dependency: jsdom. All requests use synthetic responses; no live service.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');
const source = fs.readFileSync(path.join(__dirname, '../public/js/uc111-secretaria.js'), 'utf8');
const actor='c'.repeat(64), csrf='a'.repeat(64), storageKey='uc111:secretaria:'+actor;
let passed=0;
const check=(actual,expected,label)=>{ assert.deepEqual(actual,expected,label); ++passed; };
async function until(fn) {
    for(let i=0;i<100;++i) { if(fn())return; await new Promise(resolve=>setTimeout(resolve,5)); }
    throw new Error('Timed out waiting for DOM state');
}
function fixture(options={}, previous=null) {
    const state=previous || {legacy:0,calls:[],reads:[],store:new Map()};
    const dom=new JSDOM(`<!doctype html><meta name="csrf-token-validar-docent-novell" content="${csrf}">
        <section id="uc111-secretaria" data-actor-scope="${actor}" data-can-write="${options.readOnly?'0':'1'}">
        <button id="uc111-carregar">Actualitzar</button><button id="uc111-seguents" hidden>Següents</button>
        <output id="uc111-cua-estat"></output><ul id="uc111-cua"></ul><ul id="uc111-reintents" hidden></ul>
        <form id="uc111-consulta"><input id="uc111-id"><button>Consultar</button></form><output id="uc111-resum"></output>
        <div id="uc111-decisio" hidden><select id="uc111-sentit"><option value="">Selecciona</option><option value="1">Aprovar</option><option value="0">Denegar</option></select>
        <input id="uc111-acreditacio" type="checkbox"><button id="uc111-confirmar">Registrar decisió</button></div>
        <output id="uc111-missatge"></output></section>`,{url:'https://intranet-dev.prisma.cat/',runScripts:'outside-only'});
    const {window}=dom, $=selector=>window.document.querySelector(selector);
    Object.defineProperty(window,'sessionStorage',{value:{
        getItem(key){return state.store.get(key)||null;},
        setItem(key,value){if(options.noStorage)throw new Error('storage unavailable');state.store.set(key,value);}
    }});
    const entry=(id='7')=>({id_insc:id,name:id==='8'?'Duplicat':'<img src=x onerror=alert(1)>',course:'JASOM',edition:'2026-NOV',
        legacy_status:id==='8'?null:state.legacy,state:id==='8'?'REVIEW_REQUIRED':state.legacy===0?'PENDING':state.legacy===1?'VALIDATED':'REJECTED',
        record_unambiguous:id!=='8',can_start_decision:id!=='8'&&state.legacy===0});
    window.fetch=async(url,request)=>{
        const body=Object.fromEntries(new URLSearchParams(String(request.body)));
        if(url.endsWith('uc111NoviceQueue.php')) {
            state.reads.push({body,request});
            const result=body.action==='detail'?{entry:entry(body.idInsc)}:{entries:[...(state.legacy===0?[entry()]:[]),entry('8')],has_more:false,next_after:null};
            return {ok:true,json:async()=>({ok:true,result,can_decide:true})};
        }
        assert.ok(url.endsWith('sendMsgValidatProfessorNovell.php'),'only intended novice route');
        state.calls.push(body);state.legacy=body.verificat==='1'?1:2;
        if(options.failFirst&&state.calls.length===1)return {ok:false,json:async()=>({ok:false})};
        if(options.delay)await new Promise(resolve=>setTimeout(resolve,20));
        return {ok:true,json:async()=>({ok:true,idInsc:options.mismatch?'999':body.idInsc,requestId:body.requestId,
            status:state.calls.length>1?'ALREADY_APPLIED':'APPLIED',notification_queued:true})};
    };
    window.eval(source);
    return {dom,window,$,state};
}
async function choose(f,value='1') {
    await until(()=>f.$('#uc111-cua button'));
    f.$('#uc111-cua button').click();
    await until(()=>!f.$('#uc111-decisio').hidden);
    f.$('#uc111-sentit').value=value;f.$('#uc111-acreditacio').checked=true;
}
(async()=>{
    let f=fixture({failFirst:true});
    await choose(f);
    check(f.$('#uc111-cua img'),null,'untrusted name is text only');
    check(f.state.reads[0].body.csrfToken,csrf,'dedicated novice token');
    check(f.state.reads[0].request.headers['X-Requested-With'],'XMLHttpRequest','same-origin AJAX marker');
    f.$('#uc111-confirmar').click();
    await until(()=>f.$('#uc111-missatge').textContent.includes('No s’ha pogut confirmar'));
    check(f.state.calls.length,1,'one initial decision');
    check(f.$('#uc111-sentit').disabled,true,'ambiguous decision locked');
    check(JSON.parse(f.state.store.get(storageKey))['7'].requestId,f.state.calls[0].requestId,'preserved request identity');
    check(f.state.calls[0].responseFormat,'json','structured correlated success requested');
    const saved=f.state;f.dom.window.close();f=fixture({},saved);
    await until(()=>f.$('#uc111-reintents button')&&f.$('#uc111-cua button'));
    check(f.window.document.querySelectorAll('#uc111-cua button').length,1,'committed WEB row no longer in pending queue');
    f.$('#uc111-reintents button').click();
    await until(()=>!f.$('#uc111-decisio').hidden);
    check(f.$('#uc111-sentit').value,'1','reload restores original direction');
    f.$('#uc111-acreditacio').checked=true;f.$('#uc111-confirmar').click();
    await until(()=>f.$('#uc111-missatge').textContent.includes('Decisió registrada'));
    check(f.state.calls.length,2,'explicit recovery attempt');
    check(f.state.calls[1].requestId,f.state.calls[0].requestId,'same id after reload/finalized WEB state');
    check(f.state.calls[1].verificat,f.state.calls[0].verificat,'same decision after reload');
    check(JSON.parse(f.state.store.get(storageKey))['7']||null,null,'durable completion clears recovery');
    f.$('#uc111-cua button').click();
    await until(()=>f.$('#uc111-resum').textContent.includes('Cal revisar'));
    check(f.$('#uc111-decisio').hidden,true,'ambiguous record has no decision controls');f.dom.window.close();

    f=fixture({readOnly:true});
    await until(()=>f.$('#uc111-cua button'));f.$('#uc111-cua button').click();
    await until(()=>f.$('#uc111-resum').textContent.includes('JASOM'));
    check(f.$('#uc111-decisio').hidden,true,'READ-only staff cannot decide');
    f.$('#uc111-confirmar').click();check(f.state.calls.length,0,'synthetic click does not bypass READ UI guard');f.dom.window.close();

    f=fixture({mismatch:true});await choose(f,'0');f.$('#uc111-confirmar').click();
    await until(()=>f.$('#uc111-missatge').textContent.includes('confirmació rebuda és incompleta'));
    check(Object.keys(JSON.parse(f.state.store.get(storageKey))).length,1,'mismatched success cannot clear pending');
    check(f.$('#uc111-sentit').disabled,true,'mismatched success leaves decision locked');f.dom.window.close();

    f=fixture({noStorage:true});await choose(f);f.$('#uc111-confirmar').click();
    await until(()=>f.$('#uc111-missatge').textContent.includes('no pot conservar'));
    check(f.state.calls.length,0,'no mutation without durable local request identity');f.dom.window.close();

    f=fixture({delay:true});await choose(f);f.$('#uc111-confirmar').click();f.$('#uc111-confirmar').click();
    await until(()=>f.$('#uc111-missatge').textContent.includes('Decisió registrada'));
    check(f.state.calls.length,1,'double click cannot duplicate decision request');f.dom.window.close();
    process.stdout.write(`PASS ${passed} UC111 DOM integration assertions (jsdom, synthetic API; no browser/live services)\n`);
})().catch(error=>{console.error(error);process.exitCode=1;});
