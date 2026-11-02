/* Contacte: adapt the original PrisMa floating fields and modals.
 * Header, footer, cookies and newsletter remain owned by public-prisma-shell.js.
 * No GET containing personal information and no old enviarConsulta.php call.
 */
(function () {
    'use strict';

    function showModal(id) {
        var modal = document.getElementById(id);
        if (!modal) return;
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
            window.jQuery(modal).modal('show');
            return;
        }
        modal.classList.add('show');
        modal.setAttribute('data-contact-modal-open', 'yes');
        modal.setAttribute('aria-hidden', 'false');
        modal.style.display = 'block';
        modal.querySelector('[data-contact-modal-close]')?.focus();
    }

    function closeModal(modal) {
        if (!modal) return;
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
            window.jQuery(modal).modal('hide');
            return;
        }
        modal.classList.remove('show');
        modal.removeAttribute('data-contact-modal-open');
        modal.setAttribute('aria-hidden', 'true');
        modal.style.display = 'none';
        if (modal.id === 'modalSuccess') resetAfterSuccess();
    }

    function bindFloatingLabels(form) {
        form.querySelectorAll('.field-wrap').forEach(function (wrap) {
            var control = wrap.querySelector('input, textarea');
            var label = wrap.querySelector('label');
            if (!control || !label) return;
            function refresh() {
                label.classList.toggle('active',
                    document.activeElement === control || control.value.trim() !== '');
            }
            control.addEventListener('focus', refresh);
            control.addEventListener('blur', refresh);
            control.addEventListener('input', refresh);
            refresh();
        });
    }

    // The original Contacte form shows a specific inline label on change/blur.
    // Keep its IDs and its red .erroni classes from contacte.min.css.
    var contactFields = [
        {id: 'name', label: 'Nom', errorId: 'nom_erroni'},
        {id: 'email', label: 'Correu electrònic', errorId: 'correu_erroni'},
        {id: 'telf', label: 'Telèfon', errorId: 'telf_erroni'},
        {id: 'message', label: 'Missatge', errorId: 'message_erroni'}
    ];
    var providerWarningShown = false;
    var resetAfterSuccessPending = false;

    function validationReason(id, control) {
        var value = control.value.trim();
        if (!value) {
            return {message: 'Camp obligatori', width: '115px'};
        }
        if (id === 'name') {
            if (/[<>\u0000-\u001f\u007f]/.test(value) || value.length > 120) {
                return {message: 'Caràcters no permesos', width: '160px'};
            }
        } else if (id === 'email') {
            var illegal = ['(', ')', '<', '>', ',', ';', ':', '\\', '"', '[', ']'];
            if (illegal.some(function (char) { return value.includes(char); })) {
                return {message: 'Caràcters no permesos', width: '170px'};
            }
            if (value.length > 190 || !control.checkValidity()
                || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
                return {message: 'Correu electrònic no vàlid', width: '180px'};
            }
            // This warning is present in the historical PrisMa contact form.
            var domain = value.split('@')[1].toLowerCase();
            if ([
                'hotmail.com', 'hotmail.es', 'hotmail.co.uk',
                'outlook.com', 'outlook.es', 'live.com', 'live.es',
                'msn.com', 'yahoo.com', 'yahoo.es', 'yahoo.fr'
            ].includes(domain)) {
                return {
                    message: 'Correu electrònic no vàlid',
                    width: '180px',
                    providerWarning: true
                };
            }
        } else if (id === 'telf') {
            // Original: strip separators, check 9 digits, then check letters.
            // Also accept +34 followed by 9 digits (supported by WEB backend).
            var stripped = value.replace(/[().\-\s]/g, '');
            if (stripped.startsWith('+34')) stripped = stripped.slice(3);
            if (stripped.length !== 9) {
                return {message: 'Llargada incorrecta', width: '130px'};
            }
            if (!/^\d{9}$/.test(stripped)) {
                return {message: 'Caràcters no permesos', width: '160px'};
            }
        } else if (id === 'message' && value.length > 4000) {
            return {message: 'Llargada incorrecta', width: '130px'};
        }
        return null;
    }

    function clearFieldError(form, definition) {
        var control = form.querySelector('#' + definition.id);
        var message = document.getElementById(definition.errorId);
        if (message) {
            message.textContent = '';
            message.classList.remove('erroni', 'text-center', 'text-white');
            message.style.width = '';
        }
        if (control) control.removeAttribute('aria-invalid');
    }

    function showProviderWarning() {
        if (providerWarningShown) return;
        providerWarningShown = true;
        var message = document.getElementById('modalCorreuValidBody');
        if (message) {
            message.textContent = 'Per assegurar-nos que rebràs tota la informació del teu curs sense cap inconvenient, et demanem que no utilitzis un correu dels comptes Yahoo!, Hotmail, Outlook, Live i Msn.';
        }
        showModal('modalCorreuValid');
    }

    function validateField(form, definition, warnProvider) {
        var control = form.querySelector('#' + definition.id);
        if (!control) return null;
        var reason = validationReason(definition.id, control);
        var message = document.getElementById(definition.errorId);
        if (reason) {
            if (message) {
                message.textContent = reason.message;
                message.style.width = reason.width;
                message.classList.add('erroni', 'text-center', 'text-white');
            }
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', definition.errorId);
            if (reason.providerWarning && warnProvider) showProviderWarning();
        } else {
            clearFieldError(form, definition);
        }
        return reason;
    }

    function bindFieldValidations(form) {
        contactFields.forEach(function (definition) {
            var control = form.querySelector('#' + definition.id);
            if (!control) return;
            control.addEventListener('focus', function () {
                clearFieldError(form, definition);
                if (definition.id === 'email') providerWarningShown = false;
            });
            control.addEventListener('change', function () {
                validateField(form, definition, true);
            });
            control.addEventListener('blur', function () {
                validateField(form, definition, true);
            });
        });
    }

    function showErrors(fields) {
        var target = document.getElementById('modalErrorsBody');
        if (!target) return;
        target.replaceChildren();
        var message = document.createElement('p');
        message.textContent = 'Els camps següents són incorrectes:';
        var list = document.createElement('ul');
        list.className = 'errors';
        fields.forEach(function (name) {
            var item = document.createElement('li');
            item.textContent = name;
            list.appendChild(item);
        });
        target.append(message, list);
        showModal('modalErrors');
    }

    function showServerError(message) {
        var body = document.getElementById('modalErrorsBody');
        if (body) {
            body.textContent = message;
        }
        showModal('modalErrors');
    }

    function refreshCsrf(form, result) {
        var field = form.querySelector('input[name="csrf_token"]');
        if (field && result && typeof result.csrf_token === 'string'
            && /^[a-f0-9]{64}$/.test(result.csrf_token)) {
            field.value = result.csrf_token;
        }
    }

    function resetAfterSuccess() {
        if (!resetAfterSuccessPending) return;
        resetAfterSuccessPending = false;
        var form = document.getElementById('contacte-form');
        if (!form) return;
        var csrf = form.querySelector('input[name="csrf_token"]');
        var currentToken = csrf ? csrf.value : '';
        form.reset();
        if (csrf) csrf.value = currentToken;
        form.querySelectorAll('.field-wrap label').forEach(function (label) {
            label.classList.remove('active');
        });
        contactFields.forEach(function (definition) {
            clearFieldError(form, definition);
        });
        providerWarningShown = false;
    }

    function showSuccess(result) {
        var title = document.getElementById('modalSuccessTitle');
        var body = document.getElementById('modalSuccessBody');
        if (title) {
            title.textContent = result.code === 'MOCK_NOT_SENT'
                ? 'Validació de prova' : 'Consulta en proves';
        }
        if (body) {
            body.textContent = result.message || 'La consulta s’ha tramitat.';
        }
        var modal = document.getElementById('modalSuccess');
        if (modal && window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
            window.jQuery(modal).one('hidden.bs.modal', resetAfterSuccess);
        }
        showModal('modalSuccess');
    }

    async function onSubmit(event) {
        // A POST can return JSON and open the original modal without navigation.
        // The PHP controller still supports native POST/Redirect/GET without JS.
        event.preventDefault();
        if (resetAfterSuccessPending) return;
        var form = event.currentTarget;
        var submit = form.querySelector('#form_enviar_dades');
        if (!submit || submit.disabled) return;

        var invalid = [];
        contactFields.forEach(function (definition) {
            if (validateField(form, definition, false)) invalid.push(definition.label);
        });
        if (invalid.length) {
            showErrors(invalid);
            return;
        }

        var csrf = form.querySelector('input[name="csrf_token"]');
        if (!csrf || !/^[a-f0-9]{64}$/.test(csrf.value)) {
            showServerError('La sessió de la consulta ha caducat. Actualitza la pàgina.');
            return;
        }

        // One in-flight request at a time. Preserve native form layout.
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            var response = await fetch(form.action, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                referrerPolicy: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
                },
                body: new URLSearchParams(new FormData(form)).toString()
            });
            var contentType = response.headers.get('content-type') || '';
            if (!contentType.toLowerCase().includes('application/json')) {
                throw new Error('CONTACT_RESPONSE_NOT_JSON');
            }
            var result = await response.json();
            if (!result || typeof result !== 'object') {
                throw new Error('CONTACT_RESPONSE_INVALID');
            }
            if (!response.ok || result.ok !== true) {
                refreshCsrf(form, result);
                showServerError(typeof result.message === 'string' && result.message.length <= 250
                    ? result.message
                    : 'No s’ha pogut tramitar la consulta. Torna-ho a provar.');
                return;
            }

            // The page never navigates; clear the inputs and use the freshly
            // rotated token for a later request (subject to server rate limit).
            // Match the original: keep values visible until the confirmation
            // modal closes. Rotated CSRF survives the later native form.reset().
            refreshCsrf(form, result);
            resetAfterSuccessPending = true;
            showSuccess(result);
        } catch (_) {
            // No fallback to native POST after a network error: that could
            // duplicate an SMTP send whose response was interrupted.
            showServerError('No s’ha pogut confirmar la consulta. Torna-ho a provar més tard.');
        } finally {
            submit.disabled = false;
            form.removeAttribute('aria-busy');
        }
    }

    function start() {
        var form = document.getElementById('contacte-form');
        if (!form) return;
        // The original page uses its own modal for invalid fields. Prevent
        // native browser bubbles from suppressing the submit handler.
        form.noValidate = true;
        bindFloatingLabels(form);
        bindFieldValidations(form);
        form.addEventListener('submit', onSubmit);

        document.querySelectorAll('[data-contact-modal-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                closeModal(button.closest('.modal'));
            });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('.modal[data-contact-modal-open]')
                    .forEach(closeModal);
            }
        });

        var notice = document.getElementById('contacte-result');
        if (notice && notice.dataset.message) {
            var mock = notice.dataset.message.includes('No s’ha enviat cap correu');
            var title = document.getElementById('modalSuccessTitle');
            var body = document.getElementById('modalSuccessBody');
            if (title) title.textContent = mock ? 'Validació de prova' : 'Consulta en proves';
            if (body) body.textContent = notice.dataset.message;
            showModal('modalSuccess');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
