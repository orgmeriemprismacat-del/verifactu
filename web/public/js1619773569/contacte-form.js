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

    function onSubmit(event) {
        var form = event.currentTarget;
        var disabled = form.querySelector('#form_enviar_dades[disabled]');
        if (disabled) {
            event.preventDefault();
            return;
        }
        var names = [
            ['name', 'Nom'],
            ['email', 'Correu electrònic'],
            ['telf', 'Telèfon'],
            ['message', 'Missatge']
        ];
        var invalid = [];
        names.forEach(function (pair) {
            var control = form.querySelector('#' + pair[0]);
            if (!control) return;
            var value = control.value.trim();
            var bad = value === '' || !control.checkValidity();
            if (pair[0] === 'telf' && !/^\+?[0-9 ()\-.]{7,30}$/.test(value)) {
                bad = true;
            }
            if (bad) invalid.push(pair[1]);
            control.setAttribute('aria-invalid', bad ? 'true' : 'false');
        });
        if (invalid.length) {
            event.preventDefault();
            showErrors(invalid);
            return;
        }
        // Native browser POST only, with CSRF and server-side validation.
        // Do not disable named input fields or serialize a query string.
    }

    function start() {
        var form = document.getElementById('contacte-form');
        if (!form) return;
        // The original page uses its own modal for invalid fields. Prevent
        // native browser bubbles from suppressing the submit handler.
        form.noValidate = true;
        bindFloatingLabels(form);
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
