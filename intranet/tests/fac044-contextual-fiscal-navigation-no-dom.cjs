// Presentation contracts only: no HTTP, fiscal emission or economic mutation.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const read=p=>fs.readFileSync(__dirname+'/../'+p,'utf8');
const b=read('public/js/baixa-curs.js'), g=read('public/js/gestio-devolucions.js');
const m=read('public/js/facturacio-crear-factura-manual.js'), p=read('app/pages/gestio-devolucions.php');
const segment=(s,a,z)=>{const start=s.indexOf(a),end=s.indexOf(z,start);assert.ok(start>=0&&end>start);return s.slice(start,end);};
const ctx={};
vm.runInNewContext(segment(b,'    const euro =','    function validProposal')+
    segment(b,'    function nativeFiscalReview','    function signedApplication')+
    segment(b,'    function payLinkClear','    function showReview')+
    segment(b,'    function decisionMessage','    // A lost response')+
    segment(g,'const invoiceUuid =','function invoiceCanQuery').split('\n')[0]+'\n'+
    segment(g,'function caseInvoiceAccountingUrl','function bindInvoiceDocuments')+
    segment(m,'  function rectificationSearchSuggestion','  const suggestedOriginal')+
    'globalThis.api={nativeRectificationNumber,rectificationNavigationLabel,caseInvoiceAccountingUrl,rectificationSearchSuggestion};',ctx);
const {nativeRectificationNumber,rectificationNavigationLabel,caseInvoiceAccountingUrl,rectificationSearchSuggestion}=ctx.api;
const number='A2026/2956', uuid='72ff9f35-bce7-49c1-a851-8c46c2256b0e';
const reply=()=>({ok:true,phase:'REVIEW',approval_enabled:true,review_stored:true,ticket:'a'.repeat(64),withdrawal_reference:'CANCEL-'+'b'.repeat(32),
    draft:{choice:'REVIEW',paid:18000,refund:0,keep:0,hold:18000},
    review:{pay_clear:true,issues:['CLASSIFY','APPROVAL'],documents:[{role:'ROOT',number,total:'180.00'}]}});
assert.equal(nativeRectificationNumber(reply()),number);
assert.equal(rectificationNavigationLabel(reply(),number),'Revisa la factura a Facturació · '+number);
const fresh=reply();delete fresh.review_stored;assert.equal(nativeRectificationNumber(fresh),number);
const required=reply();required.review.native_fiscal_check='REQUIRED';assert.equal(nativeRectificationNumber(required),number);
const auto=reply();auto.review.native_fiscal_check='AUTO';auto.draft={choice:'REFUND_TOTAL',paid:18000,refund:18000,keep:0,hold:0};assert.equal(nativeRectificationNumber(auto),null);
const manualShape=reply();manualShape.draft=auto.draft;manualShape.review.native_fiscal_check='REQUIRED';
manualShape.review.fiscal_auto_document='MANUAL_REVIEW';
assert.equal(nativeRectificationNumber(manualShape),number);
assert.equal(rectificationNavigationLabel(manualShape,number),'Preparar rectificativa · '+number);
const advance={...manualShape,draft:{choice:'REFUND_TOTAL',paid:6000,refund:6000,keep:0,hold:0},review:{...manualShape.review,invoiced_outstanding_cents:12000}};
assert.equal(nativeRectificationNumber(advance),number);
assert.equal(rectificationNavigationLabel(advance,number),'Revisa la factura a Facturació · '+number);

manualShape.review.native_fiscal_check='SCOPE';manualShape.review.fiscal_auto_document='UNVERIFIED';
assert.equal(nativeRectificationNumber(manualShape),null);

for(const modify of [
    r=>r.fiscal_intent_locked=true, r=>r.approval_enabled=false, r=>r.ticket='', r=>r.withdrawal_reference='invalid', r=>r.phase='APPROVED',
    r=>r.review.pay_clear=false, r=>r.review.issues.push('INCOMPLETE'),
    r=>r.review.documents[0].scope='member', r=>r.review.documents[0].scope='unattributed',
    r=>r.review.documents.push({role:'ROOT',number:'A2026/2957',total:'10.00'}),
    r=>r.review.documents.push({role:'RECTIFICATIVE',number:'R2026/1',total:'-180.00'}),
    r=>r.review.documents[0].number='javascript:alert(1)', r=>r.draft.hold=10]) {
    const r=reply();modify(r);assert.equal(nativeRectificationNumber(r),null);
}
assert.equal(caseInvoiceAccountingUrl({uuid_factura:uuid},'1'),'/facturacio/factures/crear-factura-manual/#invoice='+uuid);
assert.equal(caseInvoiceAccountingUrl({uuid_factura:uuid},'0'),null);
assert.equal(caseInvoiceAccountingUrl({uuid_factura:'../'},'1'),null);
assert.equal(rectificationSearchSuggestion('#rectify='+encodeURIComponent(number)),number);
for(const v of ['#rectify=%FF','#rectify=','##rectify=A2026/1','#rectify=a%0Ab','#rectify=javascript%3Aalert(1)','#rectify='+'A'.repeat(41),'#invoice='+uuid]){
    assert.equal(rectificationSearchSuggestion(v),null);
}
const bind=segment(g,'function bindInvoiceDocuments','function openCase');
assert.ok(bind.indexOf('await findCaseInvoice(c,f)')<bind.indexOf('caseInvoiceAccountingUrl(inv,'));
assert.match(bind,/target="_blank" rel="noopener noreferrer" href="'\+esc\(accountingUrl\)/);
assert.match(bind,/dataset\.invoiceDocument==='1'&&pdfs\.length===1/);
assert.match(p,/!\$post && getenv\('SIF_ENV'\)==='development'/);
assert.match(p,/LegacyInvoiceReadAuthorization::assertCanView\(\$user, '\/facturacio\/factures\/crear-factura-manual\/'\)/);
const restore=segment(m,'async function restoreCurrentManualInvoice','  document.getElementById(\'manual-search-btn\')');
assert.match(restore,/if\(current\.status==='NONE'\)[\s\S]*?return true;/);
const handoff=segment(m,'  restoreCurrentManualInvoice().then(async emptyWorkspace','  recoverEntityFromAudit();');
assert.match(handoff,/emptyWorkspace!==true\|\|issueRecoveryPending\|\|issueDispatched\|\|busy\|\|linkedDispatching/);
assert.match(handoff,/originalTerm.value=suggestedOriginal/);
assert.match(handoff,/await rectRecoveryReady/);
assert.match(handoff,/else if\(!noRectificationPending\)/);
assert.match(m,/invoiceTotal\?\{invoice_total:true\}/);
assert.match(m,/scope_kind==='INVOICE_TOTAL'/);
assert.doesNotMatch(handoff.slice(0,handoff.indexOf('if(!tpvHandoffToken)return;')),/requestSubmit\(|callApi\(|searchEnrollments\(/);
assert.match(b,/if \(originalNumber && !pendingApplication\)/);
assert.match(b,/action.textContent=rectificationNavigationLabel\(reply,originalNumber\)/);
assert.match(b,/action.className=fiscalTreatmentPending\(reply.review,reply.draft\)\?'btn btn-outline-secondary me-2':'btn btn-primary me-2'/);
console.log('PASS FAC044 independent invoice navigation, exact native rectification suggestion and recovery-first handoff (no mutations)');
