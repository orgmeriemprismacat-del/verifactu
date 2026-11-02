'use strict';
(() => {
  const status = document.getElementById('recipient-payment-status');
  const button = document.getElementById('recipient-payment-refresh');
  const continuation = document.getElementById('recipient-payment-continue');
  if (!status || !button) return;
  const query = new URLSearchParams(window.location.search);
  const views = query.getAll('view');
  const valid = views.length === 1 && [...query.keys()].length === 1 && /^[a-f0-9]{32}$/.test(views[0]);
  let busy = false;
  const messages = {
    PENDING: ['Pagament pendent de confirmació', 'Encara no consta una confirmació definitiva. No repeteixis el pagament.'],
    PROCESSING: ['S’està registrant el pagament', 'Torna a comprovar aquest rebut d’aquí a uns instants. No repeteixis el pagament.'],
    CONFIRMED: ['Pagament confirmat', 'El cobrament d’aquest rebut s’ha registrat. La resta de la compra conserva el seu saldo.'],
    REJECTED: ['Pagament no autoritzat', 'El banc no ha autoritzat aquest intent. Pots consultar el saldo i preparar un nou pagament.'],
    CANCELLED: ['Intent tancat', 'Aquest intent està tancat. Consulta el saldo de la compra abans de preparar-ne un altre.'],
    REVIEW: ['Pagament en revisió', 'Contacta amb secretaria per revisar aquest rebut. No repeteixis el pagament.'],
  };
  function show(title, text) {
    status.replaceChildren();
    const heading = document.createElement('h1'); heading.textContent = title;
    const paragraph = document.createElement('p'); paragraph.textContent = text;
    status.append(heading, paragraph);
  }
  async function read() {
    if (!valid || busy) return;
    busy = true; button.disabled = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
      const response = await fetch('/ajax/consultar_estat_pagament_receptor.php?view=' + encodeURIComponent(views[0]), {
        credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        signal: controller.signal,
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      });
      const data = await response.json();
      const state = data && data.payment && data.payment.status;
      if (!response.ok || data.ok !== true || !Object.prototype.hasOwnProperty.call(messages, state)) throw new Error('Unavailable');
      show(...messages[state]);
      if (continuation) continuation.hidden = !['CONFIRMED', 'REJECTED'].includes(state);
    } catch (_) {
      show('No podem consultar aquest rebut', 'Torna a comprovar-lo més endavant o contacta amb secretaria abans de repetir el pagament.');
      if (continuation) continuation.hidden = true;
    } finally { clearTimeout(timeout); busy = false; button.disabled = false; }
  }
  button.addEventListener('click', read);
  if (valid) read();
  else { button.disabled = true; show('Consulta no disponible', 'Aquest enllaç no correspon a un rebut consultable.'); }
})();
