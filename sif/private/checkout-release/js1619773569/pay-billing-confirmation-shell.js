/* PAY UC-014: fiscal form controls and optional PrisMa header/footer.
 * Postal suggestions stay local; never transmit billing fields, checkout
 * tokens, cookies, payment intents or fiscal state to another endpoint.
 */
(function () {
    'use strict';

    // Fiscal fields and final-review controls must work even when the
    // optional shared PrisMa header/footer cannot load or SIF_ENV is test.
    // Initialize them BEFORE the independent marketing shell gate.
    function initializeFiscalControls() {
    // The original signed checkout URL is not available on a privacy-safe
    // POST page. History is a best-effort return to the actual prior screen,
    // never a fabricated or unsecured payment link.
    var returnButton = document.getElementById('billing-back-to-previous');
    if (returnButton && window.history.length > 1) {
        returnButton.hidden = false;
        returnButton.addEventListener('click', function () { window.history.back(); });
    }

    // Display a readable fiscal summary instead of disabled form fields.
    // If script fails or is disabled, the native server-validated form stays
    // visible and usable. Hidden fields are never copied to URLs or storage.
    var editForm = document.getElementById('billing-edit-form');
    if (editForm) {
        var summary = editForm.querySelector('#billing-initial-summary');
        var fields = editForm.querySelector('#billing-editable-fields');
        var toggle = editForm.querySelector('#billing-edit-toggle');
        var message = editForm.querySelector('#billing-edit-message');
        var errorBox = editForm.querySelector('#billing-client-error');
        var submitButton = editForm.querySelector('.billing-actions button[type="submit"]');
        var namedFields = {
            'bill-name': ['el nom o la raó social', 2],
            'bill-nif': ['el NIF o document fiscal', 1],
            'bill-email': ['el correu de facturació', 3],
            'bill-address': ["l'adreça fiscal", 3],
            'bill-cp': ['el codi postal', 2],
            'bill-city': ['la població', 2],
            'bill-country': ['el país', 2]
        };

        function get(id) { return editForm.querySelector('#' + id); }
        function value(id) {
            var field = get(id);
            return field ? field.value.trim() : '';
        }

        // Postal prefix is an editable ES province proposal, not a verification
        // of the fiscal address or municipality. The existing server review wins.
        var spanishProvincePrefix = {
            '01':'Àlaba','02':'Albacete','03':'Alacant','04':'Almeria',
            '05':'Àvila','06':'Badajoz','07':'Illes Balears','08':'Barcelona',
            '09':'Burgos','10':'Càceres','11':'Cadis','12':'Castelló',
            '13':'Ciudad Real','14':'Còrdova','15':'La Corunya','16':'Conca',
            '17':'Girona','18':'Granada','19':'Guadalajara','20':'Guipúscoa',
            '21':'Huelva','22':'Osca','23':'Jaén','24':'Lleó',
            '25':'Lleida','26':'La Rioja','27':'Lugo','28':'Madrid',
            '29':'Màlaga','30':'Múrcia','31':'Navarra','32':'Ourense',
            '33':'Astúries','34':'Palència','35':'Las Palmas',
            '36':'Pontevedra','37':'Salamanca','38':'Santa Cruz de Tenerife',
            '39':'Cantàbria','40':'Segòvia','41':'Sevilla','42':'Sòria',
            '43':'Tarragona','44':'Terol','45':'Toledo','46':'València',
            '47':'Valladolid','48':'Biscaia','49':'Zamora','50':'Saragossa',
            '51':'Ceuta','52':'Melilla'
        };
        var postalInput = get('bill-cp');
        var countryInput = get('bill-country');
        var provinceInput = get('bill-province');
        var provinceSummary = editForm.querySelector('#billing-summary-province');
        var provinceWarning = editForm.querySelector('[data-billing-province-warning]');
        var lastAutomaticProvince = '';

        function reflectProvince() {
            var current = provinceInput ? provinceInput.value.trim() : '';
            if (provinceSummary) provinceSummary.textContent = current || 'Pendent de completar';
            if (provinceWarning) {
                provinceWarning.hidden = current !== '' || value('bill-country').toUpperCase() !== 'ES';
                var notice = editForm.querySelector('.billing-prefill-warning');
                if (notice) {
                    var warnings = notice.querySelectorAll('li');
                    notice.hidden = !Array.prototype.some.call(warnings, function (item) {
                        return !item.hidden;
                    });
                }
            }
        }

        function suggestProvinceFromPostalCode() {
            if (!provinceInput) return;
            var postal = value('bill-cp');
            var suggestion = value('bill-country').toUpperCase() === 'ES' && /^\d{5}$/.test(postal)
                ? (spanishProvincePrefix[postal.slice(0, 2)] || '') : '';
            var current = provinceInput.value.trim();
            // An existing or manually corrected province must not be overwritten.
            if (current === '' || (lastAutomaticProvince !== '' && current === lastAutomaticProvince)) {
                provinceInput.value = suggestion;
                lastAutomaticProvince = suggestion;
                if (suggestion) provinceInput.removeAttribute('aria-invalid');
            } else {
                lastAutomaticProvince = '';
            }
            reflectProvince();
        }

        if (postalInput) {
            postalInput.addEventListener('input', suggestProvinceFromPostalCode);
            postalInput.addEventListener('change', suggestProvinceFromPostalCode);
        }
        if (countryInput) {
            countryInput.addEventListener('input', suggestProvinceFromPostalCode);
            countryInput.addEventListener('change', suggestProvinceFromPostalCode);
        }
        if (provinceInput) {
            provinceInput.addEventListener('input', function () {
                lastAutomaticProvince = '';
                reflectProvince();
            });
        }
        suggestProvinceFromPostalCode();

        function firstProblem() {
            var ids = Object.keys(namedFields);
            for (var i = 0; i < ids.length; i++) {
                var entry = namedFields[ids[i]];
                var val = value(ids[i]);
                if (Array.from(val).length < entry[1]) {
                    return {id: ids[i], message: 'Cal completar ' + entry[0]
                        + ' (mínim ' + entry[1] + ' caràcters).'};
                }
            }
            if (value('bill-country').toUpperCase() === 'ES'
                && value('bill-province') === '') {
                return {id: 'bill-province',
                    message: 'Cal completar la província del domicili fiscal.'};
            }
            var email = get('bill-email');
            if (email && !email.checkValidity()) {
                return {id: 'bill-email', message: 'Revisa el correu de facturació.'};
            }
            var documentType = value('bill-id-type');
            if (value('bill-country').toUpperCase() !== 'ES' && documentType === '') {
                return {id: 'bill-id-type', message: 'Selecciona el tipus de document fiscal.'};
            }
            if (documentType !== '' && documentType !== 'NIF' && value('bill-id-country') === '') {
                return {id: 'bill-id-country', message: 'Indica el país emissor del document fiscal.'};
            }
            return null;
        }
        function revealEditor(shouldFocus) {
            if (summary) summary.hidden = true;
            if (fields) {
                fields.hidden = false;
                fields.inert = false;
            }
            if (toggle) {
                toggle.hidden = true;
                toggle.setAttribute('aria-expanded', 'true');
            }
            editForm.classList.remove('billing-readonly');
            editForm.classList.add('billing-editing');
            if (message) {
                message.hidden = false;
                message.textContent = 'Pots corregir les dades fiscals abans de revisar-les.';
            }
            if (shouldFocus) {
                var first = get('bill-name');
                if (first) first.focus();
            }
        }
        function showProblem(problem) {
            revealEditor(false);
            if (errorBox) {
                errorBox.hidden = false;
                errorBox.textContent = problem.message;
            }
            var control = get(problem.id);
            if (problem.id === 'bill-id-type' || problem.id === 'bill-id-country') {
                var details = get('billing-document-details');
                if (details) details.open = true;
            }
            if (control) {
                control.setAttribute('aria-invalid', 'true');
                control.focus();
            }
        }
        if (editForm.getAttribute('data-billing-input-error') === '1') {
            revealEditor(false);
            var invalidFromServer = editForm.getAttribute('data-billing-error-field') || '';
            var targetFromServer = get('bill-' + invalidFromServer);
            if (targetFromServer) {
                if (invalidFromServer === 'id_type' || invalidFromServer === 'id_country') {
                    var documentDetails = get('billing-document-details');
                    if (documentDetails) documentDetails.open = true;
                }
                targetFromServer.setAttribute('aria-invalid', 'true');
                targetFromServer.focus();
            }
        } else if (summary && fields) {
            summary.hidden = false;
            fields.hidden = true;
            fields.inert = true;
            editForm.classList.add('billing-readonly');
            if (toggle) {
                toggle.hidden = false;
                toggle.setAttribute('aria-expanded', 'false');
                toggle.addEventListener('click', function () {
                    revealEditor(true);
                });
            }
        }
        if (fields) {
            fields.addEventListener('input', function (event) {
                if (event.target && event.target.removeAttribute) {
                    event.target.removeAttribute('aria-invalid');
                }
                if (errorBox) errorBox.hidden = true;
            });
        }
        // Native required/email validity also operates when the summary is
        // showing. Reveal the actual form before the browser focuses it.
        editForm.addEventListener('invalid', function () {
            revealEditor(false);
        }, true);
        function preventInvalidSubmit(event) {
            var issue = firstProblem();
            if (!issue) return;
            event.preventDefault();
            showProblem(issue);
        }
        if (submitButton) submitButton.addEventListener('click', preventInvalidSubmit);
        editForm.addEventListener('submit', preventInvalidSubmit);
        // Public, non-sensitive readiness marker for browser troubleshooting.
        editForm.dataset.billingUiReady = '1';
    }

    // Prevent a rapid second click on the final review. Never disable the
    // submitter before native form serialization, or its action is omitted.
    var reviewForm = document.getElementById('billing-final-review-form');
    if (reviewForm) {
        reviewForm.addEventListener('submit', function (event) {
            var button = event.submitter;
            if (!button || button.name !== 'billing_final_action') return;
            if (reviewForm.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            reviewForm.dataset.submitting = '1';
            button.setAttribute('aria-disabled', 'true');
            button.style.pointerEvents = 'none';
        });
    }

    }
    initializeFiscalControls();

    var header = document.getElementById('prisma-checkout-header');
    var footer = document.getElementById('prisma-checkout-footer');
    if (!header || !footer || document.body.dataset.prismaShell !== 'enabled') return;

    var fallbackLogoLink = header.querySelector('.billing-fallback-header a');
    var webHost = fallbackLogoLink ? new URL(fallbackLogoLink.href).hostname : '';
    var blocked = 'script,style,iframe,form,object,embed,link,meta,base,svg,math,template,video,audio';

    function sanitize(fragment) {
        // Legacy header has a campus login form and footer a newsletter form.
        // PAY's fiscal confirmation must not expose unrelated POST surfaces.
        fragment.querySelectorAll('#modalLoginForm,#modalError,#modalOK,#cntCookies,.form-footer').forEach(function (node) {
            node.remove();
        });
        fragment.querySelectorAll(blocked).forEach(function (node) {
            node.remove();
        });
        fragment.querySelectorAll('*').forEach(function (node) {
            Array.from(node.attributes).forEach(function (attribute) {
                var name = attribute.name.toLowerCase();
                if (name.slice(0, 2) === 'on' || name === 'srcdoc' || name === 'formaction') {
                    node.removeAttribute(attribute.name);
                    return;
                }
                if (name !== 'href' && name !== 'src' && name !== 'srcset') return;
                if (name === 'srcset') {
                    node.removeAttribute(attribute.name);
                    return;
                }
                var value = attribute.value.trim();
                if (name === 'href' && value.charAt(0) === '#') return;
                var url;
                try { url = new URL(value, location.origin); }
                catch (_) { node.removeAttribute(attribute.name); return; }
                var isContact = name === 'href' && (url.protocol === 'mailto:' || url.protocol === 'tel:');
                if (url.protocol !== 'https:' && !isContact) {
                    node.removeAttribute(attribute.name);
                    return;
                }
                // Only the paired WEB host and PAY may supply imagery.
                if (name === 'src' && url.hostname !== location.hostname && url.hostname !== webHost) {
                    node.remove();
                }
            });
            if (node.tagName === 'A' && node.getAttribute('target') === '_blank') {
                node.setAttribute('rel', 'noopener noreferrer');
            }
        });
        return fragment;
    }

    async function loadFragment(path, rootSelector) {
        var response = await fetch(path, {
            method: 'GET',
            mode: 'same-origin',
            credentials: 'omit',
            cache: 'no-store',
            redirect: 'error',
            headers: { 'Accept': 'text/html' }
        });
        if (!response.ok) throw new Error('PRISMA_SHELL_HTTP_UNAVAILABLE');
        var html = await response.text();
        if (html.length > 80000) throw new Error('PRISMA_SHELL_RESPONSE_TOO_LARGE');
        var template = document.createElement('template');
        template.innerHTML = html;
        sanitize(template.content);
        var element = template.content.querySelector(rootSelector);
        if (!element) throw new Error('PRISMA_SHELL_FRAGMENT_INVALID');
        return { element: element, template: template };
    }

    async function loadHeader() {
        try {
            var fragment = await loadFragment('/ajax/mostrar_header_2.php', '.prisma-header');
            var topMenu = fragment.template.content.querySelector('.top-menu');
            var nav = fragment.element.querySelector('#navBarPrisma');
            if (!nav) throw new Error('PRISMA_SHELL_NAV_INVALID');
            if (topMenu) header.replaceChildren(topMenu, fragment.element);
            else header.replaceChildren(fragment.element);
            header.setAttribute('data-shell-status', 'loaded');
            closeNavigation();
        } catch (_) {
            // Keep the accessible PrisMa-branded HTML fallback.
            header.setAttribute('data-shell-status', 'fallback');
        }
    }

    function closeNavigation() {
        var menu = header.querySelector('.navbarPrisma');
        var closer = header.querySelector('.closebtn');
        var opener = header.querySelector('.navbar-toggle');
        if (menu) menu.style.width = '0';
        if (closer) closer.style.display = 'none';
        if (opener) opener.setAttribute('aria-expanded', 'false');
        document.body.style.overflowY = '';
    }

    function openNavigation() {
        var menu = header.querySelector('.navbarPrisma');
        var closer = header.querySelector('.closebtn');
        var opener = header.querySelector('.navbar-toggle');
        if (menu) menu.style.width = '270px';
        if (closer) closer.style.display = 'block';
        if (opener) opener.setAttribute('aria-expanded', 'true');
        document.body.style.overflowY = 'hidden';
    }

    function syncFooterPanels() {
        var mobile = window.matchMedia('(max-width:600px)').matches;
        footer.querySelectorAll('.accordion-footer').forEach(function (button) {
            var panel = button.nextElementSibling;
            if (!panel || !panel.classList.contains('panel')) return;
            if (mobile) {
                if (button.dataset.lastSize !== 'mobile') {
                    panel.hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                }
            } else {
                panel.hidden = false;
                button.setAttribute('aria-expanded', 'true');
            }
            button.dataset.lastSize = mobile ? 'mobile' : 'desktop';
        });
    }

    async function loadFooter() {
        try {
            var fragment = await loadFragment('/ajax/mostrar_footer_2.php', '.prisma-footer-content');
            footer.replaceChildren(fragment.element);
            footer.setAttribute('data-shell-status', 'loaded');
            syncFooterPanels();
        } catch (_) {
            // The page must still show its legal/privacy links if WEB DB fails.
            footer.setAttribute('data-shell-status', 'fallback');
        }
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var node = event.target;
        var toggle = node.closest('.navbar-toggle');
        var close = node.closest('.closebtn');
        if (toggle && header.contains(toggle)) {
            event.preventDefault();
            openNavigation();
            return;
        }
        if (close && header.contains(close)) {
            event.preventDefault();
            closeNavigation();
            return;
        }
        var accordion = node.closest('.prisma-footer .accordion-footer');
        if (accordion && footer.contains(accordion) && window.matchMedia('(max-width:600px)').matches) {
            event.preventDefault();
            var panel = accordion.nextElementSibling;
            if (!panel || !panel.classList.contains('panel')) return;
            panel.hidden = !panel.hidden;
            accordion.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
            accordion.classList.toggle('active', !panel.hidden);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeNavigation();
    });
    window.addEventListener('resize', syncFooterPanels);

    // The footer/header GETs only enhance presentation. Billing and bank
    // submissions remain native POSTs authorised by the server.
    loadHeader();
    loadFooter();
}());
