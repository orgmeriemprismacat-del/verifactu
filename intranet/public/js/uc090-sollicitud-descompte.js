(() => {
  'use strict';
  const form = document.getElementById('uc090-request');
  const open = document.getElementById('uc090-open');
  const status = document.getElementById('uc090-status');
  const result = document.getElementById('uc090-result');
  const requestLabel = document.getElementById('uc090-request-id');
  const recovery = document.getElementById('uc090-recovery-id');
  const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
  const csrf = document.querySelector('meta[name="uc090-csrf"]')?.content;
  let businessId = null;
  let busy = false;

  async function send(action) {
    if (busy || !csrf) return;
    if (action === 'status') {
      const selected = recovery.value.trim().toLowerCase();
      if (!uuidPattern.test(selected)) {
        result.textContent = 'Introdueix un identificador de petició UUIDv4 vàlid.';
        return;
      }
      businessId = selected;
    } else {
      if (!businessId) businessId = crypto.randomUUID().toLowerCase();
      recovery.value = businessId;
    }
    requestLabel.textContent = businessId;
    busy = true;
    open.disabled = true;
    status.disabled = true;
    result.textContent = 'Consultant el SIF…';
    try {
      const body = new URLSearchParams({csrf,action,request_id:businessId});
      if (action === 'open') {
        body.set('id_insc', document.getElementById('uc090-inscription').value.trim());
        body.set('uuid_payment', document.getElementById('uc090-payment').value.trim());
        body.set('requested_discount_type', document.getElementById('uc090-discount').value.trim());
      }
      const reply = await fetch('/intranet-dev/ajax/uc090-descompte-tarda.php', {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
        body: body.toString(), cache: 'no-store', redirect: 'error'
      });
      const data = await reply.json();
      if (!reply.ok || data?.ok !== true || data?.result?.status !== 'PENDING_COMMERCIAL_REVIEW') {
        throw new Error('REVIEW_REQUIRED');
      }
      result.textContent = 'Petició registrada al SIF. Pendent de revisió comercial; no és cap descompte aprovat.';
    } catch (_) {
      result.textContent = 'Resposta no confirmada. Revisa el cas o recupera l’estat amb el mateix identificador; no en generis un de nou.';
    } finally {
      busy = false;
      open.disabled = false;
      status.disabled = !uuidPattern.test(recovery.value.trim());
    }
  }
  form?.addEventListener('submit', (event) => {
    event.preventDefault();
    if (form.reportValidity()) void send('open');
  });
  status?.addEventListener('click', () => void send('status'));
  recovery?.addEventListener('input', () => {
    status.disabled = !uuidPattern.test(recovery.value.trim());
  });
  for (const id of ['uc090-inscription','uc090-payment','uc090-discount']) {
    document.getElementById(id)?.addEventListener('input', () => {
      // Any new scope needs a fresh business id. Existing ACK can still be
      // recovered by retaining its visible id before editing the form.
      businessId = null;
      requestLabel.textContent = 'Encara no s\'ha generat';
      status.disabled = !uuidPattern.test(recovery.value.trim());
    });
  }
})();
