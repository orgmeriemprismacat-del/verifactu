(() => {
  'use strict';
  const byId = id => document.getElementById(id);
  const csrf = document.querySelector('meta[name="uc090-price-csrf"]')?.content;
  const intake = byId('uc090-price-intake');
  const preview = byId('uc090-price-preview');
  const group = byId('uc090-price-review');
  const net = byId('uc090-price-net');
  const verified = byId('uc090-price-verified');
  const submit = byId('uc090-price-submit');
  const status = byId('uc090-price-status');
  const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
  let frozen = null;
  let busy = false;

  const euros = cents => {
    const value = BigInt(cents);
    return String(value / 100n) + ',' + String(value % 100n).padStart(2, '0') + ' €';
  };
  // Never convert currency through binary floating point.
  const exactCents = text => {
    const value = text.trim().replace(',', '.');
    if (!/^(0|[1-9][0-9]{0,9})(\.[0-9]{1,2})?$/.test(value)) return null;
    const parts = value.split('.');
    const whole = parts[0];
    const fraction = (parts[1] || '').padEnd(2, '0');
    const sum = BigInt(whole) * 100n + BigInt(fraction || '0');
    return sum <= 999999999999n ? Number(sum) : null;
  };
  function reset() {
    frozen = null;
    group.hidden = true;
    verified.checked = false;
    submit.disabled = true;
  }
  intake?.addEventListener('input', reset);
  net?.addEventListener('input', () => {
    verified.checked = false;
    submit.disabled = true;
  });
  verified?.addEventListener('change', () => {
    submit.disabled = busy || !verified.checked || !frozen || exactCents(net.value) === null;
  });

  async function request(action) {
    if (busy || !csrf) return;
    const requestId = intake.value.trim().toLowerCase();
    if (!uuid.test(requestId)) {
      status.textContent = 'Cal un UUIDv4 vàlid de la sol·licitud.';
      return;
    }
    if (action === 'preview') reset();
    const after = action === 'authorize' ? exactCents(net.value) : null;
    if (action === 'authorize'
        && (!verified.checked || !frozen || frozen.requestId !== requestId
            || after === null || after >= frozen.before)) {
      status.textContent = 'Cal validar un preu net inferior al de la factura original i confirmar la revisió.';
      return;
    }
    const previous = action === 'authorize' ? frozen : null;
    const body = new URLSearchParams({csrf, action, intake_request_id: requestId});
    if (action === 'authorize') {
      body.set('after_net_cents', String(after));
      body.set('original_quote_hash', previous.originalHash);
    }
    busy = true;
    preview.disabled = true;
    submit.disabled = true;
    status.textContent = 'Comprovant la norma i la factura al SIF…';
    try {
      const http = await fetch('/intranet-dev/ajax/uc090-autoritzar-preu.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
        body: body.toString()
      });
      const json = await http.json();
      if (!http.ok || json?.ok !== true || !json.result) throw new Error('UNCONFIRMED');
      const result = json.result;
      if (intake.value.trim().toLowerCase() !== requestId) throw new Error('STALE_SCOPE');
      if (action === 'preview') {
        if (result.status !== 'PRICE_PREVIEW_REVIEW_ONLY'
            || !Number.isSafeInteger(result.before_net_cents) || result.before_net_cents <= 0
            || !/^[a-f0-9]{64}$/.test(result.original_quote_hash || '')) {
          throw new Error('INVALID_SOURCE');
        }
        frozen = {
          requestId, before: result.before_net_cents,
          originalHash: result.original_quote_hash
        };
        byId('uc090-price-original').textContent =
          'Preu original de la factura: ' + euros(frozen.before) + '.';
        byId('uc090-price-rule').textContent =
          'Norma autoritzada: ' + result.rule_ref + ' · versió ' + result.rule_version + '.';
        group.hidden = false;
        status.textContent = 'La previsualització no registra cap descompte ni crea saldo.';
      } else {
        if (result.status !== 'PRICE_AUTHORIZED_REVIEW_PENDING'
            || result.after_net_cents !== after) throw new Error('INVALID_ACK');
        reset();
        status.textContent = 'Preu comercial autoritzat al SIF. Falta la revisió del justificant i la concessió final; no s’ha emès cap rectificativa ni s’han mogut diners.';
      }
    } catch (_) {
      status.textContent = 'No s’ha pogut confirmar la resposta. Conserveu el mateix UUID i, per al reintent, el mateix preu net.';
    } finally {
      busy = false;
      preview.disabled = false;
      submit.disabled = !verified.checked || !frozen || exactCents(net.value) === null;
    }
  }
  preview?.addEventListener('click', () => void request('preview'));
  submit?.addEventListener('click', () => void request('authorize'));
})();
