'use strict';

(() => {
  const $ = id => document.getElementById(id);
  const csrf = document.querySelector('meta[name="csrf-uc116"]')?.content || '';
  const actor = document.body.dataset.uc116Actor || '';
  const form = $('uc116-lookup');
  const output = $('uc116-status');
  const review = $('uc116-review');
  const decisionOutput = $('uc116-decision-status');
  const queue = $('uc116-cases');
  const queueOutput = $('uc116-list-status');
  const next = $('uc116-next');
  const cache = new Map();
  let current = null;
  let cursor = 0;
  let version = 0;
  let busy = false;

  function report(node, message, error = false) {
    node.textContent = message;
    node.classList.toggle('error', error);
  }
  function pendingKey(id) {
    return 'uc116:secretaria:' + actor + ':' + id;
  }
  function pending(id) {
    try {
      const value = sessionStorage.getItem(pendingKey(id));
      return value ? JSON.parse(value) : cache.get(String(id));
    } catch (_) {
      return cache.get(String(id)) || null;
    }
  }
  function remember(id, item) {
    cache.set(String(id), item);
    try { sessionStorage.setItem(pendingKey(id), JSON.stringify(item)); } catch (_) {}
  }
  function forget(id) {
    cache.delete(String(id));
    try { sessionStorage.removeItem(pendingKey(id)); } catch (_) {}
  }
  function uuid() {
    if (!crypto?.getRandomValues) throw new Error('Es requereix un navegador amb aleatorietat segura.');
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    const data = crypto.getRandomValues(new Uint8Array(16));
    data[6] = (data[6] & 15) | 64;
    data[8] = (data[8] & 63) | 128;
    const h = [...data].map(x => x.toString(16).padStart(2,'0')).join('');
    return [h.slice(0,8),h.slice(8,12),h.slice(12,16),h.slice(16,20),h.slice(20)].join('-');
  }
  async function call(payload, binary = false) {
    const body = new URLSearchParams({ ...payload, csrfToken: csrf });
    const response = await fetch('ajax/uc116-justificants.php', {
      method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest', 'Accept': binary ? '*/*' : 'application/json' },
      body,
    });
    if (binary && response.ok && ['application/pdf','image/jpeg','image/png']
      .includes(response.headers.get('content-type')?.split(';')[0]?.trim())) {
      return { mime: response.headers.get('content-type').split(';')[0], blob: await response.blob() };
    }
    let data;
    try { data = await response.json(); } catch (_) {}
    if (!response.ok || data?.ok !== true) {
      const error = new Error('No es pot confirmar l’operació. Mantén el mateix reintent si és una decisió.');
      error.status = response.status;
      throw error;
    }
    return data;
  }
  function clearReview() {
    current = null;
    review.hidden = true;
    $('uc116-reviewed').checked = false;
    report(decisionOutput, '');
  }
  async function lookup(id) {
    if (busy) return;
    if (!/^[1-9][0-9]{0,10}$/.test(id)) {
      report(output, 'Identificador de matrícula invàlid.', true);
      return;
    }
    clearReview();
    const localVersion = ++version;
    report(output, 'Consultant el SIF…');
    try {
      const state = await call({ action: 'state', id_insc: id });
      if (localVersion !== version) return;
      if (Number(state.id_insc) !== Number(id)) throw new Error('Expedient no coincident.');
      if (state.status !== 'PENDING') {
        report(output, 'Decisió registrada: ' + state.status + '. La projecció comercial i el pagament són processos separats.');
        return;
      }
      const data = await call({ action: 'preview', id_insc: id });
      if (localVersion !== version) return;
      if (data.status !== 'PENDING' || Number(data.id_insc) !== Number(id)
        || !/^[a-f0-9]{64}$/.test(data.content_hash)
        || !Number.isInteger(data.size_bytes) || data.size_bytes < 1 || data.size_bytes > 2097152) {
        throw new Error('La prova no està preparada per revisar.');
      }
      current = { id, hash: data.content_hash };
      $('uc116-metadata').textContent = 'Tipus: ' + data.mime_type + ' · Mida: ' + data.size_bytes + ' bytes. Descàrrega protegida per cas i rol.';
      review.hidden = false;
      $('uc116-reviewed').checked = false;
      const earlier = pending(id);
      if (earlier) {
        if (earlier.hash !== data.content_hash) throw new Error('El justificant ha canviat: cal conciliació.');
        $('uc116-decision').value = earlier.decision;
        report(decisionOutput, 'Reintent pendent. No canviïs el sentit de la decisió ni el seu identificador.');
      }
      report(output, 'Justificant preparat. Descarrega’l abans de decidir.');
    } catch (error) {
      if (localVersion === version) {
        clearReview();
        report(output, error.message, true);
      }
    }
  }
  form.addEventListener('submit', event => {
    event.preventDefault();
    lookup($('uc116-id').value.trim());
  });
  $('uc116-download').addEventListener('click', async () => {
    if (!current || busy) return;
    busy = true;
    const selected = current;
    try {
      const file = await call({action:'download', id_insc:selected.id}, true);
      if (current !== selected) return;
      const type = { 'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png' }[file.mime];
      if (!type || file.blob.size < 1 || file.blob.size > 2097152) throw new Error('Document no verificat.');
      const url = URL.createObjectURL(file.blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'justificant.' + type;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      report(decisionOutput, 'Descarrega completada. Revisa el fitxer abans de registrar la decisió.');
    } catch (error) {
      report(decisionOutput, error.message, true);
    } finally { busy = false; }
  });
  $('uc116-submit').addEventListener('click', async () => {
    if (!current || busy || !$('uc116-reviewed').checked) {
      report(decisionOutput, 'Cal revisar la prova i confirmar-ho expressament.', true);
      return;
    }
    const id = current.id;
    const decision = $('uc116-decision').value;
    const hash = current.hash;
    if (!['APPROVED','REJECTED'].includes(decision)) return;
    const old = pending(id);
    if (old && (old.decision !== decision || old.hash !== hash)) {
      report(decisionOutput, 'Un reintent anterior té dades diferents. Cal conciliació manual.', true);
      return;
    }
    const requestId = old?.requestId || uuid();
    if (!old) remember(id, { requestId, decision, hash });
    busy = true;
    $('uc116-submit').disabled = true;
    report(decisionOutput, 'Registrant decisió sense activar el cobrament…');
    try {
      const result = await call({
        action:'resolve', id_insc:id, decision, content_hash:hash, request_id:requestId
      });
      if (result.status !== 'RECORDED' || result.request_id !== requestId
        || result.decision !== decision || ![
          'PENDING_PROJECTION','PROJECTED','AWAITING_RECONFIRMATION'
        ].includes(result.projection_status)) {
        throw new Error('La resposta no confirma la decisió exacta.');
      }
      forget(id);
      clearReview();
      report(output, 'Decisió manual registrada. Estat comercial: ' + result.projection_status
        + '. No s’ha cobrat ni enviat cap avís des d’aquesta pantalla.');
    } catch (error) {
      if ([401,403,405,422].includes(error.status)) forget(id);
      report(decisionOutput, 'Resultat incert. No generis un nou identificador. ' + error.message, true);
    } finally { busy = false; $('uc116-submit').disabled = false; }
  });

  async function loadQueue(after) {
    if (busy) return;
    ++version;
    clearReview();
    report(queueOutput, 'Actualitzant expedients…');
    try {
      const result = await call({action:'list', after_id: String(after)});
      const items = result.queue?.cases;
      if (!Array.isArray(items) || items.length > 25
        || typeof result.queue.has_more !== 'boolean'
        || !Number.isSafeInteger(result.queue.next_after_id)) {
        throw new Error('Resposta de cua incompleta.');
      }
      queue.replaceChildren();
      for (const entry of items) {
        if (!Number.isSafeInteger(entry.id_insc) || entry.id_insc < 1) throw new Error('Expedient invàlid.');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Matrícula ' + entry.id_insc + ' · Pendent';
        button.addEventListener('click', () => {
          $('uc116-id').value = String(entry.id_insc);
          form.requestSubmit();
        });
        queue.append(button);
      }
      cursor = result.queue.next_after_id;
      next.hidden = !result.queue.has_more;
      report(queueOutput, items.length ? 'Selecciona una matrícula.' : 'Cap expedient en aquesta pàgina.');
    } catch (error) { report(queueOutput, error.message, true); }
  }
  $('uc116-list').addEventListener('click', () => loadQueue(0));
  next.addEventListener('click', () => loadQueue(cursor));
})();