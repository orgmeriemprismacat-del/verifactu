'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),crypto=require('node:crypto');
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const privateRoot='sif/private/checkout-release/';
const files=['js1619773569/fresh-paid-access-code.js','js1619773569/mostrarPagamentAutomatic.min.js','pagina_pagament_automatic.php'];
const manifest=JSON.parse(read(privateRoot+'release-manifest.json'));
// Locate the path list without depending on unrelated release entries.
function findEntry(v,p){if(!v||typeof v!=='object')return null;if(v.path===p)return v;for(const x of Object.values(v)){const hit=findEntry(x,p);if(hit)return hit;}return null;}
for(const p of files){const source=read('web/public/'+p),deployed=read(privateRoot+p);assert.equal(deployed,source,p+' private mirror must match WEB');assert.equal(findEntry(manifest,p).sha256,crypto.createHash('sha256').update(deployed).digest('hex'));}
const shell=read(privateRoot+files[2]),main=read(privateRoot+files[1]),script=read(privateRoot+files[0]);
assert.match(shell,/fresh-paid-access-code\.js\?ver=20261228-fac036-otp-recovery/);assert.match(shell,/mostrarPagamentAutomatic\.min\.js\?ver=[^"']+fac036-20261228/);
assert.match(main,/historicalPanelRoot\.querySelector\('\[data-prisma-historical-access="1"\]'\)/);assert.match(main,/prismaPaidAccessCodeInit\(historicalPanelRoot\);/);assert.match(main,/return; \/\/ No normal amount, transfer, billing or payment handlers before verification/);assert.match(main,/No podem carregar la verificació/);assert.match(main,/No podem carregar aquest pagament/);
const manual=read('intranet/public/js/facturacio-crear-factura-manual.js');assert.match(manual,/originalLink\.value=data\.url/);assert.match(manual,/navigator\.clipboard\.writeText\(data\.url\)/);assert.match(manual,/manualCopy\.hidden=false;originalLink\.focus\(\);originalLink\.select\(\)/);assert.doesNotMatch(manual,/Obre l.enllaç i copia.l des del navegador/);
// The original fragment is submitted only in a POST body and is removed
// from browser history; a clean address must never be treated as shareable.
const privacy=read(privateRoot+'js1619773569/pay-browser-privacy.js');
const submitted=[],history=[];const fragment='ci2.123456.'+'a'.repeat(64);
const document={createElement(tag){return {tag,children:[],appendChild(v){this.children.push(v);},submit(){submitted.push(this);}};},documentElement:{appendChild(){}}};
vm.runInNewContext(privacy,{window:{location:{pathname:'/pagament/',hash:'#'+fragment,search:''},history:{replaceState(a,b,c){history.push(c);}}},document,URLSearchParams,decodeURIComponent});
assert.deepEqual(history,['/pagament/']);assert.equal(submitted.length,1);assert.equal(submitted[0].method,'POST');assert.equal(submitted[0].action,'/pagament/');assert.equal(submitted[0].children[0].name,'accessToken');assert.equal(submitted[0].children[0].value,fragment);
class Element{constructor(v=''){this.value=v;this.dataset={};this.hidden=false;this.disabled=false;this.events={};this.attrs={};this.textContent='';}addEventListener(n,f){this.events[n]=f;}setAttribute(n,v){this.attrs[n]=v;}removeAttribute(n){delete this.attrs[n];}click(){if(!this.disabled)this.events.click?.();}focus(){} }
const tick=()=>new Promise(r=>setImmediate(r));const wait=async()=>{for(let i=0;i<5;i++)await tick();};
function fixture(historical=true, replies=[]){
 const panel=new Element(),token=new Element(historical?'h1.1234567890abcdef':'opaque-canonical-test'),request=new Element(),verify=new Element(),input=new Element(),step=new Element(),message=new Element(),state=new Element('0'),pay=new Element();step.hidden=true;
 if(historical)panel.dataset.prismaHistoricalAccess='1';
 const elements={'#prisma-pay-request-code':request,'#prisma-pay-verify-code':verify,'#prisma-pay-code':input,'#prisma-pay-code-step':step,'#prisma-pay-code-status':message,'#prisma-pay-otp-verified':state};panel.querySelector=x=>elements[x]||null;
 const container={querySelector(x){return x==='.prisma-pay-otp'?panel:x==='#checkout_token'?token:x==='#form_enviar_dades'&&!historical?pay:null;}};
 const calls=[],redirects=[];const window={location:{pathname:'/pagament/',replace(p){redirects.push(p);}}};
 const fetch=(url,options)=>{calls.push({url,options});const r=replies.shift();if(!r)throw Error('Unexpected request '+url);if(r.networkError)return Promise.reject(new Error('network'));return Promise.resolve({ok:r.status===undefined||r.status===200,status:r.status||200,json:()=>Promise.resolve(r.body)});};
 vm.runInNewContext(script,{window,fetch,URLSearchParams,Error,Promise});window.prismaPaidAccessCodeInit(container);return {request,verify,input,step,message,state,pay,calls,redirects,window,container};
}
const ok=body=>({body:{ok:true,...body}}),url='/pagament/?view=0123456789abcdef';
(async()=>{
 let f=fixture(true,[ok({verified:false}),ok({already_verified:false}),ok({verified:true,redirect:url})]);assert.equal(f.request.disabled,true,'wait for canonical status before requesting');await wait();f.request.click();await wait();assert.equal(f.step.hidden,false);assert.equal(f.state.value,'0');assert.equal(f.calls[1].url,'/sollicitarCodiPagament/');assert.equal(f.calls[1].options.credentials,'same-origin');let b=new URLSearchParams(f.calls[1].options.body);assert.equal(b.get('checkout_token'),'h1.1234567890abcdef');assert.equal(b.has('email'),false);f.input.value='123';f.verify.click();assert.equal(f.calls.length,2,'reject incomplete OTP');f.input.value='123456';f.verify.click();await wait();assert.deepEqual(f.redirects,[url]);assert.equal(f.state.value,'1');assert.equal(f.verify.disabled,true);assert.equal(new URLSearchParams(f.calls[2].options.body).get('code'),'123456');
 f=fixture(true,[ok({verified:true,redirect:url})]);await wait();assert.deepEqual(f.redirects,[url]);assert.equal(f.calls.length,1);
 f=fixture(true,[ok({verified:false}),ok({already_verified:true,redirect:url})]);await wait();f.request.click();await wait();assert.deepEqual(f.redirects,[url]);
 for(const bad of ['https://example.test/pagament/?view=0123456789abcdef','//example.test/pagament/?view=0123456789abcdef','/pagaments/?view=0123456789abcdef','/pagament/?view=0123456789abcdef&token=x','/pagament/?view=bad',undefined]){
  f=fixture(true,[ok({verified:true,redirect:bad})]);await wait();assert.deepEqual(f.redirects,[]);assert.equal(f.state.value,'0');assert.match(f.message.textContent,/No podem completar/);
 }
 f=fixture(true,[ok({verified:false}),{status:503,body:{ok:false,reference:'0123456789abcdef'}}]);await wait();f.request.click();await wait();assert.match(f.message.textContent,/Referència tècnica: 0123456789abcdef/);assert.equal(f.step.hidden,false);assert.equal(f.request.disabled,false);
 // A page reload never requires resending a still-valid code. The same
 // unverified state is presented regardless of any server-side challenge.
 f=fixture(true,[ok({verified:false}),ok({verified:true,redirect:url})]);await wait();assert.equal(f.step.hidden,false);f.input.value='123456';f.verify.click();await wait();assert.equal(f.calls[1].url,'/verificarCodiPagament/');assert.deepEqual(f.redirects,[url]);
 for(const error of [{status:429,body:{ok:false}},{networkError:true}]){
  f=fixture(true,[ok({verified:false}),error,ok({verified:true,redirect:url})]);await wait();f.request.click();await wait();assert.equal(f.step.hidden,false);assert.match(f.message.textContent,/Si ja has rebut un codi/);f.input.value='123456';f.verify.click();await wait();assert.deepEqual(f.redirects,[url]);
 }
 f=fixture(true,[ok({verified:false}),ok({already_verified:false}),{status:422,body:{ok:false}}]);await wait();f.request.click();await wait();f.input.value='123456';f.verify.click();await wait();assert.match(f.message.textContent,/Comprova les sis xifres/);assert.equal(f.state.value,'0');assert.equal(f.verify.disabled,false);
 f=fixture(false,[ok({verified:false}),ok({already_verified:true})]);await wait();assert.equal(f.pay.dataset.otpLocked,'1');f.request.click();await wait();assert.equal(f.pay.dataset.otpLocked,'0');assert.deepEqual(f.redirects,[]);
 f.window.prismaPaidAccessCodeInit(f.container);assert.equal(f.calls.length,2,'no duplicate event initialization');
 console.log('PASS FAC036 private mirror/checksums; OTP request/verify/status, 6 invalid redirects, retry errors and canonical form; original invitation copy contract');
})().catch(err=>{console.error(err);process.exitCode=1;});
