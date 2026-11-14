// UC-1764: authorized Intranet controller. Browser fields are never trusted by SIF.
(() => {
  'use strict';
  const form = document.getElementById('uc1764-payer-form');
  if (!form) return;
  const status = document.getElementById('uc1764-status');
  const output = document.getElementById('uc1764-result');
  const csrf = document.querySelector('meta[name="uc1764-csrf"]')?.content || '';
  const field = (id) => document.getElementById('uc1764-' + id);
  let busy = false;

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
    if (!rows || rows.length === 0) status.textContent = 'No hi ha canvis de pagador registrats.';
  }

  async function send(action) {
    if (busy) return;
    const id = Number(field('id').value);
    if (!Number.isSafeInteger(id) || id < 1) {
      status.textContent = 'Cal seleccionar una inscripció vàlida.';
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
      if (!response.ok || result.ok !== true || !result.data) {
        status.textContent = result.message || 'No s’ha pogut confirmar el canvi.';
        return;
      }
      render(result.data.history);
      const deliveriesContainer = document.getElementById('uc1764-deliveries');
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
      (result.data.deliveries || []).forEach((item) => {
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
      if (action !== 'READ') status.textContent = 'Canvi registrat al SIF. Consulta l’historial.';
    } catch (_) {
      status.textContent = 'No es pot consultar el SIF. No repeteixis el canvi sense revisar l’estat.';
    } finally {
      busy = false;
    }
  }
  form.addEventListener('submit', (e) => {e.preventDefault(); send('SET');});
  document.getElementById('uc1764-history').addEventListener('click', () => send('READ'));
  document.getElementById('uc1764-revoke').addEventListener('click', () => {
    if (confirm('Vols revocar el pagador alternatiu i tornar a enviar els codis a l’alumne?')) {
      send('REVOKE');
    }
  });
})();
