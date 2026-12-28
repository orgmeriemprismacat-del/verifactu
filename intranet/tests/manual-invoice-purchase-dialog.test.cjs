'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const html=read('intranet/app/pages/facturacio-crear-factura-manual.php');
const css=read('intranet/public/css/facturacio-crear-factura-manual.css');
const ajax=read('intranet/app/ajax/facturacio/facturaManual.php');
const client=read('intranet/app/SifInternalApiClient.php');
const endpoint=read('sif/public/api/students/economics.php');
new Function(js);
assert.match(html,/<dialog id="manual-tpv-collection"/);
assert.match(html,/<dialog id="manual-enrollment-info-dialog"/);
assert.doesNotMatch(html,/<details id="manual-tpv-collection"/);
assert.match(html,/<div class="manual-independent-actions">[\s\S]*id="manual-independent-entry"[\s\S]*id="manual-tpv-collection-open"/);
assert.match(html,/id="manual-tpv-collection-from-result" hidden/);
assert.match(css,/\.manual-dialog:not\(\[open\]\)/);
assert.match(js,/collectionPanel\.showModal\(\)/);
assert.match(js,/collectionInvoice\.readOnly/);
assert.match(js,/TPV_COLLECTION_START/);
assert.match(js,/TPV_COLLECTION_STATUS/);
assert.match(js,/\['TPV_NEW','Cobrar ara amb targeta'\]/);
// NONE is a read-only proposal for an unpaid purchase; it is not a receipt.
assert.match(js,/if\(!\['NONE','TRANSFER','EXISTING','TPV'\]\.includes\(m\)\)return;const collection=\{mode:m\}/);
assert.match(js,/if\(m!=='NONE'\)collection.reference=reference.value.trim\(\)/);
assert.match(js,/confirm.hidden=m==='TPV_NEW'/);
assert.match(js,/confirm.textContent=m==='NONE'\?'Preparar factura pendent'/);
assert.match(js,/date.required=amount.required=\['TRANSFER','TPV'\].includes\(m\)/);
assert.match(js,/referenceKindBox.hidden=!hasBoth/);
assert.match(js,/callApi\('COURSE_PAYMENT_INVITATION'/);
assert.doesNotMatch(js,/\/enllac-pagament-curs\.php\?idInsc=/);
assert.match(endpoint,/CoursePaymentContinuationLink::nativeUrl/);
assert.match(endpoint,/PaymentAccessOtpService::assertEnabled/);
assert.match(endpoint,/PaymentLinkSourceBlockGuard/);
assert.match(client,/otp_required/);
assert.match(js,/scope\.kind==='CURS'&&scope\.members\.length===1/);
assert.match(js,/scope\.historical_search===true&&key!=='EXISTING'&&key!=='TPV'/);
assert.match(js,/info\.addEventListener\('click',\(\)=>inspectEnrollment\(scope\.key\)\)/);
assert.match(ajax,/\$stage='AJAX_LINKED_SETTLEMENT';\s*\$result=SifInternalApiClient::/);
assert.match(ajax,/'AJAX_LINKED_SETTLEMENT'=>'No es pot completar la comprovació del cobrament al SIF\.'/);
assert.match(client,/409=>\[match\(\$reply\['reason'\]\?\?null\)/);
assert.match(client,/INTRA_MANUAL_LINKED_REPLY http=%d code=%s pay_ref=%s/);
assert.match(endpoint,/SIF_MANUAL_LINKED_SETTLEMENT ref=%s stage=%s http=%d reason=%s/);
assert.match(endpoint,/\$error instanceof \\DomainException\?409/);
assert.match(endpoint,/\$cause instanceof \\PDOException/);
class Element {
  constructor(tag,text=''){this.tag=tag;this.textContent=text;this.children=[];this.attrs={};this.hidden=false;this.open=false;}
  append(...x){this.children.push(...x);}
  replaceChildren(...x){this.children=x;}
  setAttribute(n,v){this.attrs[n]=v;}
  showModal(){this.open=true;}
  close(){this.open=false;}
}
const start=js.indexOf('  function purchaseKindBadge(');
const end=js.indexOf('  async function selectEnrollment(',start);
assert(start>=0&&end>start);
const calls=[],renders=[],pending=[];
const context={
  node:(tag,text,className)=>Object.assign(new Element(tag,text),{className}),
  linked:{hidden:false},issueRecoveryPending:false,issueDispatched:false,
  enrollmentGeneration:5,enrollmentInfoGeneration:0,enrollmentSearchId:'read-only-search',
  selectedScopeKey:'I:selected',enrollmentDetailGeneration:8,
  enrollmentInfoBody:new Element('div'),enrollmentInfoDialog:new Element('dialog'),
  showScopeDetail:(scope,chosen,target)=>renders.push({scope,chosen,target}),
  callApi:(action,body)=>{calls.push({action,body});return new Promise(resolve=>pending.push(resolve));}
};
vm.createContext(context);vm.runInContext(js.slice(start,end),context);
for (const [kind,label,color,icon] of [
  ['CURS','Curs','lightBlue','person'],['PACK','Pack','lightPurple','widgets'],['GRUP','Grup','lightOrange','group'],
  ['REGAL','Regal','lightGreen','card_giftcard'],['USOC','USOC','lightRose','account_balance']
]){
  const badge=context.purchaseKindBadge(kind);
  assert.match(badge.className,new RegExp(color));
  assert.equal(badge.children[0].textContent,icon);
  assert.equal(badge.children[0].attrs['aria-hidden'],'true');
  assert.equal(badge.children[1].textContent,label);
}
const scope=key=>({status:'ENROLLMENT_SCOPE_READ_ONLY',scope:{key,members:[{enrollment_id:1}],can_issue_invoice:false,can_register_payment:false}});
(async()=>{
  const first=context.inspectEnrollment('I:first');
  assert(context.enrollmentInfoDialog.open);
  assert.equal(calls[0].action,'SELECT_ENROLLMENT_SCOPE');
  assert.equal(calls[0].body.search_id,'read-only-search');
  const second=context.inspectEnrollment('I:second');
  pending[0](scope('I:first'));await first;
  assert.equal(renders.length,0,'stale response cannot replace current dialog');
  pending[1](scope('I:second'));await second;
  assert.equal(renders.length,1);
  assert.equal(renders[0].scope.key,'I:second');
  assert.equal(renders[0].chosen,false);
  assert.equal(renders[0].target,context.enrollmentInfoBody);
  assert.equal(context.selectedScopeKey,'I:selected');
  assert.equal(context.enrollmentDetailGeneration,8);
  const closed=context.inspectEnrollment('I:closed');
  context.enrollmentInfoDialog.close();pending[2](scope('I:closed'));await closed;
  assert.equal(renders.length,1,'closed dialog ignores in-flight response');
  const invalid=context.inspectEnrollment('I:invalid');
  pending[3](scope('I:other'));await invalid;
  assert.equal(renders.length,1,'unexpected scope cannot render');
  assert.match(context.enrollmentInfoBody.children[0].textContent,/Àmbit no confirmat/);
  console.log('PASS purchase badges, independent modal, isolated read-only detail, stale-response rejection, TPV routing and diagnostic boundaries');
})().catch(error=>{console.error(error);process.exitCode=1;});
