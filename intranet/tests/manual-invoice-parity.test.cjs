'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(root,f),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const php=read('sif/src/Service/ManualIndependentTpvService.php');
const html=read('intranet/app/pages/facturacio-crear-factura-manual.php');
assert.match(html,/Número de factura <input id="manual-tpv-invoice"/);
assert.match(html,/id="manual-tpv-collection-start" disabled/);
assert.match(html,/id="manual-enrollment-filter"/);
assert.doesNotMatch(html,/id="manual-enrollment-historical-btn"/);
for(const f of ['intranet/app/ajax/facturacio/facturaManual.php','sif/public/api/factures/manual-workspace.php']){
 const source=read(f);
 assert.match(source,/'TPV_COLLECTION_LOOKUP'=>\['action','invoice_number'\]/);
}
const endpoint=read('sif/public/api/factures/manual-workspace.php');
const metadata=endpoint.slice(endpoint.indexOf('$withFiscalResult=static function'),endpoint.indexOf("if(in_array($action,['SPECIALIST_WORKSPACE_PREVIEW'"));
assert.match(metadata,/can_repeat/);
assert.match(metadata,/UC004_COMMITTED/);
assert.match(metadata,/UUID_FACTURA=\?/);
assert.match(metadata,/NUM_VISIBLE.*!==.*num_visible/);
assert.match(metadata,/ESTAT_AEAT/);
assert.doesNotMatch(metadata,/INSERT INTO|UPDATE factura|->registerPayment\(|->issueInvoice\(/);
assert.match(php,/WHERE NUM_VISIBLE=\? AND BINARY NUM_VISIBLE=BINARY \? LIMIT 2 FOR UPDATE/);
assert.match(php,/\$f=self::invoice\(\$tx,\$invoice\)/);
assert.match(php,/if\(count\(\$unresolved\)>1\)return \['ok'=>true,'status'=>'TPV_REVIEW'\]/);
const readOnly=php.slice(php.indexOf("if($action!=='TPV_COLLECTION_START')"),php.indexOf("if(!self::enabled(self::COLLECT)||"));
assert.doesNotMatch(readOnly,/self::reserve\(|->registerPayment\(|->issueInvoice\(/);
assert.match(readOnly,/InvoicePaymentReservationGuard::assertAvailable/);
const transfer=read('sif/src/Service/ManualIndependentTransferService.php');
assert.match(transfer,/ManualIndependentTpvService::withCommand/);
assert.match(transfer,/InvoicePaymentReservationGuard::assertAvailable/);
assert.match(transfer,/->assertOrdinary/);
assert.match(transfer,/->assertNoBypass/);
assert.match(transfer,/->findByExternalReceipt\(\$db,\$payload,true\)/);
assert.match(transfer,/->registerPaymentInTransaction/);
assert.match(transfer,/PaymentActionGateway/);
assert.match(transfer,/manual_workspace_acl_roles/);
assert.match(transfer,/SIF_UC002_ORDINARY_CORE_ENABLED/);
assert.match(transfer,/SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED/);
assert.doesNotMatch(transfer,/issueInvoice\(|makeLegacy\(|INSERT INTO payment_transaction/);
assert(transfer.indexOf("if(!$confirm)return ['status'=>'TRANSFER_PREVIEW'")<transfer.indexOf('->registerPaymentInTransaction'));
assert(transfer.indexOf("'COMMITTED',[")<transfer.indexOf('->run($context,$operation)'));
class El{
 constructor(tag='',value=''){this.tag=tag;this.textContent=value;this.value='';this.children=[];this.events={};this.hidden=false;this.disabled=false;this.readOnly=false;}
 get childNodes(){return this.children;}
 append(...nodes){for(const x of nodes){if(x.parent)x.parent.children=x.parent.children.filter(y=>y!==x);x.parent=this;this.children.push(x);}}
 prepend(...nodes){for(const x of nodes){if(x.parent)x.parent.children=x.parent.children.filter(y=>y!==x);x.parent=this;this.children.unshift(x);}}
 replaceChildren(...nodes){this.children=[];this.append(...nodes);}
 addEventListener(event,cb){this.events[event]=cb;}
 showModal(){this.open=true;}
 close(){this.open=false;}
}
const id='11111111-1111-4111-8111-111111111111',command='22222222-2222-4222-8222-222222222222',other='33333333-3333-4333-8333-333333333333';
function harness(saved=null){
 const ids={},storage=new Map(saved?[['prisma-manual-tpv-collection',JSON.stringify(saved)]]:[]),calls=[];
 const get=id=>ids[id]??(ids[id]=id==='manual-collection-method'?Object.assign(new El(),{value:'TPV',options:[{},{}]}):new El());
 let response,confirmation='';
 const context={document:{getElementById:get},root:{dataset:{environment:'development'}},
  busy:false,linkedDispatching:false,lastIssuedResult:null,decimalText:x=>String(x).trim().replace(',','.'),newCommandId:()=>command,
  validFiscalUuid:x=>typeof x==='string'&&/^[a-f0-9-]{36}$/.test(x),window:{confirm:text=>{confirmation=text;return true;}},
  sessionStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},
  node:(tag,value,cls)=>Object.assign(new El(tag,value),{className:cls}),
  renderTpvCheckout:(data,target)=>target.replaceChildren(new El('p',data.status)),
  callApi:async(action,body)=>{calls.push({action,body});if(response instanceof Error)throw response;return response;}
 };
 vm.createContext(context);
 vm.runInContext(js.slice(js.indexOf("  const collectionPanel=document"),js.indexOf("  issueButton.addEventListener('click'")),context);
 return {get,storage,calls,context,respond:r=>response=r,confirmation:()=>confirmation};
}
function verified(num='A2026/125',uuid=id,amount='60.00',available=true){
 return {status:'NOT_RESERVED',invoice_uuid:uuid,num_visible:num,invoice_total:'80.00',outstanding:amount,execution_available:available};
}
(async()=>{
 const h=harness(),invoice=h.get('manual-tpv-invoice'),amount=h.get('manual-tpv-amount'),start=h.get('manual-tpv-collection-start'),status=h.get('manual-tpv-collection-status');
 invoice.value='A2026/125';invoice.events.input();
 assert(start.disabled);
 await start.events.click();
 assert.equal(h.calls.length,0,'typing number does not authorize TPV');
 h.respond(verified());await status.events.click();
 assert.equal(h.calls[0].action,'TPV_COLLECTION_LOOKUP');
 assert.deepEqual(JSON.parse(JSON.stringify(h.calls[0].body)),{invoice_number:'A2026/125'});
 assert.equal(amount.value,'60.00');assert(!start.disabled);
 amount.value='60.01';amount.events.input();assert(start.disabled);await start.events.click();assert.equal(h.calls.length,1);
 invoice.value='A2026/126';invoice.events.input();assert(start.disabled);assert.equal(amount.value,'');
 h.respond(verified('A2026/126',other,'0.00'));await status.events.click();assert(start.disabled);
 invoice.value='A2026/125';invoice.events.input();
 h.respond(verified('A2026/125',id,'60.00',false));await status.events.click();assert(start.disabled,'flags or reservation may block START');
 h.respond(verified());await status.events.click();assert(!start.disabled);
 amount.value='20.00';amount.events.input();
 h.respond(new Error('timeout'));await start.events.click();assert(start.disabled&&invoice.readOnly);
 assert.deepEqual(JSON.parse(h.storage.get('prisma-manual-tpv-collection')),{invoice_uuid:id,command_id:command});
 assert.equal(h.calls.at(-1).action,'TPV_COLLECTION_START');assert.match(h.confirmation(),/A2026\/125/);
 assert.equal(h.calls.at(-1).body.amount,'20.00');assert.equal(h.calls.at(-1).body.confirmed,true);
 await start.events.click();assert.equal(h.calls.at(-1).action,'TPV_COLLECTION_START');
 h.respond({status:'TPV_SETTLED',invoice_uuid:id,num_visible:'A2026/125',command_id:command});
 await status.events.click();assert.equal(h.calls.at(-1).action,'TPV_COLLECTION_STATUS');assert(start.disabled);assert(!invoice.readOnly);assert(!h.storage.size);
 h.respond(verified('A2026/125',id,'40.00'));await status.events.click();assert(!start.disabled);assert.equal(amount.value,'40.00');
 const saved=harness({invoice_uuid:id,command_id:command});
 assert(saved.get('manual-tpv-invoice').readOnly);assert(saved.get('manual-tpv-collection-start').disabled);
 saved.respond({status:'TPV_PENDING',invoice_uuid:id,num_visible:'A2026/125',command_id:command});
 await saved.get('manual-tpv-collection-status').events.click();assert.equal(saved.calls[0].action,'TPV_COLLECTION_STATUS');assert.equal(saved.get('manual-tpv-invoice').value,'A2026/125');
 const foreign=harness();foreign.get('manual-tpv-invoice').value='A2026/125';
 foreign.respond({status:'TPV_REVIEW',invoice_uuid:id,num_visible:'A2026/125'});
 await foreign.get('manual-tpv-collection-status').events.click();
 assert(foreign.get('manual-tpv-collection-start').disabled);assert(!foreign.storage.size);
 // The same lookup can authorize transfer even when Redsys is unavailable.
 const t=harness(),ti=t.get('manual-tpv-invoice'),ta=t.get('manual-tpv-amount'),ts=t.get('manual-tpv-collection-status');
 const method=t.get('manual-collection-method'),ref=t.get('manual-collection-reference'),date=t.get('manual-collection-date');
 const bank=t.get('manual-collection-bank'),bankReview=t.get('manual-collection-reviewed');
 const preview=t.get('manual-collection-transfer-preview'),confirm=t.get('manual-collection-transfer-confirm');
 ti.value='A2026/125';ti.events.input();t.respond({...verified('A2026/125',id,'60.00',false),transfer_available:true});
 await ts.events.click();assert.equal(method.value,'TRANSFER');assert(!ta.disabled);
 assert(t.get('manual-tpv-collection-start').disabled);assert(preview.disabled);
 ta.value='25';ref.value='BANK-TEST-1';date.value='2026-01-02';bank.value='BBVA';ref.events.input();
 assert(!preview.disabled);assert(confirm.disabled);
 t.respond({status:'TRANSFER_REFERENCE_CHECK',invoice_uuid:id,command_id:command,reference_status:'FOUND',no_money_write:true});
 await preview.events.click();assert(confirm.disabled);assert(!t.storage.size);
 assert.match(t.get('manual-tpv-collection-result').textContent,/ja consta al SIF/);
 const quote={status:'TRANSFER_PREVIEW',invoice_uuid:id,command_id:command,num_visible:'A2026/125',amount:'25.00',outstanding:'60.00',remaining:'35.00',fingerprint:'a'.repeat(64),reference_status:'NOT_FOUND',no_money_write:true};
 t.respond(quote);await preview.events.click();
 assert.equal(t.calls.at(-1).action,'INDEPENDENT_TRANSFER_PREVIEW');assert.equal(t.calls.at(-1).body.transfer.amount,'25.00');
 assert(!t.storage.size);assert(confirm.disabled);
 bankReview.checked=true;bankReview.events.change();assert(!confirm.disabled);
 ref.value='BANK-TEST-2';ref.events.input();assert(confirm.disabled);assert(!bankReview.checked);
 t.respond(quote);await preview.events.click();bankReview.checked=true;bankReview.events.change();
 t.respond(new Error('timeout'));await confirm.events.click();
 assert(ti.readOnly&&confirm.disabled);
 assert.equal(t.calls.at(-1).action,'INDEPENDENT_TRANSFER_CONFIRM');assert.equal(t.calls.at(-1).body.bank_reviewed,true);
 assert.deepEqual(JSON.parse(t.storage.get('prisma-manual-tpv-collection')),{invoice_uuid:id,command_id:command,method:'TRANSFER'});
 assert(!JSON.stringify([...t.storage]).includes('BANK-TEST'));
 const reopened=harness({invoice_uuid:id,command_id:command,method:'TRANSFER'});
 reopened.respond({status:'TRANSFER_COMMITTED',invoice_uuid:id,command_id:command,uuid_payment:other,num_visible:'A2026/125',amount:'25.00',remaining:'35.00'});
 await reopened.get('manual-tpv-collection-status').events.click();
 assert.equal(reopened.calls[0].action,'INDEPENDENT_TRANSFER_RECOVER');
 assert.deepEqual(JSON.parse(JSON.stringify(reopened.calls[0].body)),{invoice_uuid:id,command_id:command});
 assert(!reopened.storage.size);assert(!reopened.get('manual-tpv-invoice').readOnly);
 t.respond({status:'TRANSFER_CLOSED',invoice_uuid:id,command_id:command});await ts.events.click();
 assert.equal(t.calls.at(-1).action,'INDEPENDENT_TRANSFER_RECOVER');assert(!t.storage.size);assert(confirm.disabled);
 const totals=new Function('node','euroText',js.slice(js.indexOf('  function projectedMoney('),js.indexOf('  function refreshScopeHighlight('))+'return projectedTotals;')((tag,value,cls)=>Object.assign(new El(tag,value),{className:cls}),v=>String(v)+' €');
 assert.equal(totals({pending:'0.00'}).children[2].className,'paid');
 assert.equal(totals({pending:'10.00'}).children[2].className,'pending');
 assert.equal(totals({pending:null}).children[2].className,'unverified');
 assert.equal(totals({paid:'',net:null,pending:'not-an-amount'}).children[0].className,'unverified');
 assert.equal(totals({paid:'',net:null,pending:'not-an-amount'}).children[1].children[1].textContent,'Per confirmar');
 const defaultMode=new Function(js.slice(js.indexOf('  function projectedMoney('),js.indexOf('  function projectedTotals('))+'return defaultLinkedCollectionMode;')();
 const options=['NONE','TRANSFER','TPV','TPV_NEW','EXISTING'];
 assert.equal(defaultMode(options,{pending:'60.00',paid:'0.00'},[]),'NONE');
 assert.equal(defaultMode(options.slice(1),{pending:'20.00',paid:'40.00'},[{num_visible:'F1'}]),'TRANSFER');
 assert.equal(defaultMode(options.slice(1),{pending:'0.00',paid:'60.00'},[]),'EXISTING');
 assert.equal(defaultMode(['TPV','EXISTING'],{historical_search:true},[]),'EXISTING');
 assert.equal(defaultMode(['TRANSFER','TPV_NEW'],{pending:'60.00'},[]),'TRANSFER');
 const states=new Function('node',js.slice(js.indexOf('  function linkedPaymentStatus('),js.indexOf('  function separateFiscalReview('))+'return {invoiceTypeLabel,invoiceStateBadge,paymentStateBadge};')((tag,value,cls)=>Object.assign(new El(tag,value),{className:cls}));
 assert.equal(states.invoiceTypeLabel('F1'),'Ordinària');
 assert.equal(states.invoiceTypeLabel('R1'),'Rectificativa');
 assert.equal(states.invoiceStateBadge('ISSUED').textContent,'Emesa');
 assert.equal(states.paymentStateBadge('PARTIAL').textContent,'Pagada parcialment');
 assert.match(states.paymentStateBadge('PAID').className,/manual-state-confirmed/);
 assert.equal(states.paymentStateBadge(null).textContent,'Estat de cobrament pendent de verificar');

 const separate=new Function('node',js.slice(js.indexOf('  function separateFiscalReview('),js.indexOf('  function appendFiscalResultSummary('))+'return separateFiscalReview;')((tag,value,cls)=>Object.assign(new El(tag,value),{className:cls}));
 const target=new El(),mail=new El(),pdf=new El(),stages=[];target.append(pdf);
 separate(target,mail,()=>true,n=>stages.push(n));const review=target.children[0];
 assert(mail.hidden&&!review.hidden&&review.children[0]===pdf);
 review.children[1].events.click();assert(review.hidden&&!mail.hidden);assert.equal(stages.at(-1),4);
 mail.children[0].events.click();assert(!review.hidden&&mail.hidden);assert.equal(stages.at(-1),3);
 // Ordinary linked review requires explicit approval; stale revisions and
 // synthetic clicks must not advance, even if a disabled button is invoked.
 const linkedTarget=new El(),linkedMail=new El(),approval=new El('input'),edit=new El('button'),linkedStages=[];
 let current=true;
 linkedTarget.append(new El('article'));
 separate(linkedTarget,linkedMail,()=>current,n=>linkedStages.push(n),approval,edit);
 const linkedReview=linkedTarget.children[0],actions=linkedReview.children.at(-1),forward=actions.children.at(-1);
 assert.equal(actions.children[0],edit);assert(forward.disabled);
 forward.events.click();assert(linkedMail.hidden);assert.equal(linkedStages.length,0);
 approval.checked=true;approval.events.change();assert(!forward.disabled);
 forward.events.click();assert(!linkedMail.hidden);assert.equal(linkedStages.at(-1),4);
 linkedMail.children[0].events.click();assert(linkedMail.hidden);assert.equal(linkedStages.at(-1),3);
 approval.checked=false;approval.events.change();assert(forward.disabled);
 forward.events.click();assert(linkedMail.hidden);
 approval.checked=true;current=false;approval.events.change();assert(forward.disabled);
 forward.events.click();assert(linkedMail.hidden);
 console.log('PASS independent TPV and transfer lookup, amount, preview, review and recovery controls, verified balances and separate fiscal review/mail');
})().catch(error=>{console.error(error);process.exitCode=1;});
