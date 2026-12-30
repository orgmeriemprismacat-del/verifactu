// UC-088: fiscal confirmation on every fresh PACK/GRUP checkout.
// Preserves the source, payer and scope while editing only the visible fiscal fields. The server
// rechecks the source choice, fiscal data, selection, scope and CSRF.
(function (root) {
    'use strict';
    var doc = root.document;
    if (!doc) return;
    var form = doc.getElementById('recipient-billing-entry-form');
    if (!form) return;
    var choices = Array.prototype.slice.call(
        form.querySelectorAll('input[name="billing_source_choice"]')
    );
    if (!choices.length) return;
    var fieldNames = [
        'name', 'nif', 'address', 'cp', 'city', 'province',
        'country', 'email', 'id_type', 'id_country'
    ];
    function control(field) {
        return form.elements.namedItem('billing_' + field);
    }
    var provinceController=null;
    function snapshot() {
        var values = {};
        fieldNames.forEach(function (field) {
            var input = control(field);
            if (input && typeof input.value === 'string') values[field] = input.value;
        });
        return values;
    }
    function fill(values, automatic) {
        fieldNames.forEach(function (field) {
            var input = control(field);
            if (!input || typeof input.value !== 'string') return;
            input.value = typeof values[field] === 'string' ? values[field] : '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        // A newly selected fiscal recipient owns its own province. Do not
        // carry the auto-generated value of the previous choice into it.
        var region=control('province');
        if(region&&provinceController){
            region.value=typeof values.province==='string'?values.province:'';
            provinceController.reset(automatic||'');
        }
    }
    var custom = null;
    var customAutomatic = '';
    var previous = choices.find(function (choice) { return choice.checked; });
    choices.forEach(function (choice) {
        choice.addEventListener('change', function () {
            if (!choice.checked) return;
            if (previous && previous.value === 'other') {
                custom = snapshot();
                customAutomatic = provinceController ? provinceController.automatic() : '';
            }
            if (choice.value === 'other') {
                // A fresh alternative starts blank; going back restores edits.
                fill(custom || { country: 'ES', id_type: 'NIF' }, customAutomatic);
            } else {
                var proposal = {};
                try {
                    proposal = JSON.parse(choice.getAttribute('data-billing-proposal') || '{}');
                } catch (_) {
                    // An unreadable proposal must not be treated as fiscal consent.
                    proposal = {};
                }
                fill(proposal);
            }
            previous = choice;
        });
    });

    // PACK: SIF deduplicates identical inscription data; GRUP: SIF provides
    // exactly the responsible's fiscal proposal, never participants' records.
    // Preserve a usable native editor without JavaScript.
    var summary = doc.getElementById('recipient-billing-initial-summary');
    var editable = doc.getElementById('recipient-billing-editable-fields');
    var editButton = doc.getElementById('recipient-billing-edit-toggle');
    if (form.getAttribute('data-recipient-summary') === '1' && summary && editable && editButton) {
        var province = control('province');
        var postal = control('cp');
        var country = control('country');
        var provincePreview = doc.getElementById('recipient-billing-summary-province');
        var editMessage = doc.getElementById('recipient-billing-edit-message');
        var amount = form.elements.namedItem('recipient_amount');
        var heroAmount = doc.getElementById('recipient-header-amount');
        function reflectProvince() {
            if (provincePreview && province) {
                provincePreview.textContent = province.value.trim() || 'Pendent de completar';
            }
        }
        if(root.PrismaFiscalProvince&&postal&&country&&province){
            provinceController=(root.PrismaFiscalProvince.bindCheckout||root.PrismaFiscalProvince.bind)(postal,country,province,reflectProvince,
                form.getAttribute('data-province-suggested')||'');
        }else reflectProvince();

        function updateHero() {
            if (heroAmount && amount) heroAmount.textContent = amount.value.trim();
        }
        if (amount) {
            amount.addEventListener('input', updateHero);
            amount.addEventListener('change', updateHero);
        }
        var paymentOptions = doc.getElementById('recipient-payment-options');
        var members = Array.prototype.slice.call(
            form.querySelectorAll('input[name="selected_inscription_ids[]"]')
        );
        members.forEach(function (member) {
            member.addEventListener('change', function () {
                // Restore the selected outstanding balance (integer cents);
                // the buyer can still edit the next partial payment amount.
                var cents = members.filter(function (m) { return m.checked; })
                    .reduce(function (total, m) {
                        var raw = m.getAttribute('data-pending-amount') || '';
                        var match = /^(\d+)\.(\d{2})$/.exec(raw);
                        return match ? total + Number(match[1]) * 100 + Number(match[2]) : total;
                    }, 0);
                if (amount) amount.value = String(Math.floor(cents / 100))
                    + '.' + String(cents % 100).padStart(2, '0');
                updateHero();
            });
        });

        function showEditor(focus) {
            summary.hidden = true;
            editable.hidden = false;
            editButton.hidden = true;
            editButton.setAttribute('aria-expanded', 'true');
            form.noValidate = false;
            if (editMessage) {
                editMessage.textContent = focus
                    ? 'Revisa les dades fiscals abans de continuar.'
                    : '';
                editMessage.hidden = !focus;
            }
            if (focus) {
                var first = control('name');
                if (first) first.focus();
            }
        }
        // If a hidden/collapsed advanced field is invalid, open the disclosure
        // before the browser attempts to focus its control. No security bypass.
        form.addEventListener('invalid', function (event) {
            if (paymentOptions && paymentOptions.contains(event.target)) {
                paymentOptions.open = true;
                showEditor(false);
            }
        }, true);
        // The buyer confirms this suggested fiscal recipient by explicitly
        // submitting the form; never jump from the preview directly to Redsys.
        summary.hidden = false;
        editable.hidden = true;
        editButton.hidden = false;
        editButton.setAttribute('aria-expanded', 'false');
        form.noValidate = true; // allow submit handler to reveal hidden invalid controls
        editButton.addEventListener('click', function () { showEditor(true); });
        form.addEventListener('submit', function (event) {
            var selected = members.some(function (member) { return member.checked; });
            if (!selected) {
                event.preventDefault();
                showEditor(false);
                if (paymentOptions) paymentOptions.open = true;
                if (editMessage) {
                    editMessage.textContent = 'Selecciona almenys una inscripció per continuar.';
                    editMessage.hidden = false;
                }
                if (members[0]) members[0].focus();
                return;
            }
            if (!editable.hidden) return;
            var fiscalSource = choices.some(function (choice) { return choice.checked; });
            var fields = Array.prototype.slice.call(
                form.querySelectorAll('input[required],select[required]')
            );
            var invalid = fields.find(function (field) {
                return (field.type !== 'radio' && field.type !== 'checkbox'
                    && field.value.trim() === '') || !field.checkValidity();
            });
            if (!selected || !fiscalSource || invalid
                || (country && country.value.trim().toUpperCase() === 'ES'
                    && province && province.value.trim() === '')) {
                event.preventDefault();
                showEditor(false);
                if (editMessage) {
                    editMessage.textContent = 'Cal completar i confirmar les dades fiscals abans de continuar.';
                    editMessage.hidden = false;
                }
                if (invalid) {
                    var details = invalid.closest('details');
                    if (details) details.open = true;
                    invalid.focus();
                } else if (!selected && members[0]) {
                    members[0].focus();
                } else if (province && province.value.trim() === '') {
                    province.focus();
                }
                return;
            }
            // All fields remain in their original POST. SIF authenticates,
            // validates and opens the distinct final-review screen.
            form.noValidate = false;
        });
    } else {
        // On a recoverable 422 or when SIF has several fiscal proposals there
        // is no collapsed preview. The editor must still support partial
        // payments, postal hints and accessible errors.
        var splitOptions = doc.getElementById('recipient-payment-options');
        var manualAmount = form.elements.namedItem('recipient_amount');
        var manualHero = doc.getElementById('recipient-header-amount');
        var lines = Array.prototype.slice.call(
            form.querySelectorAll('input[name="selected_inscription_ids[]"]')
        );
        function updateAmount() {
            var cents = lines.filter(function (line) { return line.checked; })
                .reduce(function (total, line) {
                    var match = /^(\d+)\.(\d{2})$/.exec(line.getAttribute('data-pending-amount') || '');
                    return match ? total + Number(match[1]) * 100 + Number(match[2]) : total;
                }, 0);
            if (manualAmount) manualAmount.value = String(Math.floor(cents / 100))
                + '.' + String(cents % 100).padStart(2, '0');
            if (manualHero && manualAmount) manualHero.textContent = manualAmount.value.trim();
        }
        lines.forEach(function (line) { line.addEventListener('change', updateAmount); });
        if (manualAmount && manualHero) {
            manualAmount.addEventListener('input', function () {
                manualHero.textContent = manualAmount.value.trim();
            });
        }
        form.addEventListener('submit', function (event) {
            if (lines.some(function (line) { return line.checked; })) return;
            event.preventDefault();
            if (splitOptions) splitOptions.open = true;
            if (lines[0]) lines[0].focus();
        });
        form.addEventListener('invalid', function (event) {
            var enclosingDetails = event.target.closest('details');
            if (enclosingDetails) enclosingDetails.open = true;
        }, true);
        if(root.PrismaFiscalProvince)provinceController=root.PrismaFiscalProvince.bindDraftForm(form);
    }
})(window);
