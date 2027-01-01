'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const read=f=>fs.readFileSync(path.join(__dirname,'../public/js1619773569',f),'utf8');
const view='a'.repeat(32),url='/respostaRetornPagament.php?kind=recipient&view='+view;
function fixture(search,payment,reject=false){
 const make=()=>({textContent:'',hidden:true,disabled:false,setAttribute(k,v){this[k]=v},removeAttribute(k){delete this[k]},addEventListener(k,v){this[k]=v}});
 const el={};for(const k of ['h1','.prisma-course-return-message','.prisma-course-return-advice','.prisma-course-return-progress','.prisma-course-return-contact','.prisma-course-return-document-note','#pay-return-continue'])el[k]=make();
 const panel=make();panel.querySelector=k=>el[k];panel.getAttribute=()=> 'shared';
 const status=make();status.querySelector=k=>el[k];const nodes={'pay-course-return-status':panel,'recipient-payment-status':status,'recipient-payment-refresh':make(),'recipient-summary':make(),'recipient-paid':make(),'recipient-pending':make()};
 const calls=[],timers=new Map();let seq=0;
 const root={location:{hostname:'pay.prisma.cat',search},document:{getElementById:k=>nodes[k],addEventListener(){},hidden:false},AbortController,addEventListener(){},setTimeout(fn){timers.set(++seq,fn);return seq},clearTimeout(k){timers.delete(k)},fetch:async(u,o)=>{calls.push({u,o});if(reject)throw Error('network');return {ok:true,json:async()=>({ok:true,payment})}}};
 const context={window:root,URLSearchParams,Date};vm.runInNewContext(read('pay-return-ui.js'),context);vm.runInNewContext(read('pay-recipient-return.js'),context);
 return {el,nodes,calls,timers};
}
const flush=()=>new Promise(r=>setImmediate(r));
(async()=>{
 const confirmed=fixture('?view='+view,{status:'CONFIRMED',document_status:'READY',summary:{paid:'60.00',pending:'0.00'},return_url:url,uuid_payment:'private'});
 await flush();assert.equal(confirmed.calls.length,1);assert.equal(confirmed.calls[0].u,'/ajax/consultar_estat_pagament_receptor.php?view='+view); assert.equal(confirmed.calls[0].o.method,'GET');assert.equal(confirmed.calls[0].o.redirect,'error');
 assert.equal(confirmed.el.h1.textContent,'El pagament s’ha registrat correctament');assert.match(confirmed.el['.prisma-course-return-document-note'].textContent,/Pot trigar aproximadament 5 minuts/);assert.equal(confirmed.nodes['recipient-paid'].textContent,'60,00 €');assert.equal(confirmed.nodes['recipient-pending'].textContent,'0,00 €');assert.equal(confirmed.el['#pay-return-continue'].hidden,false);
 for(const state of ['PENDING','PROCESSING','REVIEW','REJECTED','CANCELLED']){
  const f=fixture('?view='+view,{status:state,document_status:'NOT_CHECKED',return_url:url});await flush();assert.equal(f.calls.length,1);assert.equal(f.el['#pay-return-continue'].hidden,true,state);assert.notEqual(f.el.h1.textContent,'El pagament s’ha registrat correctament');
 }
 const cancelled=fixture('?view='+view,{status:'REVIEW',document_status:'NOT_CHECKED',return_state:'BANK_CANCELLED',return_url:url});await flush();assert.equal(cancelled.el.h1.textContent,'Has cancel·lat el pagament');assert.equal(cancelled.el['#pay-return-continue'].hidden,false);
 for(const q of ['', '?view='+view+'&idpag=1','?view='+view+'&view='+view]){const f=fixture(q,{status:'CONFIRMED'});await flush();assert.equal(f.calls.length,0);assert.equal(f.el['#pay-return-continue'].hidden,true)}
 const f=fixture('?view='+view,null,true);await flush();assert.match(f.el.h1.textContent,/No podem consultar/);assert.equal(f.el['#pay-return-continue'].hidden,true);console.log('PASS UC088 recipient return: confirmation, exact amounts, shared status, retry gating, privacy and failure (no network)');
})().catch(e=>{console.error(e);process.exitCode=1});
