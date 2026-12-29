'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const js=fs.readFileSync(path.join(__dirname,'../public/js/facturacio-crear-factura-manual.js'),'utf8');
const page=fs.readFileSync(path.join(__dirname,'../app/pages/facturacio-crear-factura-manual.php'),'utf8');
assert.match(page,/id="manual-park-issue"/);
assert.match(page,/id="manual-discard-current" hidden>Descartar operació/);
assert.match(js,/discardCurrent.addEventListener\('click',\(\)=>discardIndependentIssue\(true\)\)/);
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
const apiContext={issueParked:true,issueDispatched:true,issueCommand:id,apiUrl:'/test',csrf:'fixture',fetch:async(url,request)=>{
    calls.push(JSON.parse(request.body));return {ok:true,json:async()=>({ok:true})};
}};
vm.createContext(apiContext);
vm.runInContext(js.slice(js.indexOf('  async function callApi('),js.indexOf('  // Private external receipt:')),apiContext);
(async()=>{
    await assert.rejects(apiContext.callApi('ISSUE',{command_id:id}),/Recupera l’emissió pendent/);
    await assert.rejects(apiContext.callApi('EXECUTE_UC004_WORKSPACE',{command_id:id}),/Recupera l’emissió pendent/);
    await apiContext.callApi('SEARCH_ENROLLMENTS',{criterion:'NAME',term:'Test'});
    assert.equal(calls.at(-1).action,'SEARCH_ENROLLMENTS');
    await apiContext.callApi('ISSUE_STATUS',{command_id:id});
    await apiContext.callApi('CLOSE_ISSUE',{command_id:id});
    await assert.rejects(apiContext.callApi('CLOSE_ISSUE',{command_id:'another'}),/Recupera l’emissió pendent/);
    await assert.rejects(apiContext.callApi('CLOSE_ISSUE',{command_id:id,force:true}),/Recupera l’emissió pendent/);

    const ack={status:'ISSUE_CLOSED',command_id:id,can_repeat_issue:false,no_fiscal_write:true,no_money_write:true};
    const absent={status:'NOT_ISSUED',command_id:id};
    const first=js.indexOf('  function isClosedIssue(');
    const guard=js.slice(first,js.indexOf("  reconcileButton.addEventListener('click'",first));
    const discardStart=js.indexOf('  async function discardIndependentIssue(');
    const discard=js.slice(discardStart,js.indexOf('  const parkIssueButton=',discardStart));
    function setup(responses,{parked=true,confirm=true,environment='development'}={}){
      const sent=[],shown=[],messages=[],steps=[],notice={textContent:''};
      const close={hidden:false,addEventListener:(name,fn)=>close.click=fn};
      const ctx={root:{dataset:{environment}},document:{getElementById:()=>notice},
        closeUnissuedButton:close,discardCurrent:{hidden:false},recoverCurrent:{hidden:!parked},
        busy:false,linkedDispatching:false,restoringCommand:false,issueDispatched:true,
        issueParked:parked,issueRecoveryPending:true,issueCommand:id,lastIssuedResult:null,
        invoiceType:{value:'POSITIVE'},origin:{value:'LINKED'},syncOrigin(){},showStep:n=>steps.push(n),
        window:{confirm:()=>confirm},showUnknownIssue:x=>shown.push(['unknown',x]),
        showIssued:x=>shown.push(['issued',x]),showTpvPending:x=>shown.push(['tpv',x]),
        resetManualInvoice(){ctx.issueCommand=null;ctx.issueParked=false;shown.push(['reset']);},
        alertMessage:m=>messages.push(m),
        callApi:async(action,payload)=>{
          sent.push([action,payload.command_id]);
          const res=responses.shift();
          assert.ok(res,'unexpected API call');
          if(res instanceof Error)throw res;
          return res;
        }};
      vm.createContext(ctx);
      vm.runInContext(guard+discard,ctx);
      return {ctx,sent,shown,messages,steps,notice,click:()=>parked?ctx.discardIndependentIssue(true):close.click()};
    }

    // Existing result-screen action: lost/refused closure -> recheck, no reset.
    let x=setup([new Error('Temporal'),absent],{parked:false});
    await x.click();
    assert.deepEqual(x.sent,[['CLOSE_ISSUE',id],['ISSUE_STATUS',id]]);
    assert.equal(x.shown[0][1].status,'NOT_ISSUED');
    assert.equal(x.ctx.issueDispatched,true);
    assert.equal(x.ctx.busy,false);
    assert.match(x.messages[0],/No s’ha pogut descartar/);

    // Search notice: status of the original UUID, only then durable closure.
    x=setup([absent,ack]);await x.click();
    assert.deepEqual(x.sent,[['ISSUE_STATUS',id],['CLOSE_ISSUE',id]]);
    assert.deepEqual(x.shown,[['reset']]);
    assert.equal(x.ctx.issueDispatched,false);
    assert.equal(x.ctx.issueRecoveryPending,false);

    // Lost CLOSE response: recover exact closure via read-only status.
    x=setup([absent,new Error('Timeout'),ack]);await x.click();
    assert.deepEqual(x.sent,[['ISSUE_STATUS',id],['CLOSE_ISSUE',id],['ISSUE_STATUS',id]]);
    assert.equal(x.ctx.issueDispatched,false);

    // A refusal, unknown status, bad proof or wrong UUID never releases the journal.
    for(const responses of [
      [absent,new Error('403'),absent],
      [new Error('503'),new Error('503')],
      [absent,{...ack,no_money_write:false},absent],
      [{...absent,command_id:'other'},{...ack,command_id:'other'}]
    ]){
      x=setup(responses);await x.click();
      assert.equal(x.ctx.issueDispatched,true);
      assert.equal(x.ctx.issueParked,true);
      assert.equal(x.ctx.issueCommand,id);
      assert.equal(x.ctx.busy,false);
      assert.equal(x.ctx.discardCurrent.disabled,false);
      assert.match(x.notice.textContent,/No s’ha pogut descartar/);
      assert.equal(x.shown.some(([kind])=>kind==='reset'),false);
    }

    // Already issued/reserved/retired TPV: recover original, never CLOSE.
    for(const status of ['ISSUED','TPV_PENDING','TPV_REVIEW','TPV_RETIRED']){
      x=setup([{status,command_id:id}]);await x.click();
      assert.deepEqual(x.sent,[['ISSUE_STATUS',id]]);
      assert.deepEqual(x.steps,[6]);
      assert.equal(x.ctx.issueParked,false);
      assert.equal(x.ctx.issueDispatched,true);
      assert.equal(x.shown.at(-1)[0],status==='ISSUED'?'issued':'tpv');
    }
    // A late issue between STATUS and CLOSE is recovered without a second invoice.
    x=setup([absent,new Error('409'),{status:'ISSUED',command_id:id}]);await x.click();
    assert.equal(x.shown.at(-1)[0],'issued');
    assert.equal(x.ctx.issueDispatched,true);

    // Explicit cancellation of confirmation or unsupported environment: no API.
    for(const options of [{confirm:false},{environment:'preproduction'}]){
      x=setup([],options);await x.click();assert.deepEqual(x.sent,[]);
    }
    console.log('PASS parked independent command, scoped API, safe discard, existing result recovery and refusal/lost ACK handling');
})().catch(error=>{console.error(error);process.exitCode=1;});
