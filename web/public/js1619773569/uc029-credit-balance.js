/* UC029 DEV-only: visual read-only credit balance with browser-bound Moodle login.
 * Never submits credit amounts as fiscal authorizations.
 */
(function () {
  'use strict';

  function validCourse(code) {
    return typeof code === 'string' && /^[A-Z0-9_-]{2,32}$/.test(code);
  }

  function formatCents(cents) {
    if (!Number.isSafeInteger(cents) || cents < 0) return null;
    return (cents / 100).toLocaleString('ca-ES', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }) + ' €';
  }

  async function refresh(section) {
    const code = section.getAttribute('data-course-code') || '';
    const status = section.querySelector('#uc029_balance_result');
    const button = section.querySelector('#uc029_balance_connect');
    if (!status || !button || !validCourse(code)) return;
    status.textContent = 'Comprovant si tens saldo disponible…';
    try {
      const response = await fetch(
        '/ajax/uc029BalanceStatus.php?course_code=' + encodeURIComponent(code),
        { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } }
      );
      if (response.status === 403) {
        status.textContent = 'Connecta amb el Campus per consultar el saldo.';
        return;
      }
      if (!response.ok) throw new Error('BALANCE_NOT_AVAILABLE');
      const data = await response.json();
      const cents = data && data.monetary_available_cents;
      if (!data || data.ok !== true || data.mode !== 'DEV_FIXTURE_ONLY'
          || data.promotional_available_cents !== 0
          || !Number.isSafeInteger(cents) || cents < 0
          || !Number.isInteger(data.eligible_credit_count)) {
        throw new Error('BALANCE_INVALID');
      }
      const amount = formatCents(cents);
      if (amount === null) throw new Error('BALANCE_INVALID');
      button.hidden = true;
      status.textContent = cents > 0
        ? 'Saldo monetari disponible al SIF-DEV: ' + amount +
          '. Encara no és un pagament ni es pot aplicar des d’aquest formulari.'
        : 'No tens saldo monetari disponible per a aquesta prova.';
    } catch (error) {
      status.textContent = 'No s’ha pogut consultar el saldo. La inscripció ordinària continua disponible.';
    }
  }

  async function login(button, section) {
    const code = section.getAttribute('data-course-code') || '';
    const status = section.querySelector('#uc029_balance_result');
    if (!status || !validCourse(code)) return;
    button.disabled = true;
    status.textContent = 'Preparant una connexió segura amb el Campus…';
    try {
      const response = await fetch('/ajax/uc029BalanceStart.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ course_code: code })
      });
      if (!response.ok) throw new Error('LOGIN_NOT_AVAILABLE');
      const body = await response.json();
      if (!body || body.ok !== true || typeof body.login_url !== 'string') {
        throw new Error('LOGIN_INVALID');
      }
      const redirect = new URL(body.login_url);
      if (redirect.protocol !== 'https:' || redirect.username || redirect.password
          || redirect.port || redirect.hash) {
        throw new Error('LOGIN_UNSAFE');
      }
      // Host is the privately configured Moodle host; this is a navigation,
      // not an authorization to claim credit or send payment data to it.
      window.location.assign(redirect.href);
    } catch (error) {
      button.disabled = false;
      status.textContent = 'No s’ha pogut iniciar la connexió amb el Campus. Torna-ho a provar.';
    }
  }

  function scan() {
    document.querySelectorAll('#uc029_real_balance').forEach(function (section) {
      if (section.getAttribute('data-uc029-bound') === '1') return;
      section.setAttribute('data-uc029-bound', '1');
      refresh(section);
    });
  }
  document.addEventListener('click', function (event) {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const button = target.closest('#uc029_balance_connect');
    const section = button && button.closest('#uc029_real_balance');
    if (!section || !button || button.disabled) return;
    event.preventDefault();
    login(button, section);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      scan();
      new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    });
  } else {
    scan();
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
  }
})();
