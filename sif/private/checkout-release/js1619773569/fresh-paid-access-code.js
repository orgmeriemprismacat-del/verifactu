/* Shared access-code UI for TALLER/REGAL and recovered payment invitations. PAY remains authoritative. */
(function (window) {
    'use strict';
    window.prismaPaidAccessCodeInit = function (root, historicalRoute, renderCanonical) {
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
                // Continue in the original payment shell. The server issues a
                // one-use scoped cookie; the opaque selector is only for AJAX.
                const route = historicalRoute;
                const redirect = result && result.redirect;
                if (!['/pagament/', '/pagaments/', '/regal/pagament/'].includes(route)
                    || typeof renderCanonical !== 'function'
                    || typeof redirect !== 'string' || !redirect.startsWith(route + '?view=')
                    || !/^[a-f0-9]{16}$/.test(redirect.slice((route + '?view=').length))) {
                    status('No podem completar l’accés. Torna a obrir l’enllaç original.');
                    return;
                }
                const canonicalView = redirect.slice((route + '?view=').length);
                state.value = '1';
                requested.disabled = true;
                verifyButton.disabled = true;
                status('Accés verificat. Carregant el pagament…');
                // Fragment-origin visits may have an old public selector in
                // the address bar. It has been consumed; never publish the new one.
                if (window.location.pathname.replace(/\/?$/, '/') === route
                    && /^\?view=[a-f0-9]{16}$/.test(window.location.search || '')) {
                    try { window.history.replaceState(null, '', route); } catch (_) {}
                }
                renderCanonical(canonicalView);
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
                referrerPolicy: 'no-referrer',
                ...(typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function' ? {signal: AbortSignal.timeout(20000)} : {})
            }).then(function (response) {
                if (!response.ok) {
                    return response.json().catch(function () { return {}; }).then(function (body) {
                        const error = new Error('code-gate');
                        error.http = response.status;
                        const ref = body && body.reference;
                        error.reference = typeof ref === 'string' && /^[a-f0-9]{16}$/.test(ref) ? ref : '';
                        throw error;
                    });
                }
                return response.json();
            }).then(function (result) {
                if (!result || result.ok !== true) throw new Error('code-gate');
                return result;
            });
        }
        function errorStatus(error, action) {
            if (!historical) return action === 'request'
                ? 'No s’ha pogut enviar el codi. Torna-ho a provar o contacta amb Secretaria.'
                : 'Codi invàlid, caducat o accés no disponible.';
            const reference = error.reference ? ' Referència tècnica: ' + error.reference + '.' : '';
            if (error.http === 422) return 'El codi no és vàlid. Comprova les sis xifres.';
            if (error.http === 429) return 'Ja s’ha demanat un codi recentment. Espera abans de tornar-ho a provar.';
            if (error.http === 403 || error.http === 409) return 'L’accés ha caducat o no està disponible. Torna a obrir l’enllaç original.' + reference;
            return 'No podem enviar o verificar el codi ara mateix. Torna-ho a provar o contacta amb suport informàtic.' + reference;
        }
        locked();
        requested.addEventListener('click', function () {
            if (working || state.value === '1') return;
            working = true; requested.disabled = true;
            status('Estem preparant el codi d’accés.');
            post('/sollicitarCodiPagament/').then(function (r) {
                if (r.already_verified === true) { granted(r); return; }
                step.hidden = false;
                const maskedDestination = typeof r.masked_destination === 'string'
                    && /^[^\s@]{0,3}\*{4}@[^\s@]+$/.test(r.masked_destination)
                    ? r.masked_destination : '';
                status(maskedDestination
                    ? 'Consulta el correu ' + maskedDestination + ' i introdueix el codi.'
                    : historical
                        ? 'Si l’accés és vàlid, rebràs el codi al correu autoritzat. Si no arriba, torna a obrir l’enllaç original o contacta amb suport informàtic.'
                        : 'Consulta el correu autoritzat i introdueix el codi.');
                codeInput.focus();
            }).catch(function (error) {
                // A disconnected browser can lose the response after SMTP
                // accepted the code. Keep the existing challenge usable.
                if (historical) step.hidden = false;
                status(errorStatus(error, 'request') + (historical
                    ? ' Si ja has rebut un codi, el pots introduir.' : ''));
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
            if (working || state.value === '1') return;
            working = true; verifyButton.disabled = true;
            status('Estem comprovant el codi.');
            post('/verificarCodiPagament/', { code }).then(function (r) {
                if (r.verified === true) granted(r);
                else status('El codi no s’ha pogut verificar.');
            }).catch(function (error) {
                status(errorStatus(error, 'verify'));
            }).finally(function () { working = false; if (state.value !== '1') verifyButton.disabled = false; });
        });
        codeInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); verifyButton.click(); }
        });
        // An existing grant can consume the historical view while issuing its
        // canonical successor. Do not send another request concurrently.
        if (historical) { working = true; requested.disabled = true; }
        post('/estatCodiPagament/').then(function (r) {
            if (r.verified === true) granted(r);
        }).catch(function () {}).finally(function () {
            if (historical) {
                working = false;
                if (state.value !== '1') {
                    requested.disabled = false;
                    // Identical UI for every unverified locator: no disclosure
                    // of whether a challenge or authorized contact exists.
                    step.hidden = false;
                    if (!message.textContent) status('Si ja has rebut el codi, introdueix-lo. Si no, sol·licita’n un.');
                }
            }
        });
    };
})(window);
