'use strict';

// The backoffice authorizer is server-side. This JS only coordinates two
// explicitly confirmed UI steps and is not a source of identity or permission.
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

  const reset = () => {
    verified = null;
    confirmation.checked = false;
    confirmation.disabled = true;
    blockButton.disabled = true;
    previewText.textContent = '';
    resultText.textContent = '';
  };

  const getScope = () => {
    const rawId = document.getElementById('id_insc').value.trim();
    const rawIdpag = document.getElementById('idpag').value.trim();
    const reason = document.getElementById('reason_code').value;
    if (!/^[1-9]\d*$/.test(rawId) || !/^[1-9]\d*$/.test(rawIdpag)) {
      throw new Error('Cal indicar la inscripció i l’IDPAG originals.');
    }
    const id_insc = Number(rawId);
    const idpag = Number(rawIdpag);
    if (!Number.isSafeInteger(id_insc) || !Number.isSafeInteger(idpag)) {
      throw new Error('Identificador fora de rang.');
    }
    if (!['WITHDRAWAL', 'COURSE_CHANGE', 'ADMIN_INVALIDATION'].includes(reason)) {
      throw new Error('Selecciona el motiu de l’anul·lació.');
    }
    return { id_insc, idpag, reason_code: reason, source_type: 'CURS' };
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
    let result;
    try {
      result = await response.json();
    } catch (_) {
      throw new Error('No s’ha rebut una resposta vàlida del servei de pagaments.');
    }
    if (!response.ok || result.ok !== true) {
      throw new Error(response.status >= 500
        ? 'El servei SIF no està disponible.'
        : (result.error || 'No s’ha pogut completar la sol·licitud.'));
    }
    return result;
  }

  form.querySelectorAll('#id_insc,#idpag,#reason_code').forEach(el => {
    el.addEventListener('input', reset);
    el.addEventListener('change', reset);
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
      const selected = getScope();
      const summary = await post({
        action: 'preview_original_course_link',
        id_insc: selected.id_insc,
        idpag: selected.idpag
      });
      if (summary.read_only !== true
        || summary.anchor_enrollment_id !== selected.id_insc
        || summary.idpag !== selected.idpag) {
        throw new Error('El SIF no ha verificat la inscripció i el seu IDPAG.');
      }
      verified = JSON.stringify(selected);
      previewText.textContent = summary.link_blocked
        ? 'Aquest IDPAG ja està bloquejat; no s’anul·larà cap factura ni cobrament.'
        : 'Inscripció i IDPAG verificats. L’anul·lació no cancel·la deutes, factures ni pagaments.';
      confirmation.disabled = false;
    } catch (error) {
      previewText.textContent = error.message || 'No s’ha pogut verificar l’enllaç.';
    } finally {
      busy = false;
      previewButton.disabled = false;
    }
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !confirmation.checked || verified === null) return;
    let selected;
    try {
      selected = getScope();
      if (JSON.stringify(selected) !== verified) {
        throw new Error('Les dades han canviat: torna a verificar-les.');
      }
    } catch (error) {
      reset();
      resultText.textContent = error.message || 'Cal tornar a verificar.';
      return;
    }
    busy = true;
    blockButton.disabled = true;
    previewButton.disabled = true;
    try {
      const result = await post({
        action: 'block_original_course_link',
        ...selected,
        confirmed: true
      });
      if (!result.blocked) {
        throw new Error('El SIF no ha confirmat el bloqueig.');
      }
      resultText.textContent = result.idempotency_reused
        ? 'L’enllaç ja estava bloquejat pel mateix operador i motiu.'
        : 'Enllaç antic bloquejat. Els deutes, les factures i els pagaments confirmats no han canviat.';
    } catch (error) {
      resultText.textContent = error.message || 'No s’ha pogut anul·lar l’enllaç.';
    } finally {
      busy = false;
      previewButton.disabled = false;
      confirmation.checked = false;
      confirmation.disabled = true;
      verified = null;
    }
  });
})();