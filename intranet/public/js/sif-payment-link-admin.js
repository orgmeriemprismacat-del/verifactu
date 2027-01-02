'use strict';

(() => {
  const root = document.getElementById('payment-link-admin');
  if (!root) return;
  const form = document.getElementById('payment-link-admin-form');
  const previewButton = document.getElementById('preview-link');
  const blockButton = document.getElementById('block-link');
  const confirmation = document.getElementById('confirm-link');
  const previewText = document.getElementById('preview-result');
  const resultText = document.getElementById('block-result');
  const url = root.dataset.api;
  const csrf = root.dataset.csrf;

  // The existing Intranet uses red alerts for errors, green for success and blue for information.
  // Text only: never interpret a SIF message or one-time bearer URL as HTML.
  const setStatus = (node, message, state = 'info') => {
    node.textContent = message;
    if (message) {
      node.dataset.state = state;
      node.setAttribute('role', state === 'error' ? 'alert' : 'status');
    } else {
      delete node.dataset.state;
      node.setAttribute('role', 'status');
    }
  };

  let verified = null;
  let busy = false;
  let debtPreview = null;
  let preparedAuth = null;
  const publicationAllowed = root.dataset.linkEnabled === '1';
  const publicationArea = document.getElementById('withdrawn-link-publish-area');
  const publicationConfirm = document.getElementById('confirm-publication');
  const publicationButton = document.getElementById('publish-debt-link');
  const publishedUrl = document.getElementById('published-debt-url');
  const cancelNewUuid = document.getElementById('cancel-new-link-uuid');
  const cancelNewConfirm = document.getElementById('confirm-cancel-new-link');
  const cancelNewButton = document.getElementById('cancel-new-link');
  const cancelNewResult = document.getElementById('cancel-new-link-result');
  const debtPreviewButton = document.getElementById('preview-debt');
  const debtPrepareButton = document.getElementById('prepare-debt');
  const debtConfirmation = document.getElementById('confirm-debt');
  const debtPreviewText = document.getElementById('debt-preview-result');
  const debtPrepareText = document.getElementById('debt-prepare-result');
  const debtScope = () => {
    const idRaw = document.getElementById('id_insc').value;
    const idpagRaw = document.getElementById('idpag').value;
    if (!/^[1-9]\d*$/.test(idRaw) || !/^[1-9]\d*$/.test(idpagRaw)) {
      throw new Error('Cal indicar la inscripció i el seu IDPAG originals.');
    }
    const id = Number(idRaw);
    const idpag = Number(idpagRaw);
    if (!Number.isSafeInteger(id) || !Number.isSafeInteger(idpag)) {
      throw new Error('Identificador fora de rang.');
    }
    return {id_insc: id, idpag};
  };
  const resetDebt = () => {
    debtPreview = null;
    preparedAuth = null;
    publicationArea.hidden = true;
    publicationConfirm.checked = false;
    publicationButton.disabled = true;
    setStatus(publishedUrl, '');
    debtConfirmation.checked = false;
    debtConfirmation.disabled = true;
    debtPrepareButton.disabled = true;
    setStatus(debtPreviewText, '');
    setStatus(debtPrepareText, '');
  };

  const scope = () => {
    const enrollment = document.getElementById('id_insc').value;
    const idpag = document.getElementById('idpag').value;
    const reason = document.getElementById('reason_code').value;
    if (!/^[1-9]\d*$/.test(enrollment) || !/^[1-9]\d*$/.test(idpag)) {
      throw new Error('Cal indicar els identificadors originals vàlids.');
    }
    const id = Number(enrollment);
    const paymentId = Number(idpag);
    if (!Number.isSafeInteger(id) || !Number.isSafeInteger(paymentId)) {
      throw new Error('Identificador fora de rang.');
    }
    if (!['WITHDRAWAL', 'COURSE_CHANGE', 'ADMIN_INVALIDATION'].includes(reason)) {
      throw new Error('Selecciona el motiu de l’anul·lació.');
    }
    return {id_insc: id, idpag: paymentId, reason_code: reason, source_type: 'CURS'};
  };

  const reset = () => {
    verified = null;
    confirmation.checked = false;
    confirmation.disabled = true;
    blockButton.disabled = true;
    setStatus(previewText, '');
    setStatus(resultText, '');
  };

  async function post(payload) {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify({...payload, csrf_token: csrf})
    });
    let result;
    try {
      result = await response.json();
    } catch (_) {
      throw new Error('La intranet ha retornat una resposta inesperada (HTTP ' + response.status
        + '). No es pot confirmar el resultat. Comprova l’estat abans de repetir l’operació.');
    }
    if (response.status === 403 && result && result.error_code === 'INTRA_PAYMENT_LINK_CSRF_INVALID') {
      // The rejected POST had no effect. Never silently retry a fiscal action.
      reset();
      resetDebt();
      cancelNewConfirm.checked = false;
      cancelNewButton.disabled = true;
      throw new Error('La sessió de la intranet ha canviat o no s’ha pogut validar. Recarrega la pàgina i torna a verificar la inscripció. No s’ha executat cap anul·lació.');
    }
    if (!response.ok || !result || result.ok !== true) {
      // Show only the sanitized, reference-tagged server message for 5xx errors.
      // Do not leak arbitrary HTML/proxy diagnostics into the user interface.
      if (response.status >= 500) {
        const safeReference = typeof result?.reference === 'string'
          && /^[a-f0-9]{16}$/.test(result.reference);
        const safeMessage = safeReference && typeof result.error === 'string'
          ? result.error
          : 'No s’ha pogut completar l’operació (HTTP ' + response.status
            + '). Contacta amb suport.informatic@prisma.cat.';
        throw new Error(safeMessage);
      }
      throw new Error(typeof result?.error === 'string' && result.error
        ? result.error : 'No s’ha pogut completar la sol·licitud.');
    }
    return result;
  }

  form.querySelectorAll('input,select').forEach(el => {
    if (el !== confirmation) {
      el.addEventListener('input', () => { reset(); resetDebt(); });
      el.addEventListener('change', () => { reset(); resetDebt(); });
    }
  });
  confirmation.addEventListener('change', () => {
    blockButton.disabled = busy || !confirmation.checked || verified === null;
  });

  previewButton.addEventListener('click', async () => {
    if (busy) return;
    reset();
    busy = true;
    previewButton.disabled = true;
    try {
      const data = scope();
      const summary = await post({
        action: 'preview_original_course_link',
        id_insc: data.id_insc, idpag: data.idpag
      });
      if (summary.read_only !== true
        || summary.anchor_enrollment_id !== data.id_insc
        || summary.idpag !== data.idpag) {
        throw new Error('El SIF no ha verificat la inscripció i el seu IDPAG.');
      }
      verified = JSON.stringify(data);
      setStatus(previewText, summary.link_blocked
        ? 'Aquest IDPAG ja està bloquejat. No s’anul·larà cap factura ni cobrament.'
        : 'Inscripció i IDPAG originals verificats. El bloqueig no cancel·la deutes, factures ni pagaments.', 'success');
      confirmation.disabled = false;
    } catch (error) {
      setStatus(previewText, error.message || 'No s’ha pogut verificar la inscripció.', 'error');
    } finally {
      busy = false;
      previewButton.disabled = false;
    }
  });

  debtConfirmation.addEventListener('change', () => {
    debtPrepareButton.disabled = busy || !debtConfirmation.checked || debtPreview === null;
  });

  debtPreviewButton.addEventListener('click', async () => {
    if (busy) return;
    resetDebt();
    busy = true;
    debtPreviewButton.disabled = true;
    try {
      const ids = debtScope();
      const response = await post({action: 'preview_withdrawn_debt', id_insc: ids.id_insc});
      if (response.read_only !== true || response.can_start_redsys !== false
        || response.id_insc !== ids.id_insc || response.idpag !== ids.idpag
        || !/^[a-f0-9]{64}$/.test(response.fingerprint)
        || !/^\d{1,10}\.\d{2}$/.test(response.amount)
      ) {
        throw new Error('El SIF no ha reconciliat el deute del curs original.');
      }
      debtPreview = {ids, fingerprint: response.fingerprint, amount: response.amount};
      setStatus(debtPreviewText,
        'Deute fiscal conciliat provisionalment: ' + response.amount
        + ' €. Aquesta dada no és una autorització de cobrament.', 'info');
      debtConfirmation.disabled = false;
    } catch (error) {
      setStatus(debtPreviewText, error.message || 'No es pot preparar aquest deute.', 'error');
    } finally {
      busy = false;
      debtPreviewButton.disabled = false;
    }
  });

  debtPrepareButton.addEventListener('click', async () => {
    if (busy || !debtConfirmation.checked || debtPreview === null) return;
    const original = debtPreview;
    try {
      if (JSON.stringify(debtScope()) !== JSON.stringify(original.ids)) {
        throw new Error('La inscripció ha canviat. Torna a previsualitzar-la.');
      }
    } catch (error) {
      resetDebt();
      setStatus(debtPrepareText, error.message, 'error');
      return;
    }
    busy = true;
    debtPrepareButton.disabled = true;
    debtPreviewButton.disabled = true;
    try {
      const response = await post({
        action: 'prepare_withdrawn_debt',
        id_insc: original.ids.id_insc,
        expected_fingerprint: original.fingerprint,
        confirmed: true
      });
      if (response.status !== 'PREPARED_NOT_PAYABLE'
        || response.can_start_redsys !== false) {
        throw new Error('El SIF ha retornat un estat no autoritzat.');
      }
      setStatus(debtPrepareText,
        'Expedient preparat: ' + response.uuid_auth
        + '. Import: ' + response.amount
        + ' €. El cobrament continua subjecte a autorització independent.', 'success');
      if (publicationAllowed && /^[a-f0-9-]{36}$/.test(response.uuid_auth)) {
        preparedAuth = {id_insc: original.ids.id_insc, uuid_auth: response.uuid_auth};
        publicationArea.hidden = false;
      }
    } catch (error) {
      setStatus(debtPrepareText, error.message || 'No s’ha pogut preparar el deute.', 'error');
    } finally {
      busy = false;
      debtPreviewButton.disabled = false;
      debtConfirmation.checked = false;
      debtConfirmation.disabled = true;
      debtPreview = null;
    }
  });

  publicationConfirm.addEventListener('change', () => {
    publicationButton.disabled = busy || !publicationConfirm.checked || preparedAuth === null;
  });

  publicationButton.addEventListener('click', async () => {
    if (busy || !publicationConfirm.checked || preparedAuth === null) return;
    const selected = preparedAuth;
    try {
      if (debtScope().id_insc !== selected.id_insc) {
        throw new Error('La matrícula original ha canviat. Torna a preparar l’expedient.');
      }
    } catch (error) {
      resetDebt();
      setStatus(publishedUrl, error.message, 'error');
      return;
    }
    busy = true;
    publicationButton.disabled = true;
    try {
      const response = await post({
        action: 'publish_withdrawn_debt_link',
        id_insc: selected.id_insc,
        uuid_auth: selected.uuid_auth,
        confirmed: true
      });
      if (response.state !== 'LINK_ISSUED'
        || response.can_start_redsys !== false
        || typeof response.url !== 'string'
        || !/^https:\/\/pay-(?:dev|test)\.prisma\.cat\/deute-baixa\?token=[a-f0-9]{64}$/.test(response.url)
      ) {
        throw new Error('No s’ha rebut una URL segura del SIF.');
      }
      // Text, never innerHTML. Token is displayed once for an operator to copy;
      // it is never sent to an analytics pixel or logged in the browser.
      setStatus(publishedUrl, 'Enllaç nou (copia’l ara; només es mostra un cop): '
        + response.url + ' · Caduca: ' + response.expires_at, 'success');
      cancelNewUuid.value = selected.uuid_auth;
      preparedAuth = null;
      publicationConfirm.checked = false;
      publicationConfirm.disabled = true;
    } catch (error) {
      setStatus(publishedUrl, error.message || 'No s’ha pogut publicar l’enllaç.', 'error');
    } finally {
      busy = false;
      publicationButton.disabled = true;
    }
  });

  const refreshCancelEnabled = () => {
    cancelNewButton.disabled = busy || !cancelNewConfirm.checked
      || !/^[a-f0-9-]{36}$/.test(cancelNewUuid.value.trim());
  };
  cancelNewConfirm.addEventListener('change', refreshCancelEnabled);
  cancelNewUuid.addEventListener('input', () => {
    setStatus(cancelNewResult, '');
    refreshCancelEnabled();
  });

  cancelNewButton.addEventListener('click', async () => {
    if (busy || !cancelNewConfirm.checked) return;
    const uuid = cancelNewUuid.value.trim();
    if (!/^[a-f0-9-]{36}$/.test(uuid)) {
      setStatus(cancelNewResult, 'Indica un UUID d’expedient vàlid.', 'error');
      return;
    }
    const enrollmentRaw = document.getElementById('id_insc').value.trim();
    const idInsc = /^[1-9]\d*$/.test(enrollmentRaw)
      ? Number(enrollmentRaw) : NaN;
    if (!Number.isSafeInteger(idInsc) || idInsc < 1) {
      setStatus(cancelNewResult, 'Indica la inscripció original de l’expedient.', 'error');
      return;
    }
    busy = true;
    cancelNewButton.disabled = true;
    try {
      const result = await post({
        action: 'cancel_withdrawn_debt_link',
        id_insc: idInsc,
        uuid_auth: uuid,
        confirmed: true
      });
      if (result.state !== 'CANCELLED') {
        throw new Error('El SIF no ha confirmat l’anul·lació de la nova URL.');
      }
      setStatus(cancelNewResult,
        'Nova autorització anul·lada. No es modifica cap deute, factura ni cobrament.', 'success');
      // Any previously displayed bearer URL is obsolete and should be
      // cleared from the screen; do not expose or retain it for copy.
      setStatus(publishedUrl, '');
      cancelNewConfirm.checked = false;
    } catch (error) {
      setStatus(cancelNewResult, error.message || 'Cal conciliar aquest enllaç amb Redsys.', 'error');
    } finally {
      busy = false;
      refreshCancelEnabled();
    }
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !confirmation.checked || verified === null) return;
    let data;
    try {
      data = scope();
      if (JSON.stringify(data) !== verified) {
        throw new Error('Les dades han canviat: torna a verificar-les.');
      }
    } catch (error) {
      reset();
      setStatus(resultText, error.message, 'error');
      return;
    }
    busy = true;
    blockButton.disabled = true;
    previewButton.disabled = true;
    try {
      const result = await post({
        action: 'block_original_course_link',
        ...data,
        confirmed: true
      });
      setStatus(resultText, result.blocked
        ? 'Enllaç antic bloquejat. No s’han modificat el deute, les factures ni els pagaments confirmats.'
        : 'El SIF no ha confirmat el bloqueig.', result.blocked ? 'success' : 'error');
    } catch (error) {
      setStatus(resultText, error.message || 'No s’ha pogut bloquejar l’enllaç.', 'error');
    } finally {
      busy = false;
      previewButton.disabled = false;
      confirmation.checked = false;
      confirmation.disabled = true;
      verified = null;
    }
  });
})();

// FAC-021: independent grouped invitation command; never alters CURS debt state.
(() => {
  const panel = document.getElementById('payment-link-grouped');
  if (!panel) return;
  const byId = id => document.getElementById(id);
  const form = byId('grouped-invitation-form');
  const source = byId('grouped-source');
  const idpag = byId('grouped-idpag');
  const read = byId('grouped-read');
  const rotate = byId('grouped-rotate');
  const revoke = byId('grouped-revoke');
  const confirm = byId('grouped-confirm');
  const status = byId('grouped-status');
  const linkArea = byId('grouped-link-area');
  const link = byId('grouped-url');
  const copy = byId('grouped-copy');
  const descriptions = {
    INITIAL: 'No consta cap substitució d’aquesta invitació.',
    ROTATED: 'Hi ha una invitació vigent.',
    REVOKED: 'La invitació està revocada.',
    STALE_CONTACT: 'El destinatari ha canviat. Cal una nova invitació.',
    EXPIRED: 'La invitació ha caducat.',
    UNAVAILABLE: 'Aquest pagament no admet ara una invitació nova.'
  };
  let snapshot = null;
  let busy = false;
  let revision = 0;
  const scope = () => {
    const value = idpag.value.trim();
    if (!['PACK','GRUP'].includes(source.value) || !/^[1-9][0-9]{0,18}$/.test(value))
      throw new Error('Indica un tipus i un IDPAG vàlids.');
    return {source: source.value, idpag: value};
  };
  const same = (a,b) => a && b && a.source === b.source && a.idpag === b.idpag;
  const message = (value,state='info') => {
    status.textContent = value;
    status.dataset.state = state;
    status.setAttribute('role', state==='error'?'alert':'status');
  };
  const clearLink = () => { link.value=''; linkArea.hidden=true; };
  const controls = () => {
    read.disabled=busy;
    source.disabled=busy;
    idpag.disabled=busy;
    confirm.disabled=busy || !snapshot || !(snapshot.can_rotate || snapshot.can_revoke);
    rotate.disabled=busy || !snapshot || !confirm.checked || !snapshot.can_rotate;
    revoke.disabled=busy || !snapshot || !confirm.checked || !snapshot.can_revoke;
    copy.disabled=busy || !snapshot || !link.value;
  };
  const reset = () => {
    revision++;
    snapshot=null;
    confirm.checked=false;
    clearLink();
    message('');
    controls();
  };
  const show = result => {
    snapshot=result;
    confirm.checked=false;
    clearLink();
    let text=descriptions[result.status];
    if (result.url) {
      link.value=result.url;
      linkArea.hidden=false;
      if (result.expires_at===null) text += ' Sense caducitat temporal; subjecte a revocació i saldo vigent.';
      else {
        const expiry=new Date(result.expires_at);
        text += ' Caduca el ' + expiry.toLocaleString('ca-ES', {timeZone:'Europe/Madrid'}) + '.';
      }
    }
    message(text,result.status==='ROTATED'||result.status==='REVOKED'?'success':'info');
    controls();
  };
  const validate = (result,identity,command,expected) => {
    if (!result || !same(result,identity) || !Object.hasOwn(descriptions,result.status)
        || typeof result.version !== 'string' || !/^(0|[1-9][0-9]{0,18})$/.test(result.version)
        || typeof result.can_rotate!=='boolean'||typeof result.can_revoke!=='boolean')
      throw new Error('No s’ha pogut verificar l’estat retornat.');
    if (command==='ROTATE' && BigInt(result.version)<=BigInt(expected))
      throw new Error('El SIF no ha confirmat una nova versió.');
    if (command==='REVOKE' && (result.status!=='REVOKED'||BigInt(result.version)<BigInt(expected)))
      throw new Error('El SIF no ha confirmat la revocació.');
    if (result.status==='ROTATED') {
      const permanent=typeof result.url==='string' && result.url.startsWith('https://pay-dev.prisma.cat/pagaments/gp5.');
      const prefix='https://pay-dev.prisma.cat/pagaments/'+(permanent?'gp5.':'gp4.')+identity.source+'.'+result.version+'.';
      if (typeof result.url!=='string'||!result.url.startsWith(prefix)
          || !/^[A-Za-z0-9_-]+$/.test(result.url.slice(prefix.length))
          || (permanent?result.expires_at!==null:(typeof result.expires_at!=='string'||!(Date.parse(result.expires_at)>Date.now()))))
        throw new Error('L’enllaç o la seva caducitat no són vàlids.');
    } else if (result.url!==null||result.expires_at!==null) {
      throw new Error('El SIF ha retornat una invitació inconsistent.');
    }
    return result;
  };
  const submit = async command => {
    if (busy) return;
    let identity;
    try { identity=scope(); }
    catch (error) { reset(); message(error.message,'error'); return; }
    const original=snapshot;
    if (command!=='READ' && (!same(original,identity)||!confirm.checked
        || !(command==='ROTATE'?original.can_rotate:original.can_revoke))) {
      reset(); message('Consulta i confirma la invitació abans de modificar-la.','error'); return;
    }
    const expected=original?.version;
    reset(); busy=true; controls();
    const epoch=revision;
    message(command==='READ'?'Consultant l’estat…':'Confirmant l’operació…');
    try {
      const payload={action:'grouped_invitation',command,...identity,csrf_token:panel.dataset.csrf};
      if (command!=='READ') Object.assign(payload,{expected_version:expected,confirmed:true});
      const response=await fetch(panel.dataset.api,{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/json','Accept':'application/json',
          'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':panel.dataset.csrf},
        body:JSON.stringify(payload)
      });
      if (epoch!==revision) return;
      if (!response.ok) {
        const error=response.status===409?'L’estat ha canviat o l’IDPAG no és vàlid. Torna a consultar-lo.'
          : response.status===401||response.status===403?'Accés no autoritzat. Recarrega la pàgina i verifica els permisos.'
          :'No s’ha pogut confirmar l’operació. Consulta l’estat abans de repetir-la.';
        throw new Error(error);
      }
      const data=await response.json();
      if (epoch!==revision) return;
      if (!same(scope(),identity)||data?.ok!==true) throw new Error('No s’ha pogut verificar la resposta.');
      show(validate(data.result,identity,command,expected));
    } catch (error) {
      if (epoch===revision) {
        reset();
        // Browser/network errors may contain internal paths; use a fixed message.
        message(error instanceof Error && error.message.startsWith('L’estat ha canviat')?error.message:
          'No s’ha pogut confirmar l’operació. Consulta l’estat abans de repetir-la.','error');
      }
    } finally { busy=false; controls(); }
  };
  form.addEventListener('submit', event => { event.preventDefault(); return submit('READ'); });
  rotate.addEventListener('click', () => submit('ROTATE'));
  revoke.addEventListener('click', () => submit('REVOKE'));
  source.addEventListener('change',reset);
  idpag.addEventListener('input',reset);
  confirm.addEventListener('change',controls);
  copy.addEventListener('click',async () => {
    if (!snapshot||!link.value||(snapshot.expires_at!==null && !(Date.parse(snapshot.expires_at)>Date.now()))) {
      reset(); message('La invitació ha caducat o ha canviat. Consulta l’estat.','error'); return;
    }
    try { await navigator.clipboard.writeText(link.value); message('Enllaç copiat.','success'); }
    catch (_) { link.focus(); link.select(); message('Selecciona i copia manualment l’enllaç.'); }
  });
  window.addEventListener('pagehide',reset);
  window.addEventListener('pageshow', event => { if (event.persisted) reset(); });
  controls();
})();
