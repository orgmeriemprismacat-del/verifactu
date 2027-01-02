'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const start=src.indexOf('    function mountWalletSummary(view)');
const end=src.indexOf('    // Incorporate ONLY',start);
assert(start>0&&end>start);
const requests=[],created=[],names=['original','returned','retained','available','committed','undecided'];
let enabled=true;
const context={academicEnrollmentId:'42',currentDni:'TEST',academicDetailVersion:1,academicDetailActive:true,walletRequest:null,Intl,canEdit:true,refundSummary:null,compatibleOtherWalletSnapshot:()=>null};
function node(key) {
    return {key,length:1,0:{isConnected:true},value:'',handlers:{},disabled:false,
        text(v){if(v===undefined)return this.value;this.value=v;return this;},toggleClass(){return this;},attr(){return this;},
        insertBefore(){return this;},insertAfter(){return this;},prop(k,v){if(k==='disabled')this.disabled=v;if(k==='hidden')this.hidden=v;return this;},
        on(k,fn){this.handlers[k]=fn;return this;},trigger(k){this.lastEvent=k;return this;},remove(){this.removed=true;return this;}};
}
let status=node('status'),tiles=names.map(n=>Object.assign(node(n),{getAttribute:()=>n}));
const metrics={length:tiles.length,text(v){tiles.forEach(x=>x.text(v));return this;},each(fn){tiles.forEach((x,i)=>fn.call(x,i));}};
const transferActions=node('transfer-actions'),specialistActions=node('specialist-actions'),specialistPanel=node('specialist-panel'),freeTransfer=node('free-transfer'),giftChoice=Object.assign(node('gift-choice'),{hidden:true}),attrs={};
const incoming=node('incoming'),outgoing=node('outgoing'),note=node('note');
const view={length:1,closest(){return this;},data(){return null;},0:{isConnected:true},attr(k,v){if(v===undefined)return attrs[k];attrs[k]=v;return this;},
    find(q){
        if(q.startsWith('.v12-related-case')||q==='.v12-incoming-transfer')return {length:0};
        if(q==='.v12-transfer-amount')return {text(v){incoming.text(v);outgoing.text(v);}};
        if(q==='.v12-transfer-in')return incoming;
        if(q==='.v12-transfer-out')return outgoing;
        if(q.startsWith('.v12-reservation-note'))return note;
        if(q==='.v12-wallet-source')return status;if(q==='.v12-free-transfer')return freeTransfer;if(q==='.v12-gift-right-choice')return giftChoice;
        if(q==='.v12-specialist-money')return specialistPanel;if(q.includes('MULTI'))return specialistActions;if(q.startsWith('[data-wallet-action='))return transferActions;return metrics;}};
context.$=x=>{
    if(typeof x==='object')return x;
    if(x.startsWith('meta'))return {length:enabled?1:0};
    const b=node(x);created.push(b);return b;
};
context.read=(action,data)=>{
    assert.equal(action,'wallet_summary');
    assert.equal(data.id,context.academicEnrollmentId);
    assert.equal(data.dni,context.currentDni);
    const r={done(fn){this.success=fn;return this;},fail(fn){this.failure=fn;return this;},always(fn){this.finish=fn;return this;}};
    requests.push(r);return r;
};
context.refreshPaymentBalance=()=>({});
vm.createContext(context);
vm.runInContext(src.slice(src.indexOf('    function rowWalletAvailability('),src.indexOf('    function rowWalletReviewText(')),context);
vm.runInContext(src.slice(src.indexOf('    function syncWalletChoices('),start),context);
vm.runInContext(src.slice(start,end),context);
vm.runInContext(src.match(/    function balanceCurrency\(n\).*$/m)[0],context);
context.mountWalletSummary(view);
assert.equal(requests.length,1);
const refresh=created[0];
assert(refresh.disabled);
refresh.handlers.click();assert.equal(requests.length,1);
const valid={ok:true,id:42,coverage:'SELECTED_ENROLLMENT_WALLET',read_only:true,status:'CALCULATED',
    metrics:{original:10000,returned:null,retained:5000,available:2500,committed:0,undecided:1200}};
requests[0].success({...valid,usoc_paid:{student_cents:3000,entity_cents:7000,total_cents:10000},transfers:{incoming_cents:0,outgoing_cents:1200}});requests[0].finish();
const combined=created.find(x=>x.key.includes('v12-usoc-paid'));
assert.match(combined.value,/100,00.*30,00.*70,00/);
assert.match(incoming.value,/0,00/);assert.match(outgoing.value,/12,00/);assert.match(note.value,/12,00/);
assert.match(tiles[0].value,/100,00/);assert.equal(tiles[1].value,'No acreditat');
assert.equal(freeTransfer.lastEvent,'wallet:source-update');
assert.match(tiles[2].value,/25,00/);assert.match(tiles[3].value,/25,00/);assert.match(tiles[4].value,/0,00/);
refresh.handlers.click();assert(tiles.every(x=>x.value==='—'));
assert(combined.removed);
assert.equal(incoming.value,'—');assert.equal(outgoing.value,'—');assert.equal(note.value,'');
requests[1].success({...valid,id:43});requests[1].finish();assert(tiles.every(x=>x.value==='—'));
refresh.handlers.click();
requests[2].success({...valid,metrics:{...valid.metrics,available:'2500'}});requests[2].finish();
assert(tiles.every(x=>x.value==='—'));
refresh.handlers.click();
context.academicDetailVersion++;
requests[3].success(valid);requests[3].finish();
assert(tiles.every(x=>x.value==='—'),'stale modal must not show a balance');
context.mountWalletSummary(view);assert.equal(requests.length,5);
const gift={...valid,status:'GIFT_ENTITLEMENT',metrics:Object.fromEntries(names.map(n=>[n,null]))};
requests[4].success(gift);requests[4].finish();
assert.match(status.value,/Dret de regal acreditat/);assert(tiles.every(x=>x.value==='—'));
assert.equal(attrs['data-wallet-kind'],'GIFT_ENTITLEMENT');assert(transferActions.disabled);assert(specialistActions.disabled);assert(freeTransfer.removed);assert(specialistPanel.removed);assert.equal(giftChoice.hidden,false);
created.filter(x=>x.key.includes('v12-wallet-refresh'))[1].handlers.click();
requests[5].success({...gift,metrics:{...gift.metrics,available:0}});requests[5].finish();
assert.match(status.value,/Disponibilitat no acreditada/);
enabled=false;context.mountWalletSummary(view);assert.equal(requests.length,6);
const endpoint=read('app/ajax/alumnes/consulta.php'),reader=read('app/IntranetEnrollmentWalletReader.php');
assert(endpoint.includes("'wallet_intake_list', 'wallet_intake_preview'"));
assert(endpoint.includes("'withdrawal_transfer_confirm', 'wallet_intake_confirm'"));
assert(reader.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(reader.includes("'selected'=>['id'=>$id,'dni'=>$dni]"));
assert(src.includes('trackModalMutation(write(action,'));
assert(src.includes("wallet_intake_confirm',{request_id:requestId,review_token:r.review_token}"));
assert(src.includes('cancelPending(walletRequest)'));
console.log('Wallet: selected scope, cent formatting, zero vs unknown, stale responses, ACL and gated intake PASS');
