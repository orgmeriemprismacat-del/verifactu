/* UC-023 staged form controller: no HTTP, payment writer or fiscal mutation.
 * Call mount(root) only once the authorized Passar pagaments page owns a
 * verified billing-entity reader. This helper NEVER asserts bank funds.
 */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.PrismaUc023PassarPagamentsForm = api;
})(typeof window !== 'undefined' ? window : null, function () {
    'use strict';
    var SOURCES = Object.freeze({
        TPV: Object.freeze({
            label: 'Número de comanda',
            placeholder: 'DS_ORDER de la transacció TPV',
            help: 'Al detall del cobrament del terminal o tauler TPV, busca el número de comanda de l’operació. No és el número de factura.',
            requiresHumanBankCheck: false
        }),
        BBVA: Object.freeze({
            label: 'Referència de la transferència',
            placeholder: 'Referència del moviment al BBVA',
            help: 'Consulta el compte del BBVA, localitza l’ingrés i obre el detall del moviment o justificant. Copia la referència que identifica aquella transferència; no inventis un número de comanda TPV.',
            requiresHumanBankCheck: true
        }),
        CAIXA: Object.freeze({
            label: 'Referència de la transferència',
            placeholder: 'Referència del moviment a Caixa',
            help: 'Consulta el compte de Caixa, localitza l’ingrés i obre el detall del moviment o justificant. Copia la referència que identifica aquella transferència; no introdueixis un número de factura.',
            requiresHumanBankCheck: true
        })
    });
    var MODES = Object.freeze(['ORIGINAL', 'SAVED_ENTITY', 'CUSTOM']);
    function configForOrigin(origin) {
        if (!Object.prototype.hasOwnProperty.call(SOURCES, origin)) {
            throw new TypeError('Origen UC023 no reconegut');
        }
        return SOURCES[origin];
    }
    function modeIsValid(mode) { return MODES.indexOf(mode) !== -1; }
    function mount(host, onEntitySelection) {
        if (!host || typeof host.querySelector !== 'function') {
            throw new TypeError('Cal un contenidor de formulari UC023');
        }
        var q = function (selector) {
            var n = host.querySelector(selector);
            if (!n) throw new TypeError('Manca control UC023 ' + selector);
            return n;
        };
        var idInsc = q('[data-uc023-id-insc]');
        var source = q('[data-uc023-origin]');
        var reference = q('[data-uc023-reference]');
        var amount = q('[data-uc023-amount]');
        var movementDate = q('[data-uc023-movement-date]');
        var referenceLabel = q('[data-uc023-reference-label]');
        var help = q('[data-uc023-help]');
        var helpButton = q('[data-uc023-help-button]');
        var bankReviewGroup = q('[data-uc023-bank-review-group]');
        var bankReview = q('[data-uc023-bank-review]');
        var billingMode = q('[data-uc023-billing-mode]');
        var savedEntityGroup = q('[data-uc023-saved-entity-group]');
        var savedEntity = q('[data-uc023-saved-entity]');
        var customGroup = q('[data-uc023-custom-group]');
        var fiscalProvince = q('[data-uc023-fiscal-province]');
        var fiscalProvinceGroup = q('[data-uc023-fiscal-province-group]');
        var fiscalConfirmation = q('[data-uc023-fiscal-confirmation]');
        var lastSource = source.value;
        // A confirmation belongs to the exact origin/reference or billing
        // snapshot that the operator saw, not to a mutable checkbox alone.
        var acknowledgedReceipt = null;
        var acknowledgedBilling = null;
        var fiscalFields = ['name', 'nif', 'address', 'city', 'province', 'country', 'cp'];
        function receiptIdentity() {
            return JSON.stringify([
                idInsc.value,
                source.value,
                reference.value.trim(),
                amount.value.trim(),
                movementDate.value
            ]);
        }
        function billingIdentity() {
            var identity = [receiptIdentity(), billingMode.value];
            if (billingMode.value === 'SAVED_ENTITY') {
                identity.push(savedEntity.value);
                identity.push(fiscalProvince.value.trim());
            } else if (billingMode.value === 'ORIGINAL') {
                identity.push(fiscalProvince.value.trim());
            } else if (billingMode.value === 'CUSTOM') {
                fiscalFields.forEach(function (field) {
                    var input = host.querySelector('[data-uc023-billing-' + field + ']');
                    identity.push(input ? input.value.trim() : null);
                });
            }
            return JSON.stringify(identity);
        }
        function invalidateReceipt() {
            acknowledgedReceipt = null;
            bankReview.checked = false;
        }
        function invalidateFiscal() {
            acknowledgedBilling = null;
            fiscalConfirmation.checked = false;
        }

        function syncSource() {
            var cfg = configForOrigin(source.value);
            if (lastSource !== source.value) {
                // A stored reference belongs to precisely one receipt source.
                reference.value = '';
                invalidateReceipt();
                invalidateFiscal();
                lastSource = source.value;
            }
            referenceLabel.textContent = cfg.label;
            reference.placeholder = cfg.placeholder;
            help.textContent = cfg.help;
            help.hidden = true;
            helpButton.setAttribute('aria-expanded', 'false');
            bankReviewGroup.hidden = !cfg.requiresHumanBankCheck;
            bankReview.required = cfg.requiresHumanBankCheck;
            if (!cfg.requiresHumanBankCheck) bankReview.checked = false;
        }

        function syncBilling() {
            if (!modeIsValid(billingMode.value)) throw new TypeError('Mode de facturació no vàlid');
            var saved = billingMode.value === 'SAVED_ENTITY';
            var custom = billingMode.value === 'CUSTOM';
            savedEntityGroup.hidden = !saved;
            savedEntity.required = saved;
            customGroup.hidden = !custom;
            fiscalProvinceGroup.hidden = custom;
            fiscalProvince.required = !custom;
            invalidateFiscal();
            // Selecting an entity is ONLY a proposed receiver. The server
            // reloads by ID and the operator confirms the fiscal snapshot.
        }

        idInsc.addEventListener('change', function () {
            invalidateReceipt();
            invalidateFiscal();
        });
        source.addEventListener('change', syncSource);
        ['input', 'change'].forEach(function (event) {
            [reference, amount, movementDate].forEach(function (field) {
                field.addEventListener(event, function () {
                    invalidateReceipt();
                    invalidateFiscal();
                });
            });
        });
        bankReview.addEventListener('change', function () {
            acknowledgedReceipt = bankReview.checked ? receiptIdentity() : null;
        });
        fiscalConfirmation.addEventListener('change', function () {
            acknowledgedBilling = fiscalConfirmation.checked ? billingIdentity() : null;
        });
        fiscalFields.forEach(function (field) {
            var input = host.querySelector('[data-uc023-billing-' + field + ']');
            if (!input) return;
            ['input', 'change'].forEach(function (event) {
                input.addEventListener(event, invalidateFiscal);
            });
        });
        ['input', 'change'].forEach(function (event) {
            fiscalProvince.addEventListener(event, invalidateFiscal);
        });
        billingMode.addEventListener('change', syncBilling);
        savedEntity.addEventListener('change', function () {
            invalidateFiscal();
            if (typeof onEntitySelection === 'function') {
                onEntitySelection(savedEntity.value);
            }
        });
        helpButton.addEventListener('click', function () {
            help.hidden = !help.hidden;
            helpButton.setAttribute('aria-expanded', help.hidden ? 'false' : 'true');
        });
        syncSource();
        syncBilling();

        return Object.freeze({
            readDraft: function () {
                var cfg = configForOrigin(source.value);
                var data = {
                    id_insc: idInsc.value,
                    payment_origin: source.value,
                    payment_reference: reference.value.trim(),
                    amount: amount.value.trim(),
                    movement_date: movementDate.value,
                    bank_review_confirmed: cfg.requiresHumanBankCheck
                        && bankReview.checked && reference.value.trim() !== ''
                        && amount.value.trim() !== '' && movementDate.value !== ''
                        && acknowledgedReceipt !== null
                        && acknowledgedReceipt === receiptIdentity(),
                    billing_mode: billingMode.value
                };
                if (billingMode.value === 'SAVED_ENTITY') {
                    data.billing_entity_id = savedEntity.value;
                    data.billing_province = fiscalProvince.value.trim();
                } else if (billingMode.value === 'ORIGINAL') {
                    data.billing_province = fiscalProvince.value.trim();
                }
                if (billingMode.value === 'CUSTOM') {
                    data.billing_custom = {};
                    fiscalFields.forEach(function (field) {
                            var input = host.querySelector('[data-uc023-billing-' + field + ']');
                            data.billing_custom[field] = input ? input.value.trim() : '';
                        });
                }
                data.fiscal_confirmed_in_ui = fiscalConfirmation.checked
                    && acknowledgedBilling !== null
                    && acknowledgedBilling === billingIdentity();
                // No actor, verified_at, bank MAC, invoice or CHARGE status.
                return data;
            }
        });
    }
    return Object.freeze({configForOrigin: configForOrigin, mount: mount, modeIsValid: modeIsValid});
});
