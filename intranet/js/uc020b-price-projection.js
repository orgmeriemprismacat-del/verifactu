(() => {
  'use strict';
  // Secretary-only UI. All commercial authority, price and consent verification
  // live on PAY/SIF; these controls neither grant rights nor enable payment.
  const get = id => document.getElementById(id);
  const form = get('evidence');
  const caseInput = get('validation');
  const requestInput = get('uc020bProjectionRequestId');
  const proofInput = get('uc020bProjectionConsentProof');
  const confirmed = get('uc020bProjectionConfirmed');
  const previewOutput = get('uc020bProjectionOffer');
  const statusOutput = get('uc020bProjectionStatus');
  const buttons = {
    'bind-approved-amount': get('uc020bProjectionBind'),
    inspect: get('uc020bProjectionInspect'),
    prepare: get('uc020bProjectionPrepare'),
    acknowledge: get('uc020bProjectionAcknowledge'),
    complete: get('uc020bProjectionComplete'),
    reconcile: get('uc020bProjectionReconcile'),
    'reconcile-notification': get('uc020bProjectionNotify'),
    retry: get('uc020bProjectionRetry')
  };
  const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
  const requestPattern = /^[A-Za-z0-9._:-]{8,120}$/;
  let stage = 'IDLE';
  let caseId = null;
  let requestId = null;
  let quote = null;
  let busy = false;
  let invalidated = false;
  let uncertain = null;
  let replayProof = null; // Only in ephemeral memory for an uncertain acknowledge.

  const currentCase = () => caseInput.value.trim().toLowerCase();
  const caseMatches = () => uuidPattern.test(currentCase()) && (caseId === null || currentCase() === caseId);
  const requestMatches = () => requestId === null || requestInput.value.trim() === requestId;
  const status = message => { statusOutput.textContent = message; };
  const offer = message => { previewOutput.textContent = message; };
  const validProof = value => typeof value === 'string' && value.length >= 16 &&
    value.length <= 4096 && !/[\0\r\n]/.test(value);

  function refresh() {
    const trusted = !busy && !invalidated && caseMatches() && requestMatches();
    const paused = uncertain !== null;
    buttons['bind-approved-amount'].disabled = !trusted || paused || stage !== 'IDLE';
    buttons.inspect.disabled = !trusted || paused || !['IDLE','QUOTED'].includes(stage);
    buttons.prepare.disabled = !trusted || paused || stage !== 'QUOTED' || quote === null;
    buttons.acknowledge.disabled = !trusted || paused || stage !== 'WAITING' ||
      quote === null || !confirmed.checked || !validProof(proofInput.value);
    buttons.complete.disabled = !trusted || paused || stage !== 'READY';
    // A same-ID recovery may be requested after a page reload, but SIF only
    // finalizes a verified receipt belonging to this case and action grant.
    buttons.reconcile.disabled = !trusted || paused || !requestPattern.test(requestInput.value.trim()) || stage === 'DONE';
    buttons['reconcile-notification'].disabled = !trusted || paused || stage !== 'DONE';
    buttons.retry.disabled = busy || uncertain === null || !caseMatches() || !requestMatches();
    requestInput.readOnly = caseId !== null;
    proofInput.disabled = busy || stage !== 'WAITING' || paused || invalidated;
    confirmed.disabled = busy || stage !== 'WAITING' || paused || invalidated;
  }

  function bindIdentity(mayCreate) {
    const uuid = currentCase();
    if (!uuidPattern.test(uuid)) throw new Error('UUID de validació incorrecte.');
    const entered = requestInput.value.trim();
    const candidate = entered || (mayCreate ? crypto.randomUUID() : '');
    if (!requestPattern.test(candidate)) throw new Error('Cal l’identificador de petició original per continuar o recuperar.');
    if (caseId !== null && (caseId !== uuid || requestId !== candidate)) {
      throw new Error('La petició pertany a un altre expedient. Conserva la identificació i concilia abans de canviar-la.');
    }
    if (caseId === null) {
      caseId = uuid;
      requestId = candidate;
      requestInput.value = candidate;
    }
    return {uuid, requestId: candidate};
  }

  async function call(action, uuid, businessId, proof) {
    const data = new FormData();
    data.append('csrfToken', form.elements.csrfToken.value);
    data.append('uuid_validation', uuid);
    data.append('request_id', businessId);
    data.append('action', action);
    if (action === 'acknowledge') data.append('proof', proof);
    const response = await fetch('ajax/alumnes/projectSensitiveDiscountPrice.php', {
      method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
      headers: {'Accept': 'application/json'}, body: data
    });
    let result;
    try { result = await response.json(); }
    catch (_) { throw new Error('Resposta de projecció no verificable; conserva el mateix identificador.'); }
    if (!response.ok || result.ok !== true) {
      throw new Error(response.status === 409
        ? 'Resultat pendent de conciliació. Conserva l’identificador de la petició.'
        : 'La projecció no està disponible o autoritzada. No hi ha confirmació del resultat.');
    }
    if (result.payment_enabled !== false || result.uuid_validation !== uuid) {
      throw new Error('La resposta no correspon a l’expedient o no conserva el bloqueig de cobrament.');
    }
    if (action !== 'inspect' && result.request_id !== businessId) {
      throw new Error('La resposta no correspon a la petició original. Conserva l’identificador i concilia.');
    }
    const expected = {
      'bind-approved-amount': ['APPROVED_AMOUNT_BOUND'],
      inspect: ['QUOTE_PREVIEW'], prepare: ['WAITING_RECONFIRMATION','READY_FOR_WEB'],
      acknowledge: ['READY_FOR_WEB'], complete: ['DONE'], reconcile: ['DONE'],
      'reconcile-notification': ['NOTIFICATION_RECORDED']
    };
    if (!expected[action].includes(result.status)) {
      throw new Error('La fase rebuda no coincideix amb la sol·licitud. Cal conciliació.');
    }
    if (action === 'bind-approved-amount') {
      if (typeof result.idempotency_reused !== 'boolean' || result.commercial_applied !== false) {
        throw new Error('No s’ha verificat la preparació de l’import aprovat.');
      }
    } else if (action === 'inspect') {
      if (result.requires_reconfirmation !== true || result.commercial_applied !== false ||
          !/^[0-9]{1,10}\.[0-9]{2}$/.test(result.proposed_net || '') ||
          !/^[A-Za-z0-9._:-]{2,80}$/.test(result.quote_revision || '') ||
          Number(result.proposed_net) <= 0) {
        throw new Error('No s’ha rebut una oferta completa i autoritzada.');
      }
    } else if (action === 'prepare' || action === 'acknowledge') {
      if (typeof result.idempotency_reused !== 'boolean' || result.web_applied !== false ||
          (action === 'prepare' && result.requires_reconfirmation !== true) ||
          (action === 'prepare' && result.status === 'READY_FOR_WEB' && result.idempotency_reused !== true)) {
        throw new Error('No s’ha verificat el registre de reconfirmació.');
      }
    } else if (action === 'complete' || action === 'reconcile') {
      if (result.web_applied !== true || typeof result.idempotency_reused !== 'boolean') {
        throw new Error('No s’ha verificat el commit WEB i SIF.');
      }
    } else if (result.notification_recorded !== true || result.notification_sent !== false) {
      throw new Error('La notificació neutra no s’ha registrat de manera verificable.');
    }
    return result;
  }

  async function execute(action) {
    if (busy || (uncertain !== null && action !== uncertain)) return;
    // No change of case, document or previous request may be interpreted as
    // approval to repeat a potentially committed commercial operation.
    if (invalidated || !caseMatches() || !requestMatches()) {
      status('L’expedient o la prova han canviat. Bloquejat: cal revisió i conciliació manual.');
      refresh(); return;
    }
    if (action === 'prepare' && (stage !== 'QUOTED' || quote === null)) return;
    if (action === 'bind-approved-amount' && stage !== 'IDLE') return;
    if (action === 'acknowledge' && stage !== 'WAITING' && uncertain !== 'acknowledge') return;
    if (action === 'complete' && stage !== 'READY') return;
    if (action === 'reconcile-notification' && stage !== 'DONE') return;
    let binding;
    try { binding = bindIdentity(action === 'inspect' || action === 'bind-approved-amount'); }
    catch (error) { status(error.message); refresh(); return; }
    let proof = null;
    if (action === 'acknowledge') {
      proof = uncertain === 'acknowledge' ? replayProof : proofInput.value;
      if (!validProof(proof) || (uncertain === null && !confirmed.checked)) {
        status('Cal una prova opaca vàlida del canal autoritzat i revisar explícitament l’oferta.');
        refresh(); return;
      }
      // This is NOT a locally generated consent; PAY validates it through the
      // private policy provider against current actor, amount, revision, expiry.
      replayProof = proof;
    }
    busy = true; refresh();
    try {
      const result = await call(action, binding.uuid, binding.requestId, proof);
      uncertain = null;
      if (action === 'bind-approved-amount') {
        status('Import aprovat preparat al SIF. Consulta la tarifa abans de reconfirmar; cap cobrament habilitat.');
      } else if (action === 'inspect') {
        quote = {net: result.proposed_net, revision: result.quote_revision};
        stage = 'QUOTED'; confirmed.checked = false; proofInput.value = '';
        offer('Import proposat: ' + quote.net + ' € · Revisió: ' + quote.revision);
        status('Oferta consultada; no s’ha aplicat res. Requereix consentiment verificable i permisos UC020B_.');
      } else if (action === 'prepare') {
        if (result.status === 'READY_FOR_WEB') {
          // A durable replay already carries a server-verified confirmation.
          // Do NOT demand an old opaque token or create a second consent.
          stage = 'READY'; replayProof = null; proofInput.value = ''; confirmed.checked = false;
          status('Reconfirmació anterior verificada al SIF pel mateix ID. WEB continua pendent; cap cobrament habilitat.');
        } else {
          stage = 'WAITING';
          status('Petició durable: WAITING_RECONFIRMATION. Falta la prova de reconfirmació autoritzada.');
        }
      } else if (action === 'acknowledge') {
        stage = 'READY'; replayProof = null; proofInput.value = ''; confirmed.checked = false;
        status('Reconfirmació acreditada al SIF. WEB encara no s’ha modificat; no s’ha habilitat el cobrament.');
      } else if (action === 'complete' || action === 'reconcile') {
        stage = 'DONE'; replayProof = null; proofInput.value = ''; confirmed.checked = false;
        status('Projecció DONE verificada. No s’ha habilitat cap cobrament ni s’ha enviat cap correu.');
      } else {
        status('Notificació neutra registrada a l’outbox; NO s’ha enviat cap correu.');
      }
    } catch (error) {
      // Never retry a possibly committed WEB CAS; the next permitted action is
      // read/verify/finalize using the SAME case/request identity.
      uncertain = action === 'complete' ? 'reconcile' : action;
      status(error instanceof Error ? error.message : 'Resultat incert: conserva la petició.');
    } finally { busy = false; refresh(); }
  }

  function markChanged() {
    // Quote belongs to the exact reviewed case and document. If the operator
    // changes them after a durable request, only explicit recovery is safe.
    if (caseId !== null && stage !== 'IDLE') invalidated = true;
    quote = null;
    offer('Sense oferta vigent per aplicar.');
    confirmed.checked = false;
    proofInput.value = '';
    refresh();
  }
  caseInput.addEventListener('input', markChanged);
  requestInput.addEventListener('input', () => {
    if (caseId !== null) invalidated = true;
    refresh();
  });
  for (const id of ['proof','decision','reviewed']) {
    get(id).addEventListener('change', markChanged);
  }
  for (const id of ['submit','resolve','requestCase']) {
    get(id).addEventListener('click', markChanged);
  }
  proofInput.addEventListener('input', refresh);
  confirmed.addEventListener('change', refresh);
  for (const action of ['inspect','bind-approved-amount','prepare','acknowledge','complete','reconcile','reconcile-notification']) {
    buttons[action].addEventListener('click', () => { void execute(action); });
  }
  buttons.retry.addEventListener('click', () => { if (uncertain !== null) void execute(uncertain); });
  status('Circuit de preu desactivat fins a autorització del servidor. Conserva l’ID en cas de resposta incerta.');
  refresh();
})();
