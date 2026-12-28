'use strict';
(() => {
  const root = document.getElementById('refund-registration');
  if (!root) return;
  const byId = id => document.getElementById(id);
  const form = byId('refund-proposal');
  const status = byId('refund-status');
  const preview = byId('refund-preview');
  const summary = byId('refund-summary');
  const confirm = byId('refund-confirm');
  const acknowledgement = byId('refund-ack');
  const recovery = byId('refund-case');
  const noticeButton = byId('refund-queue-notice');
  const storageKey = 'uc028-refund-case';
  let current = null;
  let busy = false;
  let revision = 0;
  let recoveryRequired = null;
  let confirming = false;
  let noticeState = 'NOT_REQUESTED';
  const hex = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
  const uuid = value => typeof value === 'string' && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(value);
  const money = value => typeof value === 'string' && /^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/.test(value);
  const text = (value, max = 500) => typeof value === 'string' && value.length > 0 && value.length <= max;
  const retryableNotice = state => ['NOT_REQUESTED', 'PENDING', 'CONTACT_REQUIRED', 'REVIEW_REQUIRED'].includes(state);
  const cents = amount => BigInt(amount.replace('.', ''));

  function updateControls() {
    root.setAttribute('aria-busy', busy ? 'true' : 'false');
    root.querySelectorAll('button').forEach(button => { button.disabled = busy; });
    byId('refund-preview-button').disabled = busy || recoveryRequired !== null;
    confirm.disabled = busy || recoveryRequired !== null || !current || current.state !== 'PREVIEWED' || current.external_evidence_state !== 'VERIFIED'
      || !acknowledgement.checked || current.expires_at <= Math.floor(Date.now() / 1000);
    noticeButton.disabled = busy || recoveryRequired !== null || !current
      || current.state !== 'COMPLETED' || current.external_evidence_state !== 'VERIFIED' || !retryableNotice(noticeState);
  }
  function setBusy(value) { busy = value; updateControls(); }
  function say(message) { status.textContent = message; }
  function remember(id) {
    recovery.value = id;
    try { sessionStorage.setItem(storageKey, id); } catch (_) { /* Manual recovery remains available. */ }
  }
  async function call(payload) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 20000);
    try {
      const response = await fetch('/ajax/alumnes/sifRefundRegistration.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': root.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest'},
        body: JSON.stringify(payload)
      });
      const result = await response.json();
      if (!response.ok || !result || result.ok !== true) {
        throw new Error(text(result?.error) ? result.error : 'El servei no ha confirmat el resultat.');
      }
      return result;
    } catch (error) {
      if (error.name === 'AbortError' || error instanceof TypeError || error instanceof SyntaxError) {
        throw new Error('No s’ha rebut una resposta vàlida del servei.');
      }
      throw error;
    } finally { clearTimeout(timeout); }
  }
  function line(label, value) {
    const paragraph = document.createElement('p');
    const name = document.createElement('strong');
    name.textContent = label + ': ';
    paragraph.appendChild(name);
    paragraph.appendChild(document.createTextNode(String(value)));
    summary.appendChild(paragraph);
  }
  function validate(result, expectedCase) {
    const data = result.proposal;
    const invalid = 'La resposta és incompleta o no correspon al cas. Conserva la referència i consulta’n l’estat.';
    if (!hex(result.case_id) || (expectedCase && result.case_id !== expectedCase)
      || !hex(result.preview_hash) || !['PREVIEWED', 'COMPLETED'].includes(result.state)
      || !['VERIFIED', 'UNAVAILABLE', 'REVIEW'].includes(result.external_evidence_state)
      || !Number.isSafeInteger(result.expires_at) || result.expires_at <= 0
      || typeof result.idempotency_reused !== 'boolean'
      || !data || !money(data.amount) || cents(data.amount) <= 0n || data.currency !== 'EUR'
      || !text(data.method, 40) || !text(data.reference_masked, 160) || !text(data.bank, 120)
      || !text(data.settled_at, 40) || !text(data.reason_code, 64) || !text(data.reason)
      || !text(data.decision_ref, 120) || !data.beneficiary
      || !text(data.beneficiary.type, 40) || !text(data.beneficiary.name, 180)
      || !text(data.beneficiary.ref_masked, 160)
      || data.beneficiary.destination_verified !== (result.external_evidence_state === 'VERIFIED')
      || !Array.isArray(data.allocations) || data.allocations.length < 1 || data.allocations.length > 50) {
      throw new Error(invalid);
    }
    let total = 0n;
    for (const row of data.allocations) {
      if (!row || !uuid(row.uuid_factura) || !Number.isSafeInteger(row.source_enrollment_id)
        || row.source_enrollment_id < 1 || !money(row.amount) || cents(row.amount) <= 0n
        || (row.uuid_credit !== null && !uuid(row.uuid_credit))) throw new Error(invalid);
      total += cents(row.amount);
    }
    if (total !== cents(data.amount)) throw new Error(invalid);
    if (result.state === 'COMPLETED' && (!result.result || !uuid(result.result.uuid_payment)
      || (result.uuid_payment !== undefined && result.uuid_payment !== result.result.uuid_payment))) throw new Error(invalid);
    if (result.credit_review_required !== undefined && typeof result.credit_review_required !== 'boolean') throw new Error(invalid);
    if (result.credit_states !== undefined) {
      if (!Array.isArray(result.credit_states) || result.credit_states.length > 50) throw new Error(invalid);
      for (const credit of result.credit_states) {
        if (!credit || Array.isArray(credit) || !uuid(credit.uuid_credit) || !text(credit.state, 80)
          || /[\u0000-\u001f\u007f]/.test(credit.state)) throw new Error(invalid);
      }
    }
  }
  function renderNotice(notification) {
    const candidate = notification?.status ?? notification?.state;
    const messages = {
      NOT_REQUESTED: 'La comunicació encara no s’ha preparat.',
      PENDING: 'El registre econòmic està complet. La comunicació està pendent; pots reintentar-ne la preparació sense repetir la devolució.',
      CONTACT_REQUIRED: 'Falta un contacte autoritzat. Revisa’l al seu expedient i torna a preparar la notificació. La devolució ja està registrada.',
      QUEUED: 'Notificació en cua. Encara no consta com a enviada.',
      REUSED: 'S’ha recuperat la mateixa notificació. Consulta’n l’estat abans de repetir-ne la preparació.',
      SENT: 'La notificació consta com a enviada pel servei de comunicacions.',
      REVIEW_REQUIRED: 'La comunicació requereix revisió. Conserva la referència de notificació i consulta l’expedient.',
      SUPPRESSED: 'La comunicació consta com a suprimida segons el procés aplicable.'
    };
    noticeState = Object.hasOwn(messages, candidate) ? candidate : 'UNKNOWN';
    const message = messages[noticeState] ?? 'No s’ha pogut determinar l’estat de comunicació. Consulta de nou el cas.';
    byId('refund-notice-status').textContent = message
      + (uuid(notification?.uuid_notification) ? ' Referència: ' + notification.uuid_notification : '');
    noticeButton.hidden = !retryableNotice(noticeState);
  }
  function render(result, expectedCase = null) {
    validate(result, expectedCase);
    const data = result.proposal;
    current = {case_id: result.case_id, preview_hash: result.preview_hash,
      state: result.state, expires_at: result.expires_at, external_evidence_state: result.external_evidence_state};
    recoveryRequired = null;
    remember(result.case_id);
    acknowledgement.checked = false;
    summary.replaceChildren();
    line(data.beneficiary.type === 'ORIGINAL_TPV' ? 'Destinació acreditada' : 'Titular acreditat', data.beneficiary.name + ' · ' + data.beneficiary.ref_masked);
    line('Tipus de titular', data.beneficiary.type === 'PERSON' ? 'Persona' : data.beneficiary.type === 'ENTITY' ? 'Entitat' : data.beneficiary.type === 'ORIGINAL_TPV' ? 'TPV original' : data.beneficiary.type);
    line('Destinació', result.external_evidence_state === 'VERIFIED' ? 'Acreditada a la prova privada' : 'Pendent de revalidació de la prova privada');
    line('Import total retornat', data.amount + ' EUR');
    line('Canal i banc', data.method + ' · ' + data.bank);
    line('Data de retorn acreditada', data.settled_at);
    line('Referència bancària emmascarada', data.reference_masked);
    line('Motiu', data.reason_code + ' · ' + data.reason);
    line('Decisió', data.decision_ref);
    line('Nombre de trams', data.allocations.length);
    line('Referència del cas', result.case_id);
    const body = byId('refund-allocations').querySelector('tbody');
    body.replaceChildren();
    for (const row of data.allocations) {
      const tr = document.createElement('tr');
      for (const value of [row.uuid_factura, row.source_enrollment_id, row.amount + ' EUR', row.uuid_credit ?? 'Cap']) {
        const cell = document.createElement('td'); cell.textContent = String(value); tr.appendChild(cell);
      }
      body.appendChild(tr);
    }
    const completed = result.state === 'COMPLETED';
    byId('refund-confirmation').hidden = completed;
    byId('refund-notification').hidden = !completed;
    if (completed) {
      line('Moviment registrat', result.result.uuid_payment);
      for (const credit of result.credit_states ?? []) {
        const label = credit.state === 'ACTIVE' ? 'Actiu' : credit.state === 'USED' ? 'Consumit' : 'Estat informat: ' + credit.state;
        line('Estat actual del saldo', credit.uuid_credit + ' · ' + label);
      }
      renderNotice(result.notification);
      say(result.idempotency_reused ? 'Registre recuperat. Es conserva la mateixa devolució.' : 'Devolució registrada. Consulta també l’estat de la comunicació.');
    } else {
      line('Proposta vàlida fins a', new Date(result.expires_at * 1000).toLocaleString('ca-ES'));
      say(result.expires_at <= Math.floor(Date.now() / 1000)
        ? 'La proposta ha caducat. Previsualitza de nou amb la mateixa prova abans de confirmar.'
        : 'Revisa totes les dades acreditades i marca la confirmació explícita. Encara no s’ha registrat la devolució al SIF.');
    }
    if (result.external_evidence_state !== 'VERIFIED') {
      const evidenceMessage = result.external_evidence_state === 'UNAVAILABLE'
        ? 'La prova privada no està disponible ara.' : 'La prova privada requereix revisió.';
      say((completed ? 'La devolució consta com a registrada. ' : 'La proposta encara no s’ha confirmat. ')
        + evidenceMessage + ' Conserva el cas i demana’n la revalidació abans de confirmar o preparar comunicacions.');
    }
    if (result.credit_review_required === true) {
      say(status.textContent + '\nL’estat actual d’un saldo consumit requereix revisió. Conserva la referència de la devolució i revisa el saldo al seu expedient abans de fer-ne un altre ús.');
    }
    preview.hidden = false;
    updateControls();
  }
  form.addEventListener('input', () => {
    ++revision;
    acknowledgement.checked = false;
    if (current?.state === 'PREVIEWED' && recoveryRequired === null && !confirming) {
      current = null;
      preview.hidden = true;
      say('Les dades han canviat. Previsualitza-les de nou abans de confirmar.');
    }
    updateControls();
  });
  acknowledgement.addEventListener('change', updateControls);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || recoveryRequired !== null || !form.reportValidity()) return;
    const input = Object.fromEntries(new FormData(form).entries());
    input.action = 'preview_refund';
    const version = revision;
    setBusy(true);
    try {
      const result = await call(input);
      if (version !== revision) {
        if (hex(result.case_id)) remember(result.case_id);
        say('Les dades han canviat durant la consulta. Torna a previsualitzar abans de confirmar.');
        return;
      }
      render(result);
    } catch (error) { say(error.message); }
    finally { setBusy(false); }
  });
  confirm.addEventListener('click', async () => {
    if (busy || recoveryRequired !== null || !current || current.state !== 'PREVIEWED'
      || current.external_evidence_state !== 'VERIFIED'
      || !acknowledgement.checked || current.expires_at <= Math.floor(Date.now() / 1000)) return;
    const original = {...current};
    confirming = true;
    setBusy(true);
    try {
      render(await call({action: 'confirm_refund', case_id: original.case_id,
        preview_hash: original.preview_hash}), original.case_id);
    } catch (error) {
      recoveryRequired = original.case_id;
      remember(original.case_id);
      say(error.message + '\nConsulta el cas original ' + original.case_id + ' abans de tornar a confirmar.');
      status.focus();
    } finally { confirming = false; setBusy(false); }
  });
  byId('refund-recovery').addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !hex(recovery.value)) return;
    if (recoveryRequired !== null && recovery.value !== recoveryRequired) {
      say('Cal consultar primer el cas original: ' + recoveryRequired);
      return;
    }
    const id = recovery.value;
    setBusy(true);
    try { render(await call({action: 'refund_status', case_id: id}), id); }
    catch (error) { say(error.message); }
    finally { setBusy(false); }
  });
  noticeButton.addEventListener('click', async () => {
    if (busy || recoveryRequired !== null || !current || current.state !== 'COMPLETED'
      || current.external_evidence_state !== 'VERIFIED' || !retryableNotice(noticeState)) return;
    const id = current.case_id;
    setBusy(true);
    try { render(await call({action: 'queue_refund_notice', case_id: id}), id); }
    catch (error) {
      // Financial success remains visible. A notice retry cannot create another REFUND.
      recoveryRequired = id;
      remember(id);
      say(error.message + '\nLa devolució consta com a registrada. Consulta el cas original per recuperar l’estat de la comunicació.');
    } finally { setBusy(false); }
  });
  try {
    const saved = sessionStorage.getItem(storageKey);
    if (hex(saved)) {
      remember(saved);
      recoveryRequired = saved;
      say('Hi ha una referència conservada. Consulta el cas original abans de preparar una altra devolució.');
    }
  } catch (_) { /* No data other than the opaque case reference is stored. */ }
  updateControls();
})();
