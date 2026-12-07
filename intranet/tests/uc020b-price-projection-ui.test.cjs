'use strict';

// Runs the actual UC-020b Secretary UI JS in a synthetic DOM. No HTTP, SQL,
// sessions, personal evidence, payment, fiscal writes or browser persistence.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');
const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'uc020b-price-projection.js'), 'utf8');
const CASE = '22222222-2222-4222-8222-222222222222';
const BASE_ID = 'uc020b:recovery:existing:01';
let pass = 0;
function ok(value, message) { assert.ok(value, message); pass++; process.stdout.write('[PASS] ' + message + '\n'); }
const response = props => ({ok:true, status:200, json:async () => ({ok:true,uuid_validation:CASE,payment_enabled:false,...props})});
function mock(state = {}, responses = {}) {
  const ids = [
    'evidence', 'validation', 'proof','decision','reviewed','submit','resolve','requestCase',
    'uc020bProjectionRequestId', 'uc020bProjectionConsentProof', 'uc020bProjectionConfirmed',
    'uc020bProjectionOffer','uc020bProjectionStatus','uc020bProjectionInspect','uc020bProjectionBind',
    'uc020bProjectionPrepare','uc020bProjectionAcknowledge','uc020bProjectionComplete',
    'uc020bProjectionReconcile','uc020bProjectionNotify','uc020bProjectionRetry'
  ];
  const elements = {}, listeners = new Map(), calls = [];
  for (const id of ids) {
    elements[id] = {value:'',checked:false, disabled:true, readOnly:false, textContent:'',
      addEventListener(type, callback){listeners.set(id + ':' + type, callback);}};
  }
  elements.evidence.elements = {csrfToken:{value:'a'.repeat(64)}};
  elements.validation.value = state.uuid ?? CASE;
  elements.uc020bProjectionRequestId.value = state.requestId ?? '';
  elements.uc020bProjectionConsentProof.value = '';
  const fetch = async (url, init) => {
    assert.equal(url,'/ajax/alumnes/projectSensitiveDiscountPrice.php');
    assert.equal(init.method, 'POST');
    assert.equal(init.credentials, 'same-origin');
    assert.equal(init.redirect, 'error');
    assert.equal(init.cache, 'no-store');
    const action = init.body.get('action');
    const call = {action, requestId:init.body.get('request_id'),
      uuid:init.body.get('uuid_validation'),proof:init.body.get('proof'),
      keys:[...init.body.keys()].sort()};
    calls.push(call);
    const boundReply = props => response({request_id:call.requestId,...props});
    const configured = responses[action];
    if (configured) {
      const answer = typeof configured === 'function' ? await configured(calls.filter(c=>c.action===action).length, call) : configured;
      if (answer instanceof Error) throw answer;
      if (answer && answer.error) return {ok:false,status:answer.error,json:async()=>({ok:false})};
      if (answer) return answer;
    }
    switch(action) {
      case 'bind-approved-amount': return boundReply({status:'APPROVED_AMOUNT_BOUND',
        idempotency_reused:false,commercial_applied:false});
      case 'inspect': return boundReply({status:'QUOTE_PREVIEW',proposed_net:'80.00',
        quote_revision:'rev1',requires_reconfirmation:false,commercial_applied:false,internal_reason:'PRIVATE'});
      case 'prepare': return boundReply({status:'READY_FOR_WEB',
        idempotency_reused:false,web_applied:false,requires_reconfirmation:false});
      case 'acknowledge': return boundReply({status:'READY_FOR_WEB',
        idempotency_reused:false,web_applied:false});
      case 'complete': case 'reconcile': return boundReply({status:'DONE',
        idempotency_reused:false,web_applied:true});
      case 'reconcile-notification': return boundReply({status:'NOTIFICATION_RECORDED',
        notification_recorded:true,notification_sent:false});
      default: throw new Error('Unexpected action '+action);
    }
  };
  vm.runInNewContext(source, {document:{getElementById:id=>{
    assert.ok(elements[id],'Missing synthetic '+id);return elements[id];
  }},fetch,FormData,crypto:webcrypto}, {filename:'uc020b-price-projection.js',timeout:4000});
  async function fire(id, type = 'click') {
    const fn = listeners.get(id + ':' + type);
    assert.equal(typeof fn,'function','Missing handler '+id + ':' + type);
    fn();
    // Observes completion of async event handlers without relying on timers.
    for (let i=0; i<12; i++) await new Promise(setImmediate);
  }
  return {elements, calls, fire};
}
(async () => {
  const a=mock();
  ok(a.elements.uc020bProjectionPrepare.disabled,'cannot prepare before reading current server tariff');
  ok(a.elements.uc020bProjectionComplete.disabled,'cannot apply before the reviewed journal');
  await a.fire('uc020bProjectionInspect');
  ok(a.calls.length===1&&a.calls[0].action==='inspect','starts with read-only inspection');
  ok(a.calls[0].keys.join(',')==='action,csrfToken,request_id,uuid_validation','only identity/action/CSRF sent');
  ok(a.elements.uc020bProjectionOffer.textContent.includes('80.00 €')&&!a.elements.uc020bProjectionOffer.textContent.includes('PRIVATE'),'shows tariff without personal cause');
  await a.fire('uc020bProjectionPrepare');
  ok(a.calls[1].requestId===a.calls[0].requestId,'reviewed journal uses same request');
  ok(!a.elements.uc020bProjectionComplete.disabled,'administrative review enables price projection without student consent');
  await a.fire('uc020bProjectionComplete');
  ok(a.calls.map(c=>c.action).join(',')==='inspect,prepare,complete','no acknowledgement or proof stage');
  ok(a.calls.every(c=>!c.keys.includes('proof')),'never sends a consent proof');
  ok(a.elements.uc020bProjectionStatus.textContent.includes('DONE'),'durable DONE shown');
  ok(a.elements.uc020bProjectionComplete.disabled&&!a.elements.uc020bProjectionNotify.disabled,'cannot repeat WEB CAS after DONE');
  await a.fire('uc020bProjectionNotify');
  ok(a.calls.at(-1).action==='reconcile-notification'&&a.elements.uc020bProjectionStatus.textContent.includes('NO s’ha enviat cap correu'),'notification recording is separate from delivery');

  const bound=mock();await bound.fire('uc020bProjectionBind');
  ok(bound.calls[0].action==='bind-approved-amount'&&bound.elements.uc020bProjectionPrepare.disabled,'binding alone is not a WEB price mutation');
  await bound.fire('uc020bProjectionInspect');
  ok(bound.calls[1].requestId===bound.calls[0].requestId&&bound.elements.uc020bProjectionBind.disabled,'binding/quote preserve identity');
  const uncertainBinding=mock({}, {'bind-approved-amount':n=>n===1?new Error('uncertain commit'):null});
  await uncertainBinding.fire('uc020bProjectionBind');
  ok(uncertainBinding.elements.uc020bProjectionInspect.disabled&&!uncertainBinding.elements.uc020bProjectionRetry.disabled,'uncertain binder blocks new quote');
  await uncertainBinding.fire('uc020bProjectionRetry');
  ok(uncertainBinding.calls[1].requestId===uncertainBinding.calls[0].requestId,'binder recovery keeps same case/request');

  const b=mock({}, {complete:n=>n===1?new Error('lost acknowledgement'):null});
  await b.fire('uc020bProjectionInspect');await b.fire('uc020bProjectionPrepare');await b.fire('uc020bProjectionComplete');
  ok(b.elements.uc020bProjectionComplete.disabled&&!b.elements.uc020bProjectionRetry.disabled,'uncertain WEB commit blocks a second apply');
  await b.fire('uc020bProjectionRetry');
  ok(b.calls.at(-1).action==='reconcile'&&b.calls.at(-1).requestId===b.calls[0].requestId,'WEB recovery verifies original receipt');
  ok(b.calls.filter(c=>c.action==='complete').length===1,'CAS is not blindly repeated');

  for(const wrongId of [undefined,'uc020b:foreign:request:99']){
    const binding=mock({}, {'bind-approved-amount':response({request_id:wrongId,status:'APPROVED_AMOUNT_BOUND',commercial_applied:false,idempotency_reused:false})});
    await binding.fire('uc020bProjectionBind');
    ok(binding.elements.uc020bProjectionInspect.disabled&&!binding.elements.uc020bProjectionRetry.disabled,'unbound binder response rejected');
    const complete=mock({}, {complete:response({request_id:wrongId,status:'DONE',idempotency_reused:false,web_applied:true})});
    await complete.fire('uc020bProjectionInspect');await complete.fire('uc020bProjectionPrepare');await complete.fire('uc020bProjectionComplete');
    ok(complete.elements.uc020bProjectionNotify.disabled&&!complete.elements.uc020bProjectionRetry.disabled,'unbound DONE cannot unlock notification');
    await complete.fire('uc020bProjectionRetry');
    ok(complete.calls.at(-1).action==='reconcile'&&complete.calls.filter(c=>c.action==='complete').length===1,'foreign DONE still recovers without a second CAS');
    const recover=mock({requestId:BASE_ID},{reconcile:response({request_id:wrongId,status:'DONE',idempotency_reused:true,web_applied:true})});
    await recover.fire('uc020bProjectionReconcile');
    ok(recover.elements.uc020bProjectionNotify.disabled&&!recover.elements.uc020bProjectionRetry.disabled,'reload rejects unbound recovered DONE');
    const notice=mock({requestId:BASE_ID},{'reconcile-notification':n=>n===1?response({request_id:wrongId,status:'NOTIFICATION_RECORDED',notification_recorded:true,notification_sent:false}):null});
    await notice.fire('uc020bProjectionReconcile');await notice.fire('uc020bProjectionNotify');
    ok(notice.elements.uc020bProjectionNotify.disabled&&!notice.elements.uc020bProjectionRetry.disabled,'unbound notice never confirms recording');
    await notice.fire('uc020bProjectionRetry');
    ok(notice.calls.at(-1).action==='reconcile-notification'&&notice.calls.at(-1).requestId===BASE_ID&&notice.calls.filter(c=>c.action==='complete').length===0,'notification recovery does not mutate WEB');
  }
  const waiting=mock({}, {prepare:(_n,c)=>response({request_id:c.requestId,status:'WAITING_RECONFIRMATION',web_applied:false,idempotency_reused:false,requires_reconfirmation:true})});
  await waiting.fire('uc020bProjectionInspect');await waiting.fire('uc020bProjectionPrepare');
  ok(waiting.elements.uc020bProjectionComplete.disabled,'retired student-reconfirmation flow cannot enable apply');
  const c=mock({requestId:BASE_ID});await c.fire('uc020bProjectionReconcile');
  ok(c.calls[0].action==='reconcile'&&c.calls[0].requestId===BASE_ID,'page reload can recover known request');
  const d=mock({}, {inspect:response({uuid_validation:'44444444-4444-4444-8444-444444444444',status:'QUOTE_PREVIEW',proposed_net:'80.00',quote_revision:'rev1',requires_reconfirmation:false,commercial_applied:false})});
  await d.fire('uc020bProjectionInspect');
  ok(d.elements.uc020bProjectionPrepare.disabled,'foreign case cannot mutate price');
  const e=mock();await e.fire('uc020bProjectionInspect');e.elements.validation.value='44444444-4444-4444-8444-444444444444';await e.fire('validation','input');
  ok(e.elements.uc020bProjectionPrepare.disabled&&e.elements.uc020bProjectionReconcile.disabled,'changed case invalidates quote');
  const f=mock();f.elements.validation.value='invalid';await f.fire('uc020bProjectionInspect');
  ok(f.calls.length===0,'malformed case cannot reach transport');
  ok(!/localStorage|sessionStorage|innerHTML|document\.cookie/.test(source),'no browser persistence or raw HTML');
  ok(!source.includes('uc020bProjectionConsentProof')&&!source.includes('uc020bProjectionAcknowledge'),'UI does not collect student acceptance');
  process.stdout.write('UC020b Secretary commercial UI: '+pass+' PASS / 0 FAIL\n');
})().catch(e=>{process.stderr.write('UC020b Secretary commercial UI FAIL: '+e.stack+'\n');process.exitCode=1;});
