// Actual client guards, isolated from DEV. No HTTP, receipts or mutations.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const cancellation=fs.readFileSync(__dirname+'/../public/js/baixa-curs.js','utf8');
const refunds=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const slice=(s,a,b)=>s.slice(s.indexOf(a),s.indexOf(b));
class Element {
    constructor(){this.children=[];this.textContent='';this.disabled=false;this.isConnected=true;}
    append(...children){this.children.push(...children);}
    get childElementCount(){return this.children.length;}
}
const cx={document:{createElement:()=>new Element()}};
vm.runInNewContext(slice(cancellation,'    const euro =','    function validProposal(')+
    slice(cancellation,'    function nativeFiscalReview(','    function reviewLinks(')+
    slice(cancellation,'    function documentLabel(','    // A lost response')+
    ';globalThis.api={nativeFiscalReview,signedApplication,showReview,applicationFailure};',cx);
const a=cx.api;
const root={role:'ROOT',number:'F-1',total:'180.00'};
const rect={role:'RECTIFICATIVE',number:'R-1',total:'-180.00'};
const draft={paid:18000,hold:18000,refund:0,keep:0,choice:'REVIEW'};
const review={documents:[root],issues:['CLASSIFY','APPROVAL'],pay_clear:true,refund:0,keep:0,hold:18000};
const reply={ok:true,phase:'REVIEW',approval_enabled:true,ticket:'a'.repeat(64),withdrawal_reference:'CANCEL-'+'b'.repeat(32),draft,review};
assert.equal(a.nativeFiscalReview(review,draft).rectificationRequired,true);
assert.equal(a.signedApplication(reply),null);
const messages=new Element();
a.showReview(messages,review,true,draft);
const lines=messages.children[0].children.map(x=>x.textContent).join(' ');
assert.match(lines,/Cal revisar la factura abans de decidir si correspon una rectificativa/);
assert.match(lines,/No s’ha acordat cap devolució/);
assert.doesNotMatch(lines,/ha de validar i emetre/);
assert.match(lines,/Desa i comprova la baixa/);
assert.match(lines,/sense reservar diners ni confirmar la baixa/);
assert.doesNotMatch(lines,/proves signades/);
const rectified={...reply,review:{...review,documents:[root,rect],issues:['RECTIFIED','APPROVAL']}};
assert.equal(a.signedApplication(rectified).ticket,reply.ticket);
const fullInvoicePartialPaid={...reply,draft:{paid:6000,hold:0,refund:6000,keep:0,choice:'REFUND_TOTAL'}};
const partialDraft={...reply,draft:{paid:18000,hold:0,refund:6000,keep:12000,choice:'REFUND_PARTIAL'}};
const withRect=(r,total)=>({...r,review:{...rectified.review,documents:[root,{...rect,total}]}});
assert.equal(a.signedApplication(withRect(reply,'-60.00')),null);
assert.equal(a.signedApplication(withRect(fullInvoicePartialPaid,'-60.00')),null);
assert.equal(a.signedApplication(withRect(fullInvoicePartialPaid,'-180.00')).ticket,reply.ticket);
assert.equal(a.signedApplication(withRect(partialDraft,'-59.99')),null);
assert.equal(a.signedApplication(withRect(partialDraft,'-60.00')).ticket,reply.ticket);
const autoPartial={...partialDraft,review:{...partialDraft.review,native_fiscal_check:'AUTO',refund:6000,keep:12000,hold:0}};
assert.equal(a.nativeFiscalReview(autoPartial.review,autoPartial.draft).autoRectification,true);
assert.equal(a.signedApplication(autoPartial).ticket,reply.ticket);
const rejectedAuthority={...autoPartial,review:{...autoPartial.review,
    fiscal_auto_preflight:{ready:false,reason:'AL012_FISCAL_UC074_ROLES_CONFIG',message:'Cal revisar els rols fiscals UC074.'}}};
assert.equal(a.signedApplication(rejectedAuthority),null);
const rejectedMessage=new Element();a.showReview(rejectedMessage,rejectedAuthority.review,true,rejectedAuthority.draft);
const rejectedText=rejectedMessage.children[0].children.map(x=>x.textContent).join(' ');
assert.match(rejectedText,/Cal revisar els rols fiscals UC074/);
assert.match(rejectedText,/No s’ha emès cap rectificativa/);
assert.doesNotMatch(rejectedText,/En confirmar la decisió econòmica, el SIF comprovarà si pot emetre/);
assert.equal(a.signedApplication({...autoPartial,review:{...autoPartial.review,fiscal_auto_preflight:{ready:true}}}).ticket,reply.ticket);
assert.equal(a.signedApplication({...autoPartial,review:{...autoPartial.review,fiscal_auto_preflight:null}}),null);
for(const [state,check,expected] of [
    ['MANUAL_REVIEW','REQUIRED',/no està dins l’abast de la rectificació automàtica/],
    ['UNVERIFIED','SCOPE',/No s’ha pogut verificar la factura original/],
]){
    const rejected={...autoPartial,review:{...autoPartial.review,native_fiscal_check:check,fiscal_auto_document:state}};
    assert.equal(a.signedApplication(rejected),null);
    const diagnostic=new Element();a.showReview(diagnostic,rejected.review,true,rejected.draft);
    const message=diagnostic.children[0].children.map(x=>x.textContent).join(' ');
    assert.match(message,expected);
    assert.doesNotMatch(message,/En confirmar la decisió econòmica, el SIF comprovarà si pot emetre/);
}


const instalmentDraft={...partialDraft.draft,paid:6000,refund:2000,keep:4000};
const instalment={...autoPartial,draft:instalmentDraft,review:{...autoPartial.review,
    documents:[{...root,total:'60.00'}],issues:['CLASSIFY','INSTALMENTS','APPROVAL'],
    refund:2000,keep:4000,outstanding_cents:12000,invoiced_outstanding_cents:0}};
assert.equal(a.signedApplication(instalment).ticket,reply.ticket);
const instMessage=new Element();a.showReview(instMessage,instalment.review,true,instalment.draft);
assert.match(instMessage.children[0].children.map(x=>x.textContent).join(' '),/120,00.*només cobreix el pagament rebut/);
const advance={...instalment,review:{...instalment.review,documents:[root],native_fiscal_check:'REQUIRED',invoiced_outstanding_cents:12000}};
assert.equal(a.signedApplication(advance),null);
const advanceMessage=new Element();a.showReview(advanceMessage,advance.review,true,advance.draft);
assert.match(advanceMessage.children[0].children.map(x=>x.textContent).join(' '),/facturat però no cobrat: 120,00.*Facturació/);
const advanceText=advanceMessage.children[0].children.map(x=>x.textContent).join(' ');
assert.match(advanceText,/la baixa no decideix si s’extingeix el deute ni l’import de la rectificativa/);
assert.doesNotMatch(advanceText,/ha de validar i emetre/);
// Even a contradictory AUTO projection cannot invite a fresh issue while
// the same response identifies already invoiced unpaid money.
const contradictory={...advance,review:{...advance.review,native_fiscal_check:'AUTO',fiscal_auto_preflight:{ready:true}}};
assert.equal(a.signedApplication(contradictory),null);
const contradictoryMessage=new Element();a.showReview(contradictoryMessage,contradictory.review,true,contradictory.draft);
assert.doesNotMatch(contradictoryMessage.children[0].children.map(x=>x.textContent).join(' '),/En confirmar la decisió econòmica, el SIF comprovarà si pot emetre/);


const autoMessage=new Element();a.showReview(autoMessage,autoPartial.review,true,autoPartial.draft);
assert.match(autoMessage.children[0].children.map(x=>x.textContent).join(' '),/rectificativa de -60,00/);
assert.equal(a.signedApplication({...autoPartial,review:{...autoPartial.review,pay_clear:false}}),null);
for(const check of ['SCOPE','AMOUNT','REQUIRED','RETENTION'])
    assert.equal(a.signedApplication({...autoPartial,review:{...autoPartial.review,native_fiscal_check:check}}),null);
assert.equal(a.signedApplication({...reply,review:{...reply.review,native_fiscal_check:'AUTO'}}),null);

for(const value of ['0.00','60.00','-180.01','malformed']) assert.equal(a.signedApplication(withRect(reply,value)),null);
const twoDocs={...rectified,review:{...rectified.review,documents:[root,rect,{...rect,number:'R-2'}]}};
assert.equal(a.signedApplication(twoDocs),null);
const insufficient=withRect(reply,'-60.00'), warning=new Element();
a.showReview(warning,insufficient.review,true,insufficient.draft);
assert.match(warning.children[0].children.map(x=>x.textContent).join(' '),/no allibera l’import/);

for(const choice of ['REFUND_TOTAL','REFUND_PARTIAL']){
    const refund=choice==='REFUND_TOTAL'?18000:9000;
    assert.equal(a.signedApplication({...reply,draft:{paid:18000,hold:0,refund,keep:18000-refund,choice}}),null);
}
assert.equal(a.signedApplication({...reply,draft:{paid:18000,hold:0,refund:0,keep:18000,choice:'KEEP'}}).ticket,reply.ticket);
for(const scope of ['member','unattributed']){
    const specialist={...reply,review:{...review,documents:[{...root,scope}]}};
    assert.equal(a.nativeFiscalReview(specialist.review,draft),null);
    assert.equal(a.signedApplication(specialist).ticket,reply.ticket);
}
assert.equal(a.signedApplication({...rectified,review:{...rectified.review,pay_clear:false}}),null);
assert.equal(a.signedApplication({...rectified,approval_enabled:false}),null);
// Authenticated fixed validation messages retain their PAY diagnostic and
// always require recovery. Unknown, incomplete or successful replies do not.
for(const status of [403,409,422,503]){
    const detail=a.applicationFailure({status,responseJSON:{ok:false,message:'Falta la rectificativa corresponent.'}});
    assert.match(detail,/Falta la rectificativa corresponent/);
    assert.match(detail,/Recupera la preparació/);
}
for(const xhr of [null,{status:200,responseJSON:{ok:true,message:'No mostrar'}},
    {status:409,responseJSON:{ok:true,message:'No mostrar'}},{status:500,responseJSON:{ok:false,message:'No mostrar'}}]){
    assert.doesNotMatch(a.applicationFailure(xhr),/No mostrar/);
    assert.match(a.applicationFailure(xhr),/Recupera la preparació/);
}

// Lock all mutations when the response is uncertain; recover read-only controls
// even if a document request finishes after the economic request starts.
const control=(selector,disabled=false)=>Object.assign(new Element(),{disabled,matches:s=>s.split(', ').includes(selector)});
const invoice=control('[data-invoice-row]'),proof=control('[data-proof]',true),pdf=control('#caseInvoicePdf',true);
const command=control('[data-command]'),unavailable=control('[data-invoice-row]',true),tab=control('tab'),close=control('close'),back=control('back');
const nodes={modal:{querySelectorAll:()=>[invoice,proof,pdf,command,unavailable,tab,close,back]},
    close,barBack:back,tabs:{querySelectorAll:()=>[tab]}};
const lockCx={$:id=>nodes[id]};
vm.runInNewContext(slice(refunds,'let activeRequest=null;','const canLink=')+
    ';globalThis.api={beginCaseRequest,endCaseRequest,finishCaseConsultation,staleCases};',lockCx);
const b=lockCx.api;
const request=b.beginCaseRequest({case_id:'fixture'});
assert.equal(command.disabled,true);
b.finishCaseConsultation(proof);
assert.equal(proof.disabled,true);
b.finishCaseConsultation(pdf);
b.endCaseRequest(request,false);
for(const button of [invoice,proof,pdf,tab,close,back])assert.equal(button.disabled,false);
assert.equal(command.disabled,true);
assert.equal(unavailable.disabled,true);
assert.equal(b.beginCaseRequest({case_id:'fixture'}),null);
assert.match(refunds,/const current=n=>\$\('modal'\)\.open&&/);
console.log('PASS FAC044 native fiscal prerequisite, ordinary/specialist distinction, and consultation after uncertain write');
