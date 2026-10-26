'use strict';

// Runs the actual UC-020b Secretary UI JS in a synthetic DOM. No HTTP, SQL,
// sessions, personal evidence, payment, fiscal writes or browser persistence.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'uc020b-price-projection.js'), 'utf8');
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
    assert.equal(url,'ajax/alumnes/projectSensitiveDiscountPrice.php');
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
        quote_revision:'rev1',requires_reconfirmation:true,commercial_applied:false,internal_reason:'PRIVATE'});
      case 'prepare': return boundReply({status:'WAITING_RECONFIRMATION',
        idempotency_reused:false,web_applied:false,requires_reconfirmation:true});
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
  const bound=mock();
  await bound.fire('uc020bProjectionBind');
  ok(bound.calls.length===1 && bound.calls[0].action==='bind-approved-amount'
    && !bound.elements.uc020bProjectionInspect.disabled
    && bound.elements.uc020bProjectionPrepare.disabled,
    'amount binding only prepares SIF and still requires a read-only quote');
  await bound.fire('uc020bProjectionInspect');
  ok(bound.calls[1].requestId===bound.calls[0].requestId
    && bound.elements.uc020bProjectionBind.disabled,
    'bound amount keeps the original request and cannot bind after quoting');
  const uncertainBinding=mock({}, {'bind-approved-amount':n=>n===1?new Error('uncertain commit'):null});
  await uncertainBinding.fire('uc020bProjectionBind');
  ok(uncertainBinding.elements.uc020bProjectionInspect.disabled
    && !uncertainBinding.elements.uc020bProjectionRetry.disabled,
    'uncertain amount binding blocks a new quote until same-case recovery');
  await uncertainBinding.fire('uc020bProjectionRetry');
  ok(uncertainBinding.calls.length===2 && uncertainBinding.calls[1].requestId===uncertainBinding.calls[0].requestId
    && uncertainBinding.calls[1].action==='bind-approved-amount',
    'amount recovery reuses the existing binder idempotency and original request');
  const a = mock();
  ok(a.elements.uc020bProjectionPrepare.disabled,'preparation disabled before authorized quote');
  ok(a.elements.uc020bProjectionAcknowledge.disabled,'confirmation disabled before preview and consent');
  await a.fire('uc020bProjectionInspect');
  ok(a.calls.length===1 && a.calls[0].action==='inspect','first stage is a read-only inspection');
  ok(a.calls[0].keys.join(',')==='action,csrfToken,request_id,uuid_validation',
    'request sends only case/identifier/action/CSRF');
  ok(a.elements.uc020bProjectionOffer.textContent.includes('80.00 €')
    && a.elements.uc020bProjectionOffer.textContent.includes('rev1')
    && !a.elements.uc020bProjectionOffer.textContent.includes('PRIVATE'),
    'quoted amount and revision visible without private reason');
  ok(!a.elements.uc020bProjectionPrepare.disabled && a.elements.uc020bProjectionAcknowledge.disabled,
    'only prepare becomes available after quote');
  await a.fire('uc020bProjectionPrepare');
  ok(a.calls.length===2 && a.calls[1].action==='prepare'
    && a.calls[1].requestId===a.calls[0].requestId,
    'prepare preserves business request id');
  ok(a.elements.uc020bProjectionAcknowledge.disabled,'opaque proof and explicit review still required');
  a.elements.uc020bProjectionConsentProof.value='opaque-confirmation-proof-1234';
  await a.fire('uc020bProjectionConsentProof','input');
  a.elements.uc020bProjectionConfirmed.checked=true;
  await a.fire('uc020bProjectionConfirmed','change');
  ok(!a.elements.uc020bProjectionAcknowledge.disabled,'approved external proof enables server validation step');
  await a.fire('uc020bProjectionAcknowledge');
  ok(a.calls.length===3 && a.calls[2].action==='acknowledge'
    && a.calls[2].proof==='opaque-confirmation-proof-1234'
    && a.calls[2].requestId===a.calls[0].requestId,
    'acknowledge sends opaque proof only after explicit review');
  ok(a.elements.uc020bProjectionConsentProof.value==='' && !a.elements.uc020bProjectionComplete.disabled,
    'verified confirmation clears capability before allowing commit');
  await a.fire('uc020bProjectionComplete');
  ok(a.calls.length===4 && a.calls[3].action==='complete','WEB commit requested only after SIF READY');
  ok(a.elements.uc020bProjectionStatus.textContent.includes('DONE')
    && a.elements.uc020bProjectionStatus.textContent.includes('No s’ha habilitat cap cobrament'),
    'DONE is not payment nor mail confirmation');
  ok(a.elements.uc020bProjectionComplete.disabled && !a.elements.uc020bProjectionNotify.disabled,
    'DONE disallows another WEB CAS');
  await a.fire('uc020bProjectionNotify');
  ok(a.calls[a.calls.length-1].action==='reconcile-notification'
    && a.elements.uc020bProjectionStatus.textContent.includes('NO s’ha enviat cap correu'),
    'notification is a separate post-DONE outbox operation, not SMTP');

  const b=mock({}, {complete:n=>n===1?new Error('connection lost'):null});
  await b.fire('uc020bProjectionInspect');await b.fire('uc020bProjectionPrepare');
  b.elements.uc020bProjectionConsentProof.value='signed-proof-for-uncertainty';
  await b.fire('uc020bProjectionConsentProof','input');
  b.elements.uc020bProjectionConfirmed.checked=true;
  await b.fire('uc020bProjectionConfirmed','change');
  await b.fire('uc020bProjectionAcknowledge');
  await b.fire('uc020bProjectionComplete');
  ok(b.calls.filter(c=>c.action==='complete').length===1
    && b.elements.uc020bProjectionComplete.disabled,
    'uncertain WEB commit blocks repeated complete');
  ok(!b.elements.uc020bProjectionRetry.disabled,'retry control offers safe recovery');
  await b.fire('uc020bProjectionRetry');
  ok(b.calls.at(-1).action==='reconcile'
    && b.calls.at(-1).requestId===b.calls[0].requestId,
    'after uncertain commit, retry uses reconcile and SAME request ID');
  ok(b.calls.filter(c=>c.action==='complete').length===1,
    'WEB CAS is never blindly retried');

  const replay=mock({}, {prepare:(_n,call)=>response({request_id:call.requestId,status:'READY_FOR_WEB',idempotency_reused:true,
    web_applied:false,requires_reconfirmation:true})});
  await replay.fire('uc020bProjectionInspect');await replay.fire('uc020bProjectionPrepare');
  ok(!replay.elements.uc020bProjectionComplete.disabled
    && replay.elements.uc020bProjectionAcknowledge.disabled,
    'verified READY replay resumes commit without demanding original opaque proof');
  ok(replay.calls.filter(c=>c.action==='acknowledge').length===0,
    'no duplicate reconfirmation issued after READY replay');
  await replay.fire('uc020bProjectionComplete');
  ok(replay.calls.at(-1).action==='complete', 'READY replay completes through normal fenced server action');
  const falseReady=mock({}, {prepare:response({status:'READY_FOR_WEB',idempotency_reused:false,
    web_applied:false,requires_reconfirmation:true})});
  await falseReady.fire('uc020bProjectionInspect');await falseReady.fire('uc020bProjectionPrepare');
  ok(falseReady.elements.uc020bProjectionComplete.disabled,
    'unproven READY response cannot enable WEB write');

  const c=mock({requestId:BASE_ID});
  await c.fire('uc020bProjectionReconcile');
  ok(c.calls.length===1 && c.calls[0].action==='reconcile'
    && c.calls[0].requestId===BASE_ID,
    'page reload can recover a known journal ID without reapplying WEB');

  // A valid DONE for another journal must remain an uncertain response. The
  // same rule covers an omitted ID and notification-only recovery after DONE.
  for (const wrongId of [undefined, 'uc020b:foreign:request:99']) {
    const badBinding=mock({}, {'bind-approved-amount':response({request_id:wrongId,
      status:'APPROVED_AMOUNT_BOUND',commercial_applied:false,idempotency_reused:false})});
    await badBinding.fire('uc020bProjectionBind');
    ok(badBinding.elements.uc020bProjectionInspect.disabled
      && !badBinding.elements.uc020bProjectionRetry.disabled,
      'unbound amount response cannot enable the quote');
    const done = {request_id:wrongId,status:'DONE',idempotency_reused:false,web_applied:true};
    const complete = mock({}, {
      prepare:(_n,call)=>response({request_id:call.requestId,status:'READY_FOR_WEB',
        idempotency_reused:true,web_applied:false,requires_reconfirmation:true}),
      complete:response(done)
    });
    await complete.fire('uc020bProjectionInspect');await complete.fire('uc020bProjectionPrepare');
    await complete.fire('uc020bProjectionComplete');
    ok(complete.elements.uc020bProjectionComplete.disabled
      && complete.elements.uc020bProjectionNotify.disabled
      && !complete.elements.uc020bProjectionRetry.disabled,
      'missing or foreign DONE request cannot unlock post-commit actions');
    const original = complete.calls[0].requestId;
    await complete.fire('uc020bProjectionRetry');
    ok(complete.calls.at(-1).action==='reconcile' && complete.calls.at(-1).requestId===original
      && complete.calls.filter(call=>call.action==='complete').length===1,
      'rejected DONE recovers with the same journal and never repeats WEB CAS');

    const reconcile=mock({requestId:BASE_ID},{reconcile:response(done)});
    await reconcile.fire('uc020bProjectionReconcile');
    ok(reconcile.elements.uc020bProjectionNotify.disabled
      && !reconcile.elements.uc020bProjectionRetry.disabled,
      'reload recovery rejects DONE without matching request');
    await reconcile.fire('uc020bProjectionRetry');
    ok(reconcile.calls.every(call=>call.action==='reconcile' && call.requestId===BASE_ID),
      'unverified reload recovery preserves its original request');

    const notification=mock({requestId:BASE_ID},{
      'reconcile-notification':n=>n===1?response({request_id:wrongId,
        status:'NOTIFICATION_RECORDED',notification_recorded:true,notification_sent:false}):null
    });
    await notification.fire('uc020bProjectionReconcile');
    await notification.fire('uc020bProjectionNotify');
    ok(notification.elements.uc020bProjectionNotify.disabled
      && !notification.elements.uc020bProjectionRetry.disabled
      && !notification.elements.uc020bProjectionStatus.textContent.includes('registrada a l’outbox'),
      'missing or foreign notification request never confirms the outbox');
    await notification.fire('uc020bProjectionRetry');
    ok(notification.calls.at(-1).action==='reconcile-notification'
      && notification.calls.at(-1).requestId===BASE_ID
      && notification.calls.filter(call=>call.action==='reconcile').length===1
      && notification.calls.filter(call=>call.action==='complete').length===0
      && notification.elements.uc020bProjectionStatus.textContent.includes('registrada a l’outbox'),
      'notification retry remains separate from WEB and SIF finalization');
  }

  const d=mock({}, {inspect:response({uuid_validation:'44444444-4444-4444-8444-444444444444',
    status:'QUOTE_PREVIEW',proposed_net:'0.01',quote_revision:'rev1',
    requires_reconfirmation:true,commercial_applied:false})});
  await d.fire('uc020bProjectionInspect');
  ok(d.elements.uc020bProjectionPrepare.disabled && !d.elements.uc020bProjectionRetry.disabled,
    'foreign case response is rejected, no price mutation allowed');
  const e=mock();await e.fire('uc020bProjectionInspect');
  e.elements.validation.value='44444444-4444-4444-8444-444444444444';
  await e.fire('validation','input');
  ok(e.elements.uc020bProjectionPrepare.disabled && e.elements.uc020bProjectionReconcile.disabled,
    'case modification invalidates quote and locks UI');
  const f=mock();f.elements.validation.value='invalid';
  await f.fire('uc020bProjectionInspect');
  ok(f.calls.length===0,'invalid case never reaches transport');
  ok(!/localStorage|sessionStorage|innerHTML|document\.cookie/.test(source),
    'no browser persistence, raw HTML or cookie access');
  process.stdout.write('UC020b Secretary commercial UI: '+pass+' PASS / 0 FAIL\n');
})().catch(e=>{process.stderr.write('UC020b Secretary commercial UI FAIL: '+e.stack+'\n');process.exitCode=1;});
