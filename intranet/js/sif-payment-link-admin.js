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
      el.addEventListener('input', reset);
      el.addEventListener('change', reset);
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
