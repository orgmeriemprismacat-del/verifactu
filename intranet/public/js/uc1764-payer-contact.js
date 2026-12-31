// UC-1764: authorized Intranet controller. Browser fields are never trusted by SIF.
(() => {
  'use strict';
  const form = document.getElementById('uc1764-payer-form');
  if (!form) return;
  const status = document.getElementById('uc1764-status');
  const output = document.getElementById('uc1764-result');
  const csrf = document.querySelector('meta[name="uc1764-csrf"]')?.content || '';
  const field = (id) => document.getElementById('uc1764-' + id);
  const deliveriesContainer = document.getElementById('uc1764-deliveries');
  let busy = false;
  const uncertain = new Set();
  function clearHistory() {
    output.replaceChildren();
    deliveriesContainer.replaceChildren();
  }
  field('id').addEventListener('input', () => {
    clearHistory();
    status.textContent = 'Consulta l’historial de la matrícula seleccionada.';
  });

  function render(rows) {
    output.replaceChildren();
    const table = document.createElement('table');
    table.className = 'table';
    const head = document.createElement('thead');
    const titles = ['Data', 'Persona / centre', 'Correu destinatari', 'Estat', 'Autoritzada per'];
    const tr = document.createElement('tr');
    titles.forEach((name) => {
      const th = document.createElement('th');
      th.textContent = name;
      tr.append(th);
    });
    head.append(tr);
    table.append(head);
    const body = document.createElement('tbody');
    (rows || []).forEach((item) => {
      const row = document.createElement('tr');
      ['CREATED_AT', 'PAYER_NAME', 'PAYER_EMAIL', 'STATUS', 'AUTHORIZED_BY'].forEach((key) => {
        const td = document.createElement('td');
        td.textContent = String(item[key] || '');
        row.append(td);
      });
      body.append(row);
    });
    table.append(body);
    output.append(table);
  }

  async function send(action) {
    if (busy) return;
    clearHistory();
    const id = Number(field('id').value);
    if (!Number.isSafeInteger(id) || id < 1) {
      status.textContent = 'Cal seleccionar una inscripció vàlida.';
      return;
    }
    if (action !== 'READ' && uncertain.has(id)) {
      status.textContent = 'El resultat del canvi anterior no està acreditat. Consulta l’historial abans de tornar-lo a trametre.';
      return;
    }
    const payload = {action, id_insc: id};
    if (action !== 'READ') {
      // A fixed audited reason is sufficient; the secretary only enters
      // the requested payer name and email, not a third mandatory field.
      payload.reason = action === 'SET'
        ? 'SECRETARIA_PAYER_CONTACT_CHANGE'
        : 'SECRETARIA_RESTORE_STUDENT_CONTACT';
      if (action === 'SET') {
        payload.payer_name = field('name').value.trim();
        payload.payer_email = field('email').value.trim();
        if (!payload.payer_name || !field('email').checkValidity()) {
          status.textContent = 'Revisa el nom i el correu del pagador.';
          return;
        }
      }
    }
    busy = true;
    if (action !== 'READ') uncertain.add(id);
    field('id').disabled = true;
    status.textContent = 'S’està comprovant la sol·licitud…';
    try {
      const response = await fetch('/alumnes-autoritzar-pagador.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrf
        },
        body: JSON.stringify(payload)
      });
      const result = await response.json();
      if (!response.ok || result?.ok !== true) {
        status.textContent = result?.message || 'No s’ha pogut confirmar la sol·licitud.';
        return;
      }
      const data = result.data;
      if (!data || data.id_insc !== id || Number(field('id').value) !== id
          || !Number.isSafeInteger(data.idpag) || data.idpag <= 0
          || data.changed !== (action !== 'READ')
          || !Array.isArray(data.history) || !Array.isArray(data.deliveries)
          || [...data.history, ...data.deliveries].some(row => !row || typeof row !== 'object' || Array.isArray(row))) {
        status.textContent = 'No s’ha pogut acreditar el resultat de la matrícula seleccionada. Consulta l’historial abans de repetir cap canvi.';
        return;
      }
      render(data.history);
      deliveriesContainer.replaceChildren();
      const mailTable = document.createElement('table');
      mailTable.className = 'table';
      const mailHead = document.createElement('thead');
      const header = document.createElement('tr');
      ['Sol·licitud', 'Correu previst', 'Destinació SMTP real', 'Estat', 'SMTP acceptat', 'Codi verificat'].forEach((name) => {
        const th = document.createElement('th');
        th.textContent = name;
        header.append(th);
      });
      mailHead.append(header);
      mailTable.append(mailHead);
      const mailBody = document.createElement('tbody');
      data.deliveries.forEach((item) => {
        const tr = document.createElement('tr');
        ['CREATED_AT','RECIPIENT_EMAIL_SNAPSHOT','SMTP_DESTINATION_EMAIL','STATUS','SMTP_ACCEPTED_AT','VERIFIED_AT'].forEach((key) => {
          const td = document.createElement('td');
          td.textContent = String(item[key] || '');
          tr.append(td);
        });
        mailBody.append(tr);
      });
      mailTable.append(mailBody);
      deliveriesContainer.append(mailTable);
      uncertain.delete(id);
      status.textContent = action !== 'READ' ? 'Canvi registrat al SIF. Consulta l’historial.'
        : data.history.length === 0 ? 'No hi ha canvis de pagador registrats.' : 'Historial consultat.';
    } catch (_) {
      clearHistory();
      status.textContent = action === 'READ' ? 'No es pot consultar l’historial del SIF.'
        : 'No es pot consultar el SIF. No repeteixis el canvi sense revisar l’estat.';
    } finally {
      field('id').disabled = false;
      busy = false;
    }
  }
  form.addEventListener('submit', (e) => {e.preventDefault(); send('SET');});
  document.getElementById('uc1764-history').addEventListener('click', () => send('READ'));
  document.getElementById('uc1764-revoke').addEventListener('click', () => {
    if (confirm('Vols retirar l’accés alternatiu als futurs codis de pagament? No s’envia cap codi ni es retira l’assumpció del deute.')) {
      send('REVOKE');
    }
  });
})();
