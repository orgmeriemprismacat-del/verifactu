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

  let verified = null;
  let busy = false;
  let debtPreview = null;
  let preparedAuth = null;
  const publicationAllowed = root.dataset.linkEnabled === '1';
  const publicationArea = document.getElementById('withdrawn-link-publish-area');
  const publicationConfirm = document.getElementById('confirm-publication');
  const publicationButton = document.getElementById('publish-debt-link');
  const publishedUrl = document.getElementById('published-debt-url');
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
    publishedUrl.textContent = '';
    debtConfirmation.checked = false;
    debtConfirmation.disabled = true;
    debtPrepareButton.disabled = true;
    debtPreviewText.textContent = '';
    debtPrepareText.textContent = '';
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
    previewText.textContent = '';
    resultText.textContent = '';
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
      body: JSON.stringify(payload)
    });
    const result = await response.json();
    if (!response.ok || result.ok !== true) {
      throw new Error(response.status >= 500
        ? 'El servei SIF no està disponible.'
        : (result.error || 'No s’ha pogut completar la sol·licitud.'));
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
      const summary = await post({action: 'read_original_economics', id_insc: data.id_insc});
      if (summary.read_only !== true || summary.anchor_enrollment_id !== data.id_insc) {
        throw new Error('El SIF no ha verificat la inscripció original.');
      }
      verified = JSON.stringify(data);
      previewText.textContent = summary.pending_review
        ? 'La inscripció té incidències econòmiques pendents de revisar. El bloqueig no cancel·la el deute ni les factures.'
        : 'Inscripció original reconeguda. El bloqueig no calcula ni cancel·la el deute, i no autoritza cap cobrament nou.';
      confirmation.disabled = false;
    } catch (error) {
      previewText.textContent = error.message || 'No s’ha pogut verificar la inscripció.';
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
      debtPreviewText.textContent =
        'Deute fiscal conciliat provisionalment: ' + response.amount
        + ' €. Aquesta dada no és una autorització de cobrament.';
      debtConfirmation.disabled = false;
    } catch (error) {
      debtPreviewText.textContent = error.message || 'No es pot preparar aquest deute.';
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
      debtPrepareText.textContent = error.message;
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
      debtPrepareText.textContent =
        'Expedient preparat: ' + response.uuid_auth
        + '. Import: ' + response.amount
        + ' €. El cobrament continua subjecte a autorització independent.';
      if (publicationAllowed && /^[a-f0-9-]{36}$/.test(response.uuid_auth)) {
        preparedAuth = {id_insc: original.ids.id_insc, uuid_auth: response.uuid_auth};
        publicationArea.hidden = false;
      }
    } catch (error) {
      debtPrepareText.textContent = error.message || 'No s’ha pogut preparar el deute.';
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
      publishedUrl.textContent = error.message;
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
      publishedUrl.textContent = 'Enllaç nou (copia’l ara; només es mostra un cop): '
        + response.url + ' · Caduca: ' + response.expires_at;
      preparedAuth = null;
      publicationConfirm.checked = false;
      publicationConfirm.disabled = true;
    } catch (error) {
      publishedUrl.textContent = error.message || 'No s’ha pogut publicar l’enllaç.';
    } finally {
      busy = false;
      publicationButton.disabled = true;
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
      resultText.textContent = error.message;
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
      resultText.textContent = result.blocked
        ? 'Enllaç antic bloquejat. No s’han modificat el deute, les factures ni els pagaments confirmats.'
        : 'El SIF no ha confirmat el bloqueig.';
    } catch (error) {
      resultText.textContent = error.message || 'No s’ha pogut bloquejar l’enllaç.';
    } finally {
      busy = false;
      previewButton.disabled = false;
      confirmation.checked = false;
      confirmation.disabled = true;
      verified = null;
    }
  });
})();
