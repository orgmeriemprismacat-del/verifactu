'use strict';
// Fixture with independently scheduled responses; no data from the real student,
// no SIF writes and no HTTP. The browser fixture in main-screen checks SVG layout.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const js=read('public/js/alumnes-mostrar-alumne.js'), page=read('app/pages/alumnes-mostrar-alumne.php');
const code=js.slice(js.indexOf('var rowWalletRequests='),js.indexOf('// One scoped summary per student.'));
const metrics={original:8000,returned:0,retained:5000,available:3500,committed:0,undecided:0};
const reply=(id,change={})=>({ok:true,id,coverage:'SELECTED_ENROLLMENT_WALLET',read_only:true,status:'CALCULATED',metrics:{...metrics},...change});
let records=[], requests=[], balanceRequests=[], enabled=true;
const remove=(c,selector)=>{const classes=selector.split(',').map(s=>s.slice(1));c.badges=c.badges.filter(b=>!classes.includes(b.kind));};
function control(title) {
    return {attrs:{title,'aria-label':title},attr(k,v){if(arguments.length===1)return this.attrs[k];this.attrs[k]=v;return this;}};
}
const cell=()=>({0:{isConnected:true},badges:[],group:null,find(selector){return {remove:()=>remove(this,selector)};},
    children(selector){assert.equal(selector,'.v12-row-economic-badges');return {first:()=>this.group||{length:0}};}});
const row=(id,options={})=>{
    const c=cell(),info=control('Informació'),wallet=control('Gestió de diners');
    const tr={attr:()=>options.incomplete?'1':undefined,find:selector=>{
        const found=selector==='.cns-academic-enrollment'?[info]:options.noWallet?[]:[wallet];
        return {length:found.length,each:fn=>found.forEach(v=>fn.call(v))};
    },children:()=>({eq:()=>c})};
    c.closest=()=>tr;
    return {id:'info-academic-'+id,closest:()=>tr,c,info,wallet};
};
function $(selector) {
    if(typeof selector==='object')return selector;
    if(selector.includes('meta['))return {length:enabled?1:0};
    if(selector==='#resultats-cerca')return {find:s=>s.includes('.v12-wallet-availability')?{remove:()=>records.forEach(r=>remove(r.c,s))}:
        {each:f=>records.forEach(r=>f.call(r))}};
    if(selector==='<div class="v12-row-economic-badges"></div>')return {
        length:1,appendTo(c){this.badges=c.badges;this.cell=c;c.group=this;return this;}
    };
    assert.match(selector,/^<span class="v12-(wallet-availability|payment-balance|other-money)"/);
    const el={kind:selector.match(/class="([^"]+)"/)[1],classes:{},attrs:{},toggleClass(k,v){this.classes[k]=v;return this;},
        attr(k,v){this.attrs[k]=v;return this;},text(v){this.value=v;return this;},
        appendTo(group){assert.equal(group.cell.group,group);group.cell.badges.push(this);return this;}};
    return el;
}
function request(action,data,background) {
    assert(['wallet_summary','payment_balances'].includes(action));assert.equal(background,true);
    const q={data,done(f){this.d=f;return this;},fail(f){this.f=f;return this;},always(f){this.a=f;return this;},
        resolve(v){this.d(v);this.a?.();},reject(status){this.f?.({status},'error');this.a?.();},
        abort(){this.aborted=true;this.f?.({},'abort');this.a?.();}};
    (action==='wallet_summary'?requests:balanceRequests).push(q);return q;
}
const ctx=vm.createContext({$,read:request,cancelPending:req=>req.abort(),currentDni:'TEST-A',navigationVersion:1,Intl});
vm.runInContext(code,ctx);
const av=(payload,id=1)=>ctx.rowWalletAvailability(payload,id);
assert.equal(av(reply(1)),3500);
assert.equal(av(reply(1,{metrics:{...metrics,available:0}})),0);
const restricted=(id)=>reply(id,{transfer_available_cents:0,transfer_restriction:'HISTORICAL_PROVENANCE_ONLY'});
assert.equal(av(restricted(1)),0);
assert.equal(av(reply(1,{transfer_available_cents:3500,transfer_restriction:'HISTORICAL_PROVENANCE_ONLY'})),null);
assert.equal(av(reply(1,{transfer_available_cents:0})),null);

for(const invalid of [null,reply(2),reply(1,{read_only:false}),reply(1,{coverage:'GLOBAL'}),reply(1,{status:'REVIEW'}),
    reply(1,{metrics:{...metrics,available:null}}),reply(1,{metrics:{...metrics,available:-1}}),reply(1,{metrics:{...metrics,available:'3500'}}),reply(1,{metrics:{available:3500}}),reply(1,{metrics:{...metrics,available:5001}}),reply(1,{metrics:{...metrics,retained:null}})])assert.equal(av(invalid),null);
const gift=reply(1,{status:'GIFT_ENTITLEMENT',metrics:Object.fromEntries(Object.keys(metrics).map(k=>[k,null]))});
assert.equal(av(gift),'GIFT');
records=[row(1),row(1),row(2),row(3),row(4,{incomplete:true}),row(5,{noWallet:true})];
ctx.loadRowWallets();
assert.deepEqual(requests.map(q=>q.data.id),['1','2']);
assert.equal(records[0].c.badges.length,0);assert.match(records[0].wallet.attrs.title,/Consultant/);
requests[0].resolve(reply(1));
assert.deepEqual(requests.map(q=>q.data.id),['1','2','3']);
assert(records[0].c.badges[0].classes['v12-wallet-available']);
assert.equal(records[0].c.badges[0].value,records[1].c.badges[0].value);
assert.match(records[0].c.badges[0].value,/35,00.*disponibles/);
requests[1].resolve(reply(2,{metrics:{...metrics,available:0}}));
assert.equal(records[2].c.badges.length,0);
requests[2].reject();
assert.equal(records[3].c.badges.length,0);assert.match(records[3].wallet.attrs.title,/no acreditada/);
assert.equal(records[4].c.badges.length,0);
assert.equal(records[5].c.badges.length,0);
// A proven historical amount does not count as another transferable wallet.
records=[row(20),row(21)];ctx.loadRowWallets();
requests.at(-2).resolve(restricted(20));
assert.match(records[0].c.badges[0].value,/35,00.*pendents de conciliació/);
assert.equal(records[0].c.badges[0].classes['v12-wallet-available'],false);
requests.at(-1).resolve(reply(21,{metrics:{...metrics,available:0}}));

// New search aborts both requests and an old, late callback cannot render.
ctx.loadRowWallets();let old=requests.slice(-2), previous=records[0].c;
ctx.navigationVersion++;ctx.currentDni='TEST-B';ctx.invalidateRowWallets();
assert(old.every(r=>r.aborted));
records=[row(9)];ctx.loadRowWallets();
old[0].d(reply(1));assert.equal(previous.badges.length,0);
assert.equal(requests.at(-1).data.dni,'TEST-B');
requests.at(-1).resolve(reply(9));assert.match(records[0].c.badges[0].value,/35,00/);
// Global gate proof stops queued requests, but malformed/individual evidence does not.
const review=(id,reason)=>reply(id,{status:'REVIEW',metrics:Object.fromEntries(Object.keys(metrics).map(k=>[k,null])),reason});
assert.equal(ctx.rowWalletReviewReason(review(1,'OWNER_DISABLED'),1),'OWNER_DISABLED');
assert.equal(ctx.rowWalletReviewReason(review(2,'OWNER_DISABLED'),1),null);
assert.equal(ctx.rowWalletReviewReason(review(1,'NOT_ALLOWED'),1),null);
assert.equal(ctx.rowWalletReviewReason(reply(1,{reason:'OWNER_DISABLED'}),1),null);
records=[row(10),row(11),row(12),row(13)];
ctx.loadRowWallets();const gateStart=requests.length;
requests[gateStart-2].resolve(review(10,'OWNER_DISABLED'));
assert.equal(requests.length,gateStart);
assert.equal(records[3].c.badges.length,0);assert.match(records[3].wallet.attrs.title,/propietari econòmic no habilitat/);
requests[gateStart-1].resolve(review(11,'OWNER_DISABLED'));
for(const [reason,label] of [['OWNER_NOT_PROVISIONED',/falta configurar/],['OWNER_PERMISSIONS_UNSAFE',/permisos del servei/],['OWNER_CONTRACT_INVALID',/configuració del servei econòmic incompleta/]]){
    ctx.loadRowWallets();
    const start=requests.length;
    requests[start-2].resolve(review(10,reason));
    requests[start-1].resolve(review(11,reason));
    assert.equal(requests.length,start);
    for(const entry of records){
        assert.equal(entry.c.badges.length,0);
        assert.match(entry.wallet.attrs.title,label);
    }
}
ctx.loadRowWallets();const evidenceStart=requests.length;
requests[evidenceStart-2].resolve(review(10,'EVIDENCE_UNRECONCILED'));
assert.equal(requests.length,evidenceStart+1);
assert.equal(records[0].c.badges.length,0);assert.match(records[0].wallet.attrs.title,/procedència pendent/);
ctx.invalidateRowWallets();
const cases=js.slice(js.indexOf('function rowRefundBadges('),js.indexOf('function renderRefunds('));
vm.runInContext(cases,ctx);
const badges=item=>Array.from(ctx.rowRefundBadges(item),b=>b.text);
assert.match(badges({open:true,label:'Pendent de retornar',pending_return:3500})[0],/35,00.*pendents de retornar/);
assert.match(badges({open:true,label:'Pendent de decidir',pending_decision:1500})[0],/15,00.*pendents de decidir/);
assert.match(badges({open:true,label:'Pendent d’autorització',pending_decision:1200})[0],/12,00.*pendents d’autoritzar/);
assert.deepEqual(badges({open:true,label:'Pendent de decidir',pending_decision:null}),['Pendent de decidir']);
assert.deepEqual(badges({open:true,label:'Pendent de decidir',pending_decision:'1500'}),['Pendent de decidir']);
assert.deepEqual(badges({open:false,label:'Pendent de retornar',pending_return:3500}),[]);
const incident={open:true,label:'Incidència',pending_return:8000};
assert.equal(badges(incident).length,1);
assert.match(badges(incident)[0],/^80,00.*pendents de retornar$/);
assert.match(ctx.rowRefundBadges(incident)[0].title,/Expedient en revisió/);
assert.match(ctx.rowRefundBadges(incident)[0].tone,/v12-case-review/);
assert.deepEqual(badges({open:true,label:'Incidència'}),['Revisa l’expedient']);
assert.deepEqual(badges({open:false,label:'Incidència',pending_return:8000}),[]);

const balance=(id,status,total,paid,scope=id)=>({id,status,total_cents:total,paid_cents:paid,pending_cents:total===null?null:Math.max(0,total-paid),payment_scope_id:scope});
const batch=rows=>({ok:true,read_only:true,coverage:'SELECTED_ENROLLMENT_BALANCES',rows});
const badge=(r,kind)=>r.c.badges.find(b=>b.kind===kind);
records=[row(20),row(20),row(21),row(22),row(23,{noWallet:true})];
ctx.loadRowWallets();
const b=balanceRequests.at(-1),w=requests.slice(-2);
assert.deepEqual(Array.from(b.data.ids),[20,21,22,23]);
w[0].resolve(reply(20));
b.resolve(batch([balance(20,'RECEIPTS_MATCHED',5000,5000),balance(21,'WEB_ONLY',8000,2000),
    balance(22,'NOT_APPLICABLE',null,null),balance(23,'RECEIPTS_MATCHED',10000,5000)]));
assert.match(badge(records[2],'v12-payment-balance').value,/^60,00.*pendents de pagar$/);
assert.match(badge(records[2],'v12-payment-balance').attrs.title,/WEB.*pendent de conciliació/);
assert.equal(badge(records[2],'v12-payment-balance').classes['v12-balance-unreconciled'],true);
assert.equal(badge(records[2],'v12-other-money').value,'Diners en altres inscripcions');
assert.equal(badge(records[4],'v12-other-money').value,'Diners en altres inscripcions');
assert.match(badge(records[4],'v12-payment-balance').attrs.title,/WEB · rebuts SIF contrastats/);
assert.match(badge(records[4],'v12-payment-balance').value,/^50,00.*pendents de pagar$/);
assert(!badge(records[0],'v12-other-money')&&!badge(records[3],'v12-payment-balance'));
w[1].resolve(reply(21,{metrics:{...metrics,available:0},payment_balance:balance(21,'SIF_VERIFIED',8000,2000)}));
assert.match(badge(records[2],'v12-payment-balance').value,/^60,00.*pendents de pagar$/);
assert.match(badge(records[2],'v12-payment-balance').attrs.title,/SIF.*acreditada/);
assert.equal(ctx.rowBalanceBatch(batch([balance(20,'WEB_ONLY',1,0),balance(20,'WEB_ONLY',1,0)]),['20','21']),null);
assert.equal(ctx.rowBalanceBatch(batch([balance(20,'SIF_VERIFIED',1,0)]),['20']),null);
assert.equal(ctx.rowPaymentBalance({...balance(20,'WEB_ONLY',1,0),pending_cents:3},20,false),null);
assert.equal(ctx.combineBalance(balance(20,'SIF_VERIFIED',1000,0),balance(20,'WEB_ONLY',900,0)).status,'CONFLICT');
ctx.invalidateRowWallets();
records=[row(30),row(31)];
ctx.loadRowWallets();
let conflictingBatch=balanceRequests.at(-1), conflictingWallets=requests.slice(-2);
conflictingBatch.resolve(batch([balance(30,'WEB_ONLY',8000,2000),balance(31,'WEB_ONLY',8000,8000)]));
conflictingWallets[0].resolve(reply(30,{payment_balance:balance(30,'SIF_VERIFIED',8000,4000)}));
assert(!badge(records[0],'v12-payment-balance'));assert.match(records[0].info.attrs.title,/no acreditat.*Discrepància entre WEB i SIF/);
assert(!badge(records[0],'v12-other-money'));
conflictingWallets[1].resolve(reply(31));
ctx.invalidateRowWallets();
// A sibling in the same positive IDPAG is not another applicable source.
// A separate source is counted once even in both views; unknown is explicit.
records=[row(40),row(41),row(42),row(42)];
ctx.loadRowWallets();
let siblings=balanceRequests.at(-1), wallets=requests.slice(-2);
siblings.resolve(batch([balance(40,'WEB_ONLY',8000,2000,777),balance(41,'WEB_ONLY',5000,5000,777),balance(42,'WEB_ONLY',5000,5000,888)]));
wallets[0].resolve(reply(40,{metrics:{...metrics,available:0}}));
wallets[1].resolve(reply(41));
assert(!badge(records[0],'v12-other-money'));
assert.equal(ctx.snapshotOtherWalletAmount('40','41'),0,'shared IDPAG is not independent');
assert.equal(ctx.snapshotOtherWalletAmount('40','42'),null,'unread source is not zero');
requests.at(-1).resolve(reply(42));
assert.equal(ctx.snapshotOtherWalletAmount('40','42'),3500,'same source for both list and modal');
const destinationProof={};
const modalProof={data:key=>destinationProof[key]};
destinationProof['v12-payment-proof']={payment_scope_id:ctx.rowWalletSnapshot.scopes['40'],status:'RECEIPTS_MATCHED'};
assert.equal(ctx.snapshotOtherWalletAmount('40','42',modalProof),3500);
destinationProof['v12-payment-proof'].payment_scope_id=999999;
assert.equal(ctx.snapshotOtherWalletAmount('40','42',modalProof),null,'more recent distinct destination scope invalidates the proposal');
destinationProof['v12-payment-proof'].payment_scope_id=ctx.rowWalletSnapshot.scopes['40'];
destinationProof['v12-payment-proof'].status='CONFLICT';
assert.equal(ctx.snapshotOtherWalletAmount('40','42',modalProof),null);
destinationProof['v12-payment-proof'].status='RECEIPTS_MATCHED';
destinationProof['v12-payment-error']=true;
assert.equal(ctx.snapshotOtherWalletAmount('40','42',modalProof),null,'failed modal read does not advertise other funds');
delete destinationProof['v12-payment-error'];
assert.equal(ctx.snapshotOtherWalletAmount('40','42',modalProof),3500);

assert.equal(badge(records[0],'v12-other-money').value,'Diners en altres inscripcions');
assert(!badge(records[1],'v12-other-money'));
assert.equal(ctx.otherWalletSources('40',['40','41'],{'41':3500},{'40':777,'41':777}).count,0);
assert.equal(ctx.otherWalletSources('40',['40','41'],{'41':3500},{'40':0,'41':777}).count,1);
assert.equal(ctx.otherWalletSources('40',['40','41'],{'41':3500},{'40':777}).unknown,1);
assert.equal(ctx.otherWalletSources('40',['40','41'],{'41':0},{'40':777}).unknown,0);
assert.equal(ctx.rowPaymentBalance(balance(40,'WEB_ONLY',8000,2000,-1),40,false),null);
assert.equal(ctx.combineBalance(balance(40,'WEB_ONLY',8000,2000,777),balance(40,'SIF_VERIFIED',8000,2000,888)).status,'CONFLICT');
const native=balance(40,'SIF_VERIFIED',8000,2000);delete native.payment_scope_id;
assert.equal(ctx.combineBalance(balance(40,'WEB_ONLY',8000,2000,777),native).payment_scope_id,777);
ctx.invalidateRowWallets();
assert.equal(ctx.snapshotOtherWalletAmount('40','42'),null,'invalidated snapshot cannot win');
// One stale row in a batch must not erase unrelated verified obligations.
records=[row(50),row(51),row(52)];ctx.loadRowWallets();
balanceRequests.at(-1).reject(409);
assert.deepEqual(Array.from(balanceRequests.at(-1).data.ids),[50,51]);
balanceRequests.at(-1).reject(409);
assert.deepEqual(Array.from(balanceRequests.at(-1).data.ids),[50]);
balanceRequests.at(-1).reject(409);
assert(!badge(records[0],'v12-payment-balance'));assert.match(records[0].info.attrs.title,/matrícula modificada/);
balanceRequests.at(-1).resolve(batch([balance(51,'WEB_ONLY',8000,2000)]));
assert.match(badge(records[1],'v12-payment-balance').value,/60,00/);
balanceRequests.at(-1).resolve(batch([balance(52,'WEB_ONLY',8000,5000)]));
assert.match(badge(records[2],'v12-payment-balance').value,/30,00/);
ctx.invalidateRowWallets();
// No fallback and no further batch after an explicit authorization denial.
records=Array.from({length:12},(_,i)=>row(60+i));ctx.loadRowWallets();
let deniedCount=balanceRequests.length;
balanceRequests.at(-1).reject(403);
assert.equal(balanceRequests.length,deniedCount);
assert(!badge(records[11],'v12-payment-balance'));assert.match(records[11].info.attrs.title,/sense permís/);
ctx.invalidateRowWallets();
// A 403 for one exact enrollment cannot hide another independently verified balance.
records=[row(81),row(82),row(83)];ctx.loadRowWallets();
const initialWallets=requests.slice(-2);
initialWallets[0].reject(403);
assert.equal(requests.at(-1).data.id,'83');
assert(!badge(records[0],'v12-wallet-availability'));assert.match(records[0].wallet.attrs.title,/sense permís/);
initialWallets[1].resolve(reply(82,{metrics:{...metrics,available:0}}));
requests.at(-1).resolve(reply(83));
assert.match(badge(records[2],'v12-wallet-availability').value,/35,00.*disponibles/);
ctx.invalidateRowWallets();
enabled=false;const count=requests.length;ctx.loadRowWallets();
assert.equal(requests.length,count);assert.equal(records[0].c.badges.length,0);assert.match(records[0].wallet.attrs.title,/no acreditada/);
assert(!page.includes('/js/alumnes-mostrar-alumne-economica-sif.js'));
assert(js.includes('#dades-pagament .editar-apartat, #dades-pagament .save-result'));
assert(js.includes('reservedSource && item.reserved!==item.pending_decision') && js.includes("+' reservats'") );
assert(js.includes('v12-row-economic-badges'));
const css=read('public/css/alumnes-mostrar-alumne.css');
assert.match(css,/\.v12-row-economic-badges \{\s*display:flex; flex-wrap:wrap; justify-content:flex-start/);
assert.match(css,/\.v12-row-case-badges \{display:contents!important\}/);
assert.match(css,/\.v12-row-economic-badges :is\(\.v12-wallet-availability,\.v12-payment-balance,\.v12-other-money,\.v12-row-case\) \{[^}]*font-size:11px!important/);
assert.match(css,/\.v12-row-economic-badges \.(?:v12-case-review) \{[^}]*background:#ffe9e6!important/);
// Both assets must carry the new marker, even when other fixes append further revisions.
for (const ext of ['css','js']) {
    const tag=page.match(new RegExp('/'+ext+'/alumnes-mostrar-alumne\\.'+ext+'\\?ver=([^"]+)'));
    assert(tag && tag[1].includes('scope-parity-20261228'),ext+' consultation cache revision');
}

assert(js.includes("read('wallet_summary',{id:id,dni:student},true)"));
for(const name of ['User','Gift','Boxes','Users','Info','ArrowLeftRight','CircleX','ReceiptText','Award','Wallet'])
    assert(js.includes(name+': "<svg viewBox='));
// Modal balance generations: compare concurrent reads, not historical snapshots.
vm.runInContext(js.slice(js.indexOf('function partialWebAmounts('),js.indexOf('// Server-projected history.')),ctx);
let modalData=new Map(), modalText={}, connected={isConnected:true};
const modal={0:connected,data(k,v){if(arguments.length===1)return modalData.get(k);modalData.set(k,v);return this;},
    removeData(k){modalData.delete(k);return this;},find(selector){return {trigger(){return this;},text(v){if(v===undefined)return modalText[selector]||'';modalText[selector]=v;return this;},attr(){return this;},toggleClass(){return this;},removeClass(){return this;},find(inner){return modal.find(inner);}};}};
ctx.syncModalOtherWallets=()=>{};
ctx.technicalNotices=false;ctx.academicDetailActive=true;ctx.academicDetailVersion=1;ctx.academicEnrollmentId='20';enabled=true;
let first=ctx.refreshPaymentBalance(modal), firstRequest=balanceRequests.at(-1);
ctx.updatePaymentSummary(modal,balance(20,'SIF_VERIFIED',8000,2000),first);
assert.match(modalText['.v3-pending-value'],/60,00/);
assert.match(modalText['.info-payment-pending-pill'],/60,00.*pendents de pagar/);
firstRequest.resolve(batch([balance(20,'WEB_ONLY',8000,1000)]));
assert.equal(modalData.get('v12-payment-proof').status,'CONFLICT');
assert.match(modalText['.v3-pending-source'],/Imports en revisió/);
assert.equal(modalText['.info-payment-pending-pill'],'');
// A refresh after the movement reads the new WEB and SIF facts; the old
// conflict must neither suppress the new number nor race with older replies.
let second=ctx.refreshPaymentBalance(modal), secondRequest=balanceRequests.at(-1);
assert.equal(modalText['.v3-pending-value'],'—');
let third=ctx.refreshPaymentBalance(modal),thirdRequest=balanceRequests.at(-1);
ctx.updatePaymentSummary(modal,balance(20,'SIF_VERIFIED',8000,8000),third);
thirdRequest.resolve(batch([balance(20,'RECEIPTS_MATCHED',8000,8000)]));
assert.equal(modalData.get('v12-payment-proof').status,'SIF_VERIFIED');
assert.match(modalText['.v3-pending-value'],/0,00/);
assert.equal(modalText['.info-payment-pending-pill'],'');
secondRequest.resolve(batch([balance(20,'WEB_ONLY',8000,2000)]));
ctx.updatePaymentSummary(modal,balance(20,'SIF_VERIFIED',8000,1000),second);
assert.equal(modalData.get('v12-payment-proof').pending_cents,0);
ctx.refreshPaymentBalance(modal);let oldModal=balanceRequests.at(-1);
ctx.academicDetailVersion++;ctx.academicEnrollmentId='21';
oldModal.resolve(batch([balance(20,'WEB_ONLY',8000,8000)]));
assert.equal(modalText['.v3-pending-value'],'—');
// A current explicit denial may not be overwritten by a wallet response.
ctx.academicEnrollmentId='20';
let deniedGeneration=ctx.refreshPaymentBalance(modal);
balanceRequests.at(-1).reject(403);
ctx.updatePaymentSummary(modal,balance(20,'SIF_VERIFIED',8000,2000),deniedGeneration);
assert.equal(modalText['.v3-pending-value'],'—');
assert.match(modalText['.v3-pending-source'],/Sense permís/);
assert.equal(modalData.get('v12-payment-proof'),undefined);
assert(js.includes("view.attr('data-wallet-kind','CALCULATED').attr('data-wallet-transfer-restricted'"));
enabled=false;let beforeDisabled=balanceRequests.length;
ctx.refreshPaymentBalance(modal);
assert.equal(balanceRequests.length,beforeDisabled);
assert.equal(modalText['.v3-pending-value'],'—');
// After a confirmed effect (including projection pending) re-read all
// views, without invoking any mutation or discarding the operation reference.
vm.runInContext(js.slice(js.indexOf('function refreshWalletAfterEffect('),js.indexOf('function mountWalletSummary(')),ctx);
let refreshed=[],inFlight={abort(){refreshed.push('abort');}};
ctx.walletRequest=inFlight;ctx.reloadRefunds=()=>refreshed.push('rows');
ctx.refreshWalletAfterEffect({find(s){assert.equal(s,'.v12-wallet-refresh');return {trigger(e){assert.equal(e,'click');refreshed.push('wallet');}};},
    trigger(e){assert.equal(e,'wallet:history-refresh');refreshed.push('history');}});
assert.deepEqual(refreshed,['rows','abort','wallet','history']);
assert.equal(ctx.walletRequest,null);
console.log('V12 row wallets: scope, amounts, gift, two concurrent requests, deduplication, stale/cancel, errors, no bottom panel and SVG contracts PASS');

// With an unavailable detail, exact independent WEB balance fills both
// cards; no native SIF, conflict or unknown value may masquerade as WEB.
const amountLabels=balance=>Array.from(ctx.partialWebAmounts(balance),s=>s.replace(/\s/g,' '));
assert.deepEqual(amountLabels(balance(20,'RECEIPTS_MATCHED',8000,2000)),['80,00 €','20,00 €']);
assert.deepEqual(amountLabels(balance(20,'SIF_VERIFIED',8000,2000)),['—','—']);
assert.deepEqual(amountLabels({status:'CONFLICT',pending_cents:null}),['—','—']);
assert.deepEqual(amountLabels({status:'WEB_ONLY',total_cents:8000,paid_cents:2000,pending_cents:1000}),['—','—']);

// Payment loads the existing native read only when selected, while the money view owns its read.
assert(js.includes("index===3 && initial!=='money' && !body.data('v12-payment-generation')"));
assert(js.includes("if (includeNative && $('meta[name=\"prisma-refund-summary\"]').length)"));
assert(js.includes('cancelPaymentBalanceReads(academicModal().find(\'.modal-body\'))'));
