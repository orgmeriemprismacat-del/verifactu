'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const js=fs.readFileSync(path.join(__dirname,'../public/js/facturacio-crear-factura-manual.js'),'utf8');
const page=fs.readFileSync(path.join(__dirname,'../app/pages/facturacio-crear-factura-manual.php'),'utf8');
assert.match(page,/id="manual-park-issue"/);
const id='11111111-1111-4111-8111-111111111111';
const calls=[],events={};
const element={hidden:false,addEventListener:(name,fn)=>events[name]=fn};
const context={document:{getElementById:()=>element},issueCommand:id,issueDispatched:true,issueRecoveryPending:false,
    issueParked:false,busy:false,linkedDispatching:false,lastIssuedResult:null,
    recoverCurrent:{hidden:true},invoiceType:{value:'POSITIVE'},origin:{value:'INDEPENDENT'},
    enrollmentTerm:{focus(){}},stopIssuedRefresh(){},syncOrigin(){},showStep:n=>calls.push(['step',n]),
    alertMessage(){},showUnknownIssue:res=>calls.push(['unknown',res]),
    reconcileButton:{click:()=>calls.push(['check',context.issueCommand])}};
vm.createContext(context);
const start=js.indexOf('  const parkIssueButton='),end=js.indexOf("  document.getElementById('manual-new-invoice').addEventListener",start);
vm.runInContext(js.slice(start,end),context);
events.click();
assert.equal(context.issueParked,true);
assert.equal(context.issueCommand,id);
assert.equal(context.issueDispatched,true);
assert.equal(context.recoverCurrent.hidden,false);
assert.equal(context.origin.value,'LINKED');
context.resumeIndependentIssue();
assert.equal(context.issueParked,false);
assert.equal(context.issueDispatched,true);
assert.equal(context.issueCommand,id);
assert.deepEqual(calls.map(x=>JSON.stringify(x)),[['step',6],['unknown',null],['check',id]].map(x=>JSON.stringify(x)));
const apiContext={issueParked:true,apiUrl:'/test',csrf:'fixture',fetch:async(url,request)=>{
    calls.push(JSON.parse(request.body));return {ok:true,json:async()=>({ok:true})};
}};
vm.createContext(apiContext);
vm.runInContext(js.slice(js.indexOf('  async function callApi('),js.indexOf('  // Private external receipt:')),apiContext);
(async()=>{
    await assert.rejects(apiContext.callApi('ISSUE',{command_id:id}),/Recupera l’emissió pendent/);
    await assert.rejects(apiContext.callApi('EXECUTE_UC004_WORKSPACE',{command_id:id}),/Recupera l’emissió pendent/);
    await apiContext.callApi('SEARCH_ENROLLMENTS',{criterion:'NAME',term:'Test'});
    assert.equal(calls.at(-1).action,'SEARCH_ENROLLMENTS');
    const sent=[],shown=[],messages=[];
    const close={hidden:false,addEventListener:(name,fn)=>close.click=fn};
    const closeContext={closeUnissuedButton:close,busy:false,issueDispatched:true,issueCommand:id,
        window:{confirm:()=>true},isClosedIssue:()=>false,showUnknownIssue:x=>shown.push(x),
        resolveIssueStatus:x=>shown.push(x),alertMessage:m=>messages.push(m),
        callApi:async(action,payload)=>{
            sent.push([action,payload.command_id]);
            if(action==='CLOSE_ISSUE')throw new Error('Temporal');
            return {status:'NOT_ISSUED',command_id:id};
        }};
    vm.createContext(closeContext);
    const first=js.indexOf("  closeUnissuedButton.addEventListener('click'");
    vm.runInContext(js.slice(first,js.indexOf('  const parkIssueButton=',first)),closeContext);
    await close.click();
    assert.deepEqual(sent,[['CLOSE_ISSUE',id],['ISSUE_STATUS',id]]);
    assert.equal(shown[0].status,'NOT_ISSUED');
    assert.equal(closeContext.issueDispatched,true);
    assert.equal(closeContext.busy,false);
    assert.match(messages[0],/No s’ha pogut tancar/);
    console.log('PASS parked independent command, read-only search, original recovery and closure-status recheck');
})().catch(error=>{console.error(error);process.exitCode=1;});
