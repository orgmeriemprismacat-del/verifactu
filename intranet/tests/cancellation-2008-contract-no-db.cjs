// Cross-channel source digest parity and pure JS boundary regressions. No DB/DOM.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const repo = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(repo,p),'utf8');
const select = s => s.match(/SELECT ID,DNI,[\s\S]*?FROM inscripcions i WHERE ID=\?/)[0].replace(/\s+/g,' ');
assert.equal(select(read('intranet/app/IntranetCancellationCommand.php')),
    select(read('sif/src/Service/EnrollmentCancellationWebApproval.php')));
console.log('PASS matching WEB/SIF source column order');
const context = {window:{}};
const script = read('intranet/public/js/baixa-curs.js');
assert(script.includes('window.PrismaBaixa = {init};'));
// Test-only exposure of the pure helpers, not an additional browser API.
vm.runInNewContext(script.replace('window.PrismaBaixa = {init};','window.PrismaBaixa = {init,amount,decisionMessage,signedApplication,recordedSummary};'),context);
const {amount,decisionMessage}=context.window.PrismaBaixa;
let count=0;
for(const [raw,expected] of [['1',100],['30,00',3000],['0.01',1],['89.99',8999],['90',null],['0',null],['-1',null],['1e1',null],['12.345',null],['',null]]) {
    assert.equal(amount(raw,9000),expected); count++;
}
for(const [choice,refund,valid] of [['KEEP',0,true],['REFUND_TOTAL',9000,true],['REFUND_PARTIAL',3000,true],['REVIEW',0,true],['REFUND_PARTIAL',9000,false],['REFUND_TOTAL',3000,false],['KEEP',100,false],['UNKNOWN',0,false]]) {
    const hold = choice === 'REVIEW' ? 9000 : 0;
    assert.equal(Boolean(decisionMessage({choice,paid:9000,refund,hold,keep:9000-refund-hold})),valid); count++;
}
assert.match(decisionMessage({choice:'NO_PAYMENT',paid:0,keep:0,hold:0,refund:0}),/no extingeix el deute/); count++;
assert.equal(decisionMessage({choice:'NO_PAYMENT',paid:0,keep:0,hold:0,refund:1}),null); count++;
assert.equal(decisionMessage({choice:'REFUND_TOTAL',paid:0,keep:0,hold:0,refund:0}),null); count++;
assert.equal(decisionMessage({choice:'KEEP',paid:9000,refund:0}),null); count++;
assert.equal(decisionMessage({choice:'REFUND_PARTIAL',paid:9000,refund:3000,keep:5999,hold:0}),null); count++;
assert.equal(decisionMessage({choice:'REVIEW',paid:9000,refund:0,keep:9000,hold:0}),null); count++;
console.log('PASS '+count+' pure JS checks');

// The two older owner entry points must not expose the direct legacy
// financial workflow when the existing #2008 mode is selected.
for (const file of ['intranet/app/EnrollmentCancellationEndpoint.php','intranet/app/pages/alumnes-baixa-sif.php']) {
    const source=read(file);
    const guard=source.indexOf('EnrollmentCancellationRuntime::transitionalEnabled()');
    assert(guard>=0);
    const legacy=file.includes('/pages/')?source.indexOf("$_SESSION['csrf_alumnes_lifecycle']"):
        source.indexOf('new EnrollmentCancellationWorkflow(');
    assert(legacy>guard);
}
assert.match(read('intranet/app/IntranetCancellationCommand.php'),/return EnrollmentCancellationRuntime::transitionalEnabled\(\);/);
console.log('PASS dedicated legacy entries fenced in transitional mode');

// Exercise the actual selector without loading other academic editors or issuing requests.
const view=read('intranet/public/js/alumnes-mostrar-alumne.js');
const start=view.indexOf("const enrollment = panel.attr('data-baixa-id')");
const end=view.indexOf("var paymentPanel=panel.hasClass(",start);
assert(start>0 && end>start);
const selectCases=Function('panel','academicEnrollmentId','items',view.slice(start,end)+'return related;');
const cases=[{id:12},{id:'123'}];
assert.deepEqual(selectCases({attr:()=> '12'},'',cases),[cases[0]]);
assert.deepEqual(selectCases({attr:()=> '12'},'123',cases),[cases[0]]);
assert.deepEqual(selectCases({attr:()=>undefined},'123',cases),[cases[1]]);
assert.equal(selectCases({attr:()=> '12'},'',null),null);
console.log('PASS cancellation refund scope');
const refStart=view.indexOf('    function withdrawalCaseReference(');
const refEnd=view.indexOf('    function renderRefunds()',refStart);
assert(refStart>0 && refEnd>refStart);
const reference=Function(view.slice(refStart,refEnd)+'return withdrawalCaseReference;')();
const approved={ok:true,expects_case:true,withdrawal_reference:'CANCEL-'+'b'.repeat(32)};
assert.equal(reference(approved),approved.withdrawal_reference);
for(const invalid of [{ok:false},{expects_case:false},{expects_case:'true'},{withdrawal_reference:'unknown'},
    {withdrawal_reference:42},{withdrawal_reference:approved.withdrawal_reference+'/another'}]){
    assert.equal(reference({...approved,...invalid}),null);
}
console.log('PASS cancellation reference and no-case handling');

const from=script.indexOf('    function reviewLinks(');
const to=script.indexOf('    function showReview(',from);
assert(from>0 && to>from);
const links=Function(script.slice(from,to)+'return reviewLinks;')();
assert.deepEqual(links(['APPROVAL']),[]);
assert.deepEqual(links(['EXCESS','PAID_WITHOUT_INVOICE','INCOMPLETE']).map(([view])=>view),['money','invoice']);
assert.deepEqual(links(['CLASSIFY','RECTIFIED']).map(([view])=>view),['invoice']);
console.log('PASS cancellation reconciliation routes');

const signed = context.window.PrismaBaixa.signedApplication;
const pending = {ok:true,phase:'REVIEW',approval_enabled:true,ticket:'a'.repeat(64),
    withdrawal_reference:'CANCEL-'+'b'.repeat(32),
    draft:{choice:'REFUND_PARTIAL',paid:9000,refund:3000,keep:6000,hold:0},
    review:{pay_clear:true,issues:['APPROVAL'],documents:[{role:'ROOT',total:'90.00'},{role:'RECTIFICATIVE',total:'-30.00'}]}};
assert.deepEqual({...signed(pending)},{ticket:pending.ticket});
const rootOnly={...pending.review,documents:[{role:'ROOT',total:'90.00'}]};
assert.equal(signed({...pending,review:rootOnly}),null);
assert.equal(signed({...pending,review:rootOnly,draft:{choice:'REVIEW',paid:9000,refund:0,keep:0,hold:9000}}),null);
assert.deepEqual({...signed({...pending,review:rootOnly,draft:{choice:'KEEP',paid:9000,refund:0,keep:9000,hold:0}})},{ticket:pending.ticket});
for (const patch of [{phase:'APPROVED'},{approval_enabled:false},{ticket:'bad'},
    {draft:{...pending.draft,keep:0}},{review:{...pending.review,documents:[]}},
    ...[undefined,false,null,1,'true'].map(pay_clear=>({review:{...pending.review,pay_clear}})),
    ...['EXCESS','PAID_WITHOUT_INVOICE','PAY_LINK','PAY_BLOCKED','PAY_PERMISSION','PAY_UNAVAILABLE','PAY_IDENTITY'].map(issue=>({review:{...pending.review,issues:[issue]}}))])
    assert.equal(signed({...pending,...patch}),null);
console.log('PASS signed application ticket and review exclusions');

const groupCases=Function(view.slice(refStart,refEnd)+'return withdrawalCaseGroup;')();
const currentCase={id:12,reference:approved.withdrawal_reference};
const oldCase={id:12,reference:'CANCEL-'+'c'.repeat(32)};
const otherEnrollment={id:123,reference:currentCase.reference};
const scoped=selectCases({attr:()=> '12'},'123',[oldCase,otherEnrollment,currentCase]);
const grouped=groupCases(scoped,currentCase.reference,'COMPLETE');
assert.equal(grouped.current,currentCase);
assert.deepEqual(grouped.others,[oldCase]);
assert.equal(groupCases(null,currentCase.reference,'COMPLETE'),null);
assert.equal(groupCases(scoped,undefined,'COMPLETE'),null);
assert.match(groupCases([],currentCase.reference,'REVIEW').notice,/en revisió/);
const missing=groupCases([oldCase],currentCase.reference,'APPROVED');
assert.equal(missing.current,null);
assert.match(missing.notice,/Actualitza/);
const ambiguous=groupCases([currentCase,{...currentCase}],currentCase.reference,'COMPLETE');
assert.equal(ambiguous.current,null);
assert.equal(ambiguous.others.length,2);
assert.match(ambiguous.notice,/més d’un/);
console.log('PASS current withdrawal, unrelated enrollment, history, missing and ambiguous references');

const recorded=context.window.PrismaBaixa.recordedSummary;
const receipt={...approved,phase:'COMPLETE',recorded_decision:{...pending.draft,reason:'Baixa',notes:'Acord',skip:true}};
for (const [choice,paid,refund,keep,hold,expects_case,expected] of [
    ['NO_PAYMENT',0,0,0,0,false,'Sense cobrament'],
    ['KEEP',9000,0,9000,0,false,'Conservar'],
    ['REFUND_TOTAL',9000,9000,0,0,true,'Devolució total'],
    ['REFUND_PARTIAL',9000,3000,6000,0,true,'Devolució parcial'],
    ['REVIEW',9000,0,0,9000,true,'Revisió econòmica']
]) {
    const lines=recorded({...receipt,expects_case,recorded_decision:{...receipt.recorded_decision,choice,paid,refund,keep,hold}});
    assert(lines[1][1].includes(expected));
}
for(const patch of [{phase:'APPROVED'},{expects_case:false},{withdrawal_reference:''},
    {recorded_decision:{...receipt.recorded_decision,refund:2000}},{recorded_decision:null}])
    assert.equal(recorded({...receipt,...patch}),null);
console.log('PASS recorded summary for all five outcomes and rejection of inconsistent decisions');
