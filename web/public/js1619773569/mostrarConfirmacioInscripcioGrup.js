(function () {
    'use strict';
    const status = document.getElementById('group-confirmation-status');
    const details = document.getElementById('group-academic');
    if (!status || !details) return;

    const unavailable = function () {
        details.hidden = true;
        status.textContent = 'No s’ha pogut consultar la confirmació. Conserva l’enllaç original i consulta Secretaria abans de repetir la inscripció.';
        status.setAttribute('data-state', 'error');
    };

    // V2 bearer remains in the original gc2 path, accessed only by the
    // endpoint-scoped HttpOnly cookie. Historic ?view remains readable.
    const fromPage = document.body && document.body.getAttribute
        ? document.body.getAttribute('data-group-confirmation-view') : null;
    const fromUrl = new URLSearchParams(window.location.search).getAll('view');
    const view = fromPage || (fromUrl.length === 1 ? fromUrl[0] : null);
    if (typeof view !== 'string' || !/^[a-f0-9]{16}$/.test(view)) {
        unavailable();
        return;
    }

    fetch('/ajax/mostrar_confirmacio_inscripcio_grup.php?view=' + view, {
        method: 'GET', credentials: 'same-origin', cache: 'no-store', referrerPolicy: 'no-referrer'
    }).then(function (response) {
        if (!response.ok) throw new Error('unavailable');
        return response.json();
    }).then(function (result) {
        const academic = result && result.academic;
        if (result.status !== 'confirmed' || !academic
            || typeof academic.course !== 'string' || academic.course.length < 1 || academic.course.length > 250
            || typeof academic.year !== 'string' || !/^[0-9]{4}$/.test(academic.year)
            || typeof academic.edition !== 'string' || academic.edition.length < 1 || academic.edition.length > 50
            || !Number.isSafeInteger(academic.participants) || academic.participants < 1) {
            throw new Error('unavailable');
        }

        // A fresh proof and signed checkout identity are issued only after
        // server-side authorization of this precise enrollment session.
        // A missing session and a technical failure are explicit UI states.
        // Only a disabled fresh-access rollout keeps the historical route.
        const proof = result.fresh_authorization;
        const checkout = result.fresh_checkout;
        const node = id => document.getElementById(id);
        // Original commercial quote is independent of the live payment grant.
        // Never reconstruct a paid/pending balance from this historical price.
        const originalPrice = result.original_group_price;
        const hasOriginalPrice = typeof originalPrice === 'string'
            && /^(?:0|[1-9]\d{0,9})\.\d{2}$/.test(originalPrice);
        if (hasOriginalPrice) {
            const money = new Intl.NumberFormat('ca-ES', {style: 'currency', currency: 'EUR'});
            node('group-original-price-amount').textContent = money.format(Number(originalPrice));
            node('group-original-price').hidden = false;
        }
        const showNotice = function (title, message) {
            node('group-payment-card').hidden = true;
            node('group-payment-summary').hidden = true;
            if (hasOriginalPrice) node('group-original-price').hidden = false;
            node('group-payment-access-title').textContent = title;
            node('group-payment-access-message').textContent = message;
            node('group-payment-access-notice').hidden = false;
        };
        const sessionRequired = function () {
            showNotice('La sessió de pagament ha caducat o ja no està disponible.',
                'La inscripció està registrada correctament. Per pagar, accedeix a l’enllaç de pagament del correu de confirmació de la persona responsable del grup. No cal repetir la inscripció.');
        };
        if (result.fresh_status === 'session_required') {
            sessionRequired();
        } else if (result.fresh_status === 'ready' && checkout != null) {
            const form = document.getElementById('group-payment-form');
            const cents = function (value) {
                if (typeof value !== 'string' || !/^(?:0|[1-9]\d{0,9})\.\d{2}$/.test(value)) {
                    throw new Error('invalid amount');
                }
                const parts = value.split('.');
                return Number(parts[0]) * 100 + Number(parts[1]);
            };
            if (!form || typeof proof !== 'string' || !/^[a-f0-9]{64}$/.test(proof)
                || typeof checkout.idpag !== 'string' || !/^[1-9]\d*$/.test(checkout.idpag)
                || typeof checkout.checkout_token !== 'string'
                || !/^g1\.[1-9]\d*\.[1-9]\d*\.[A-Za-z0-9_-]{43}$/.test(checkout.checkout_token)
                || checkout.checkout_token.split('.')[1] !== checkout.idpag) {
                throw new Error('invalid checkout');
            }
            const total = cents(checkout.total), paid = cents(checkout.paid), pending = cents(checkout.pending);
            if (paid + pending !== total) throw new Error('inconsistent balance');
            const money = new Intl.NumberFormat('ca-ES', {style: 'currency', currency: 'EUR'});
            const percent = total > 0 ? Math.round(paid * 100 / total) : 100;
            node('group-payment-total').textContent = money.format(total / 100);
            node('group-payment-paid').textContent = money.format(paid / 100);
            node('group-payment-pending').textContent = money.format(pending / 100);
            node('group-payment-progress').value = percent;
            node('group-payment-percent-paid').textContent = percent + '% abonat';
            node('group-payment-percent-pending').textContent = (100 - percent) + '% pendent';
            node('group-payment-summary').hidden = false;
            if (hasOriginalPrice) node('group-original-price').hidden = true;
            if (pending === 0) {
                node('group-payment-card').hidden = true;
                node('group-payment-no-balance').hidden = false;
            } else {
                // GRUP currently pays the whole outstanding amount. Do not
                // introduce a partial amount selector absent a supported policy.
                const fields = {
                    idPag: checkout.idpag,
                    group_checkout_token: checkout.checkout_token,
                    fresh_authorization: proof,
                    importPagare: checkout.pending
                };
                Object.keys(fields).forEach(function (name) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = fields[name];
                    form.appendChild(input);
                });
                form.action = '/confirmarFacturacioGrup/';
                form.addEventListener('submit', function (event) {
                    if (form.dataset.submitting === '1') { event.preventDefault(); return; }
                    const now = Math.floor(Date.now() / 1000);
                    if (Number.isSafeInteger(checkout.session_expires_at) && checkout.session_expires_at <= now) {
                        event.preventDefault();
                        sessionRequired();
                        return;
                    }
                    // Renew the short-lived signed form on the original receipt.
                    // Do not renew the fresh session's absolute expiry.
                    if (Number(checkout.checkout_token.split('.')[2]) <= now + 10) {
                        event.preventDefault();
                        window.location.reload();
                        return;
                    }
                    form.dataset.submitting = '1';
                    const button = form.querySelector('button[type="submit"]');
                    if (button) button.disabled = true;
                });
                window.addEventListener('pageshow', function (event) {
                    if (!event.persisted) return;
                    // Reopen the confirmation to reissue current balance and
                    // a short-lived signed handoff, rather than replay old data.
                    window.location.reload();
                });
            }
        } else if (result.fresh_status !== 'disabled') {
            showNotice('No hem pogut preparar el pagament en aquest moment.',
                'La inscripció està registrada correctament. Recarrega aquesta pàgina per tornar-ho a provar o consulta l’enllaç de pagament del correu. No cal repetir la inscripció.');
        }

        // The same brief receipt as PACK, without showing academic/person data.
        // Authorization remains in the server's signed-journal and OTP checks.
        details.hidden = false;
        status.textContent = 'La teva sol·licitud ha estat enviada correctament.';
        status.setAttribute('data-state', 'success');
    }).catch(unavailable);
})();
