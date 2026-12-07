'use strict';
// Execute the production script unchanged with an isolated DOM and transport double.
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../public/js/uc090-liquidacio-saldo.js'),'utf8');
const original='11111111-1111-4111-8111-111111111111';
const created='22222222-2222-4222-8222-222222222222';
const credit='33333333-3333-4333-8333-333333333333';
let checks=0;
function ok(value,reason){if(!value)throw new Error('UC090 credit UI: '+reason);++checks;}
function screen(options={}){
  const ids=['c-case','c-name','c-request','c-consent','c-review','c-confirm',
    'c-preview','c-status-check','c-status','c-summary'];
  const elements=Object.fromEntries(ids.map(id=>[id,{
    value:'',checked:false,hidden:false,disabled:false,textContent:'',listeners:{},
    addEventListener(event,handler){this.listeners[event]=handler;}
  }]));
  elements['c-case'].value='UC090-CASE-RECOVERY';
  elements['c-name'].value='Titular verificat';
  elements['c-request'].value=options.request??'';
  elements['c-confirm'].disabled=true;
  const requests=[];let generated=0;
  const response=options.respond??(async request=>({ok:true,result:request.action==='preview'
    ? {status:'CREDIT_READY_PREVIEW',amount_cents:2000,holder_name:'Titular verificat'}
    : {status:'CHOICE_RECORDED_PENDING_SETTLEMENT',credit_recorded:false}}));
  const context={
    document:{getElementById:id=>elements[id],querySelector:()=>({content:'csrf-test'})},
    window:{crypto:options.noCrypto?undefined:{randomUUID:()=>{
      ++generated;if(options.throwCrypto)throw new Error('Entropy unavailable');return created;
    }}},
    URLSearchParams,BigInt,Number,Error,
    fetch:async(url,config)=>{
      const request=Object.fromEntries(config.body.entries());
      requests.push({url,request,config});
      const result=await response(request);
      return {ok:result.ok,json:async()=>result};
    }
  };
  vm.runInNewContext(source,context,{filename:'uc090-liquidacio-saldo.js'});
  return {
    elements,requests,get generated(){return generated;},
    click:async id=>elements[id].listeners.click(),
    input:(id,value)=>{elements[id].value=value;elements[id].listeners.input();},
    consent:()=>{elements['c-consent'].checked=true;elements['c-consent'].listeners.change();},
  };
}
const terminal=()=>({ok:true,result:{status:'CANONICAL_EFFECTS_RECORDED',choice:'CREDIT_BALANCE',
  amount_cents:2000,credit_uuid:credit,idempotency_reused:true}});
async function main(){
  let s=screen();await s.click('c-status-check');
  ok(s.generated===0,'recovery without ID never creates a new business request');
  ok(s.requests.length===0,'recovery without ID never calls the server');
  ok(s.elements['c-status'].textContent.includes('REQUEST_ID original'),'explains required original request');
  ok(!s.elements['c-status-check'].disabled&&!s.elements['c-preview'].disabled,'missing ID leaves controls usable');
  s=screen({request:original});await s.click('c-status-check');
  ok(s.generated===0&&s.requests.length===1,'one read using manually recovered UUID');
  ok(s.requests[0].request.action==='status'&&s.requests[0].request.request_id===original,
    'original request passed unchanged');
  ok(!('confirmed' in s.requests[0].request),'status cannot carry write confirmation');
  ok(s.elements['c-request'].value===original,'pending result preserves request');
  ok(s.elements['c-status'].textContent.includes('No s’ha creat cap saldo'),'pending read not described as execution');
  ok(s.elements['c-confirm'].disabled,'status does not arm confirmation');
  s=screen({request:original,respond:async()=>terminal()});await s.click('c-status-check');
  ok(s.elements['c-status'].textContent.includes(credit),'terminal read reports existing credit');
  ok(s.elements['c-status'].textContent.includes('sense duplicat'),'terminal recovery distinguished');
  ok(s.requests.length===1&&s.requests[0].request.action==='status','terminal recovery is still a single read');
  s=screen({request:original,respond:async()=>{throw new Error('Network timeout');}});
  await s.click('c-status-check');
  ok(s.requests.length===1,'uncertain response never auto-retries');
  ok(s.elements['c-request'].value===original,'uncertain response preserves original key');
  ok(!s.elements['c-status-check'].disabled,'retry control usable after uncertainty');
  ok(s.elements['c-confirm'].disabled,'uncertainty cannot enable monetary confirmation');
  s=screen({request:original});await s.click('c-confirm');
  ok(s.requests.length===0,'confirmation needs preview and consent');
  s=screen();await s.click('c-preview');
  ok(s.generated===1&&s.elements['c-request'].value===created,'new UUID generated only for a new preview');
  ok(s.requests[0].request.action==='preview'&&!('confirmed' in s.requests[0].request),'preview does not write');
  ok(!s.elements['c-review'].hidden&&s.elements['c-confirm'].disabled,'explicit checkbox still required');
  s=screen({respond:async request=>request.action==='preview'
    ? {ok:true,result:{status:'CREDIT_READY_PREVIEW',amount_cents:2000,holder_name:'Titular verificat'}}
    : terminal()});
  await s.click('c-preview');s.consent();await s.click('c-confirm');
  ok(s.requests.length===2&&s.requests[1].request.action==='confirm','explicit command is still available');
  ok(s.requests[1].request.request_id===created&&s.requests[1].request.confirmed==='1',
    'confirmation reuses the preview business UUID');
  ok(s.generated===1,'confirmation never allocates a second UUID');
  s=screen({noCrypto:true});await s.click('c-preview');
  ok(s.requests.length===0,'missing crypto cannot silently call server');
  ok(!s.elements['c-status-check'].disabled&&!s.elements['c-preview'].disabled,'missing crypto never strands controls');
  s.input('c-request',original);await s.click('c-status-check');
  ok(s.requests.length===1&&s.requests[0].request.action==='status','recovery possible without random UUID support');
  s=screen({throwCrypto:true});await s.click('c-preview');
  ok(s.requests.length===0&&!s.elements['c-status-check'].disabled,'entropy failure leaves recovery available');
  s=screen({request:'bad'});await s.click('c-status-check');
  ok(s.requests.length===0&&s.generated===0,'invalid key is not replaced by generated UUID');
  let resolve;const wait=new Promise(r=>{resolve=r;});
  s=screen({request:original,respond:async()=>{await wait;return terminal();}});
  const pending=s.click('c-status-check');await s.click('c-status-check');
  ok(s.requests.length===1,'busy state prevents duplicate queries');
  s.input('c-case','UC090-OTHER-CASE');resolve();await pending;
  ok(!s.elements['c-status'].textContent.includes('Saldo registrat:'),'stale result cannot be assigned to another case');
  ok(s.elements['c-status'].textContent.includes('han canviat'),'concurrent input change reported');
  s=screen({request:original});await s.click('c-preview');s.consent();
  s.input('c-request',created);await s.click('c-confirm');
  ok(s.requests.length===1,'changing request invalidates preview confirmation');
  console.log(`${checks} PASS / 0 FAIL`);
}
main().catch(error=>{console.error(error);process.exitCode=1;});
