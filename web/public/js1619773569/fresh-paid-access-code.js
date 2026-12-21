/* Shared access-code UI for TALLER/REGAL. The PAY router remains authoritative. */
(function (window) {
    'use strict';
    window.prismaPaidAccessCodeInit = function (root) {
        const panel = root && root.querySelector('.prisma-pay-otp');
        if (!panel) return;
        const codeToken = root.querySelector('#checkout_token') || root.querySelector('#giftToken');
        const requested = panel.querySelector('#prisma-pay-request-code');
        const verifyButton = panel.querySelector('#prisma-pay-verify-code');
        const codeInput = panel.querySelector('#prisma-pay-code');
        const step = panel.querySelector('#prisma-pay-code-step');
        const message = panel.querySelector('#prisma-pay-code-status');
        const state = panel.querySelector('#prisma-pay-otp-verified');
        const payButton = root.querySelector('#form_enviar_dades');
        const historical = panel.dataset.prismaHistoricalAccess === '1';
        if (panel.dataset.prismaOtpInitialized === '1') return;
        if (!codeToken || !requested || !verifyButton || !codeInput || !step
            || !message || !state || (!historical && !payButton)) return;
        panel.dataset.prismaOtpInitialized = '1';
        let working = false;
        function status(text) { message.textContent = text; }
        function locked() {
            state.value = '0';
            if (historical) return;
            payButton.setAttribute('aria-disabled', 'true');
            payButton.setAttribute('tabindex', '-1');
            payButton.dataset.otpLocked = '1';
        }
        function granted(result) {
            if (historical) {
                // A verified recovery result must point to the same canonical PAY
                // route and a fresh opaque view. Never navigate an arbitrary URL.
                const route = window.location.pathname.replace(/\/?$/, '/');
                const redirect = result && result.redirect;
                if (typeof redirect !== 'string' || !redirect.startsWith(route + '?view=')
                    || !/^[a-f0-9]{16}$/.test(redirect.slice((route + '?view=').length))) {
                    status('No podem completar l’accés. Torna a obrir l’enllaç original.');
                    return;
                }
                state.value = '1';
                requested.disabled = true;
                verifyButton.disabled = true;
                status('Accés verificat. Carregant el pagament…');
                window.location.replace(redirect);
                return;
            }
            state.value = '1';
            step.hidden = true;
            requested.hidden = true;
            payButton.setAttribute('aria-disabled', 'false');
            payButton.removeAttribute('tabindex');
            payButton.dataset.otpLocked = '0';
            status('Accés verificat. Ja pots continuar el pagament.');
        }
        function post(url, body) {
            const data = new URLSearchParams();
            data.set('checkout_token', codeToken.value);
            if (body) for (const [name, value] of Object.entries(body)) data.set(name, value);
            return fetch(url, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: data.toString(),
                referrerPolicy: 'no-referrer'
            }).then(function (response) {
                if (!response.ok) throw new Error('code-gate');
                return response.json();
            }).then(function (result) {
                if (!result || result.ok !== true) throw new Error('code-gate');
                return result;
            });
        }
        locked();
        requested.addEventListener('click', function () {
            if (working || state.value === '1') return;
            working = true; requested.disabled = true;
            status('Estem preparant el codi d’accés.');
            post('/sollicitarCodiPagament/').then(function (r) {
                if (r.already_verified === true) { granted(r); return; }
                step.hidden = false;
                status(historical
                    ? 'Si l’accés és vàlid, rebràs el codi al correu autoritzat. Si no arriba, torna a obrir l’enllaç original o contacta amb suport informàtic.'
                    : 'Consulta el correu autoritzat i introdueix el codi.');
                codeInput.focus();
            }).catch(function () {
                status('No s’ha pogut enviar el codi. Torna-ho a provar o contacta amb Secretaria.');
            }).finally(function () {
                working = false;
                if (state.value !== '1') requested.disabled = false;
            });
        });
        verifyButton.addEventListener('click', function () {
            const code = codeInput.value.trim();
            if (!/^[0-9]{6}$/.test(code)) {
                status('Introdueix les sis xifres del codi.');
                return;
            }
            if (working) return;
            working = true; verifyButton.disabled = true;
            status('Estem comprovant el codi.');
            post('/verificarCodiPagament/', { code }).then(function (r) {
                if (r.verified === true) granted(r);
                else status('El codi no s’ha pogut verificar.');
            }).catch(function () {
                status('Codi invàlid, caducat o accés no disponible.');
            }).finally(function () { working = false; verifyButton.disabled = false; });
        });
        codeInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); verifyButton.click(); }
        });
        post('/estatCodiPagament/').then(function (r) {
            if (r.verified === true) granted(r);
        }).catch(function () {});
    };
})(window);
