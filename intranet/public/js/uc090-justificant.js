(() => {
  'use strict';
  const el = id => document.getElementById(id);
  const csrf = document.querySelector('meta[name="uc090-proof-csrf"]')?.content;
  const requestInput = el('uc090-proof-request');
  const uploadInput = el('uc090-proof-upload-id');
  const proofFile = el('uc090-proof-file');
  const status = el('uc090-proof-status');
  const checkboxes = ['eligibility', 'retroactivity', 'subject'].map(x => el('uc090-proof-' + x));
  const reviewBtn = el('uc090-proof-review');
  const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
  let busy = false;
  let ready = null;
  let delivered = false;

  const scope = () => requestInput.value.trim().toLowerCase();
  const stateChanged = () => {
    reviewBtn.disabled = busy || !delivered || !ready || ready.case !== scope()
      || !checkboxes.every(c => c.checked);
  };
  function invalidate() {
    ready = null;
    delivered = false;
    for (const box of checkboxes) box.checked = false;
    el('uc090-proof-fingerprint').textContent = '';
    stateChanged();
  }
  requestInput?.addEventListener('input', invalidate);
  checkboxes.forEach(box => box?.addEventListener('change', stateChanged));
  const actionButtons = ['upload','attach','preview','download','review'].map(action =>
    el('uc090-proof-' + action));
  function busyState(value) {
    busy = value;
    for (const btn of actionButtons) btn.disabled = value;
    stateChanged();
  }
  async function dispatch(action) {
    if (!csrf || busy) return;
    const request = scope();
    if (!uuid.test(request)) {
      status.textContent = 'Introdueix un UUIDv4 de sol·licitud vàlid.';
      return;
    }
    if (action === 'review' && (!ready || ready.case !== request || !delivered
      || !checkboxes.every(c => c.checked))) {
      status.textContent = 'Cal descarregar i revisar aquest document abans de confirmar.';
      return;
    }
    const params = new FormData();
    params.set('csrf', csrf);
    params.set('action', action);
    params.set('request_id', request);
    if (action === 'upload') {
      if (!uploadInput.value.trim()) uploadInput.value = crypto.randomUUID();
      if (!uuid.test(uploadInput.value.trim()) || !proofFile.files?.length
        || proofFile.files[0].size < 1 || proofFile.files[0].size > 2097152) {
        status.textContent = 'Cal un fitxer PDF/PNG/JPEG vàlid, un UUID de pujada i un màxim de 2 MiB.';
        return;
      }
      params.set('upload_id', uploadInput.value.trim().toLowerCase());
      params.set('proof', proofFile.files[0]);
    }
    if (action === 'review') {
      const reason = el('uc090-proof-reason').value.trim();
      if (!/^[A-Z][A-Z0-9_.:-]{2,79}$/.test(reason)) {
        status.textContent = 'El codi del motiu no és vàlid.';
        return;
      }
      params.set('content_hash', ready.hash);
      params.set('reason_code', reason);
      params.set('eligibility', '1');
      params.set('retroactivity', '1');
      params.set('subject', '1');
    }
    busyState(true);
    status.textContent = 'Comprovant l’expedient al SIF…';
    try {
      const response = await fetch('/intranet-dev/ajax/uc090-justificant.php', {
        method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',body:params
      });
      if (!response.ok) throw new Error('NOT_CONFIRMED');
      if (action === 'download') {
        const mime = (response.headers.get('content-type') || '').split(';')[0].trim();
        if (!['application/pdf','image/png','image/jpeg'].includes(mime)) throw new Error('WRONG_MIME');
        const file = await response.blob();
        if (file.size <= 0 || file.size > 2097152 || ready?.case !== request
          || scope() !== request) throw new Error('STALE_DOWNLOAD');
        const suffix = mime==='application/pdf'?'pdf':mime==='image/png'?'png':'jpg';
        const url=URL.createObjectURL(file);
        try {
          const link=document.createElement('a');
          link.href=url;
          link.download='justificant-uc090.'+suffix;
          document.body.append(link);
          link.click();
          link.remove();
        } finally { setTimeout(() => URL.revokeObjectURL(url), 60000); }
        delivered = true;
        status.textContent = 'Document lliurat. Revisa’l i marca les tres confirmacions explícites.';
      } else {
        const body=await response.json();
        if (body?.ok!==true || body?.result?.request_id!==request || scope()!==request)
          throw new Error('INVALID_ACK');
        const out=body.result;
        const expected={upload:'PRIVATE_UPLOAD_READY_PENDING_ATTACHMENT',
          attach:'PROOF_ATTACHED_PENDING_REVIEW',
          preview:'PROOF_READY_FOR_HUMAN_REVIEW',
          review:'PRIVATE_REVIEW_AUTHORIZED_PENDING_GRANT'}[action];
        if (out.status!==expected) throw new Error('INVALID_STATUS');
        if (action==='preview') {
          if (!/^[a-f0-9]{64}$/.test(out.content_hash || '')
            || !Number.isSafeInteger(out.size_bytes) || out.size_bytes <= 0
            || out.size_bytes > 2097152) throw new Error('INVALID_METADATA');
          ready={case:request,hash:out.content_hash};
          delivered=false;
          el('uc090-proof-fingerprint').textContent=
            'SHA-256 del document vinculat: '+out.content_hash+' · bytes: '+out.size_bytes;
        } else if (action==='upload'||action==='attach'||action==='review') {
          invalidate();
        }
        status.textContent={upload:'Fitxer privat desat; encara no està vinculat a la matrícula.',
          attach:'Document vinculat; pendent de revisió humana.',
          preview:'Document privat verificat. Descarrega’l per revisar.',
          review:'Revisió humana registrada. Pendent de concessió comercial i fiscalitat.'}[action];
      }
    } catch (_) {
      status.textContent = 'Resposta no confirmada. Revisa l’estat i reutilitza els mateixos identificadors; no pressuposis una aprovació.';
    } finally { busyState(false); }
  }
  ['upload','attach','preview','download','review'].forEach(action =>
    el('uc090-proof-'+action)?.addEventListener('click', () => void dispatch(action)));
})();
