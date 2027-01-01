'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const root={};vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/js1619773569/pay-return-ui.js'),'utf8'),{window:root});
const ui=root.PrismaPayReturnUI;
function fixture(mode){const items={};for(const k of ['h1','.prisma-course-return-message','.prisma-course-return-advice','.prisma-course-return-progress','.prisma-course-return-contact','#pay-return-continue'])items[k]={hidden:true,textContent:'',setAttribute(k,v){this[k]=v},removeAttribute(k){delete this[k]}};
return {items,querySelector(k){return items[k]},getAttribute(){return mode},setAttribute(k,v){this[k]=v}};}
const url='/respostaRetornPagament.php?kind=course&view='+'a'.repeat(32);
for(const mode of ['ok','ko','shared']){
 for(const status of ['CONFIRMED','PARTIAL_CONFIRMED','PENDING','PROCESSING','REVIEW','REJECTED','CANCELLED']){
  const p=fixture(mode);ui.apply(p,{status,return_url:url});assert.equal(p.items['#pay-return-continue'].hidden,!['CONFIRMED','PARTIAL_CONFIRMED'].includes(status),mode+status);
 }
 const p=fixture(mode);ui.apply(p,{status:'REVIEW',return_state:'BANK_CANCELLED',return_url:url});assert.equal(p.items['h1'].textContent,'Has cancel·lat el pagament');assert.equal(p.items['#pay-return-continue'].hidden,mode==='ok');
 const expired=fixture(mode);ui.apply(expired,{status:'REVIEW',return_state:'EXPIRED_LOCAL',return_url:url});assert.match(expired.items['.prisma-course-return-message'].textContent,/No tenim una confirmació definitiva/);assert.equal(expired.items['#pay-return-continue'].hidden,mode==='ok');
 const pending=fixture(mode);ui.apply(pending,{status:'PENDING',return_state:'PENDING_LOCAL',return_url:url});assert.equal(pending.items['#pay-return-continue'].hidden,mode!=='ko');
 const invalid=fixture(mode);ui.apply(invalid,{status:'CONFIRMED',return_url:'https://example.test/'});assert.equal(invalid.items['#pay-return-continue'].hidden,true);
 ui.apply(invalid,{status:'CONFIRMED',return_url:url});ui.reset(invalid);assert.equal(invalid.items['#pay-return-continue'].hidden,true);assert.equal(invalid.items['#pay-return-continue'].href,undefined);
}
console.log('PASS return presentation/navigation states (no network or DB)');
