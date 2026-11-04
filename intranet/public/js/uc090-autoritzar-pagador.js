'use strict';

(() => {
  const el = id => document.getElementById(id);
  let busy = false;
  if (!el('m-id').value && globalThis.crypto?.randomUUID)
    el('m-id').value = crypto.randomUUID();

  async function run(action) {
    if (busy) return;
    if (action !== 'status' && !el('m-confirm').checked) {
      el('m-message').textContent = 'Cal una confirmació expressa de la revisió o revocació.';
      return;
    }
    const data = new FormData();
    data.set('csrf', document.querySelector('meta[name="uc090-payer-admin-csrf"]').content);
    data.set('action', action);
    data.set('case_id', el('m-case').value.trim());
    data.set('mandate_id', el('m-id').value.trim());
    data.set('confirmed', el('m-confirm').checked ? '1' : '0');
    if (action === 'authorize') {
      const file = el('m-file').files[0];
      if (!file || file.size < 1 || file.size > 2097152) {
        el('m-message').textContent = 'Seleccioneu una prova privada de fins a 2 MiB.';
        return;
      }
      data.set('identity_binding_id', el('m-binding').value.trim());
      data.set('verified_contact_email', el('m-email').value.trim());
      data.set('review_statement', el('m-statement').value.trim());
      data.set('ttl_seconds', el('m-ttl').value);
      data.set('evidence', file);
    }
    busy = true;
    for (const id of ['m-authorize','m-status','m-revoke']) el(id).disabled = true;
    el('m-message').textContent = 'Verificant el mandat al SIF…';
    try {
      const response = await fetch('/intranet-dev/ajax/uc090-autoritzar-pagador.php', {
        method:'POST', body:data, credentials:'same-origin',
        cache:'no-store', redirect:'error',
      });
      const json = await response.json();
      if (!response.ok || json.ok !== true || !json.result)
        throw new Error('Mandat no confirmat. Consulteu l’estat amb el mateix UUID; no en genereu un altre per reintentar.');
      const result = json.result;
      if (result.case_id !== data.get('case_id')
        || result.mandate_id !== data.get('mandate_id')
        || result.financial_effect_authorized !== false)
        throw new Error('Resposta no coherent amb el mandat.');
      const expiry = result.expires_at ? ' Vigència UTC: ' + result.expires_at + '.' : '';
      el('m-message').textContent = 'Estat: ' + result.status + '.' + expiry
        + ' No s’ha registrat cap elecció del client ni moviment de diners.';
      el('m-confirm').checked = false;
    } catch (error) {
      el('m-message').textContent = error.message || 'Resposta incerta. Consulteu l’estat.';
    } finally {
      busy = false;
      for (const id of ['m-authorize','m-status','m-revoke']) el(id).disabled = false;
    }
  }
  for (const action of ['authorize','status','revoke'])
    el('m-' + action).addEventListener('click', () => run(action));
})();
