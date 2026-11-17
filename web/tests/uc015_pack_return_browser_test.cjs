'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(sourcePath(require('node:path')).join(__dirname, '../js1619773569/pay-pack-return.js'), 'utf8');
let checks = 0;
async function run({search='?view='+ 'a'.repeat(32), result={ok:true,payment:{status:'CONFIRMED',document_status:'NOT_CHECKED'}}, http=200, fetcher=null}={}) {
  const nodes = {};
  function element(tag) {return {tag, textContent:'', replaceChildren(...children){this.children=children;}, addEventListener(type,handler){this.handlers??={};this.handlers[type]=handler;}};}
  nodes['pay-pack-return-status']=element('section');
  nodes['pay-pack-return-recheck']=element('button');
  const calls=[], handlers={};
  const context={
    location:{search}, document:{getElementById(id){return nodes[id]},createElement:element},
    fetch:async (url,options)=>{calls.push({url,options});return fetcher ? fetcher(url,options,calls.length) : {ok:http===200, async json(){return result}};},
    addEventListener(type,fn){handlers[type]=fn},
    setTimeout(fn){return {fn}},clearTimeout() {}, AbortController,
  };
  vm.runInNewContext(script,{window:context,URLSearchParams,AbortController,console});
  await new Promise(resolve=>setImmediate(resolve));
  return {calls,nodes,handlers};
}
(async()=>{
  let x=await run();
  assert.equal(x.nodes['pay-pack-return-status'].children[0].textContent,'El pagament s’ha registrat correctament');checks++;
  assert.equal(x.nodes['pay-pack-return-status'].children[1].textContent,'Hem rebut correctament el teu pagament.');checks++;
  assert.equal(x.nodes['pay-pack-return-status'].children[2].textContent,'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.');checks++;
  assert.equal(x.nodes['pay-pack-return-status'].children.length,3,'Only CONFIRMED receives an email notice');checks++;
  assert.equal(x.calls.length,1);checks++;
  assert.equal(x.calls[0].options.method,'GET');checks++;
  assert.equal(x.calls[0].options.credentials,'same-origin');checks++;
  assert.equal(x.calls[0].options.redirect,'error');checks++;
  assert.equal(x.calls[0].options.cache,'no-store');checks++;
  assert.match(x.calls[0].url,/^\/ajax\/consultar_estat_pagament_pack\.php\?view=a{32}$/);checks++;
  x=await run({search:'?view=123&view=456'});
  assert.equal(x.calls.length,0);checks++;
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/No es pot consultar/);checks++;
  x=await run({search:'?view='+ 'a'.repeat(32), result:{ok:true,payment:{status:'REVIEW',document_status:'NOT_CHECKED'}}});
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/revisió/);checks++;
  assert.equal(x.nodes['pay-pack-return-status'].children.length,2,'No email notice for REVIEW');checks++;
  x=await run({result:{ok:true,payment:{status:'PENDING',document_status:'NOT_CHECKED'}}});
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/pendent/);checks++;
  assert.equal(x.nodes['pay-pack-return-status'].children.length,2,'No email notice while PENDING');checks++;
  x=await run({http:503});
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/No podem comprovar/);checks++;
  x=await run({result:{ok:true,payment:{status:'CONFIRMED',document_status:'READY'}}});
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/No podem comprovar/);checks++;
  x=await run({result:{ok:true,payment:{status:'SOMETHING',document_status:'NOT_CHECKED'}}});
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/No podem comprovar/);checks++;
  x=await run();
  assert.ok(typeof x.handlers.pagehide==='function' && typeof x.handlers.pageshow==='function');checks++;
  x.handlers.pagehide(); x.handlers.pageshow({persisted:true});
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal(x.calls.length,2);checks++;
  // Simulate an HTTP adapter that ignores AbortSignal: a late old result
  // must never overwrite the later authoritative status in the page.
  function deferred(){let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no;});return {promise,resolve,reject};}
  const tick=()=>new Promise(resolve=>setImmediate(resolve));
  let old=deferred(), fresh=deferred();
  x=await run({fetcher:(_url,_opts,n)=>n===1?old.promise:fresh.promise});
  assert.equal(x.calls.length,1);checks++;
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,true);checks++;
  x.handlers.pagehide();
  x.handlers.pageshow({persisted:true});
  assert.equal(x.calls.length,2);checks++;
  old.resolve({ok:true,async json(){return {ok:true,payment:{status:'CONFIRMED',document_status:'NOT_CHECKED'}};}});
  await tick();
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,true,'old request may not unlock the newer read');checks++;
  fresh.resolve({ok:true,async json(){return {ok:true,payment:{status:'REVIEW',document_status:'NOT_CHECKED'}};}});
  await tick();
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/revisió/);checks++;
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,false);checks++;
  // A stale failure arriving AFTER the new REVIEW cannot replace it with an
  // unavailable state; aborted promises are not guaranteed to reject early.
  old=deferred(); fresh=deferred();
  x=await run({fetcher:(_url,_opts,n)=>n===1?old.promise:fresh.promise});
  x.handlers.pagehide(); x.handlers.pageshow({persisted:true});
  fresh.resolve({ok:true,async json(){return {ok:true,payment:{status:'REVIEW',document_status:'NOT_CHECKED'}};}});
  await tick();
  old.reject(new Error('late timeout ignored by transport'));
  await tick();
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/revisió/);checks++;
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,false);checks++;
  // A late success after the current REVIEW is equally unsafe.
  old=deferred(); fresh=deferred();
  x=await run({fetcher:(_url,_opts,n)=>n===1?old.promise:fresh.promise});
  x.handlers.pagehide(); x.handlers.pageshow({persisted:true});
  fresh.resolve({ok:true,async json(){return {ok:true,payment:{status:'REVIEW',document_status:'NOT_CHECKED'}};}});
  await tick();
  old.resolve({ok:true,async json(){return {ok:true,payment:{status:'CONFIRMED',document_status:'NOT_CHECKED'}};}});
  await tick();
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/revisió/);checks++;
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,false);checks++;
  // A response may arrive before pagehide, then its delayed JSON resolves
  // after a newer status. The second await must also reject stale data.
  const lateJson=deferred(); fresh=deferred();
  x=await run({fetcher:(_url,_opts,n)=>n===1?Promise.resolve({ok:true,json:()=>lateJson.promise}):fresh.promise});
  x.handlers.pagehide(); x.handlers.pageshow({persisted:true});
  fresh.resolve({ok:true,async json(){return {ok:true,payment:{status:'REVIEW',document_status:'NOT_CHECKED'}};}});
  await tick();
  lateJson.resolve({ok:true,payment:{status:'CONFIRMED',document_status:'NOT_CHECKED'}});
  await tick();
  assert.match(x.nodes['pay-pack-return-status'].children[0].textContent,/revisió/);checks++;
  assert.equal(x.nodes['pay-pack-return-recheck'].disabled,false);checks++;
  assert.doesNotMatch(script,/DS_MERCHANT_|MerchantData|registerPayment|issueInvoice|fetch\([^)]*POST/);checks++;
  console.log('UC015 PACK browser: '+checks+'/'+checks+' PASS');
})().catch(error=>{console.error(error);process.exitCode=1;});
