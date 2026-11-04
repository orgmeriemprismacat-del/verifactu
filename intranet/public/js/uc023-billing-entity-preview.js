/* UC-023 read-only fiscal candidate lookup. Never claims SIF fiscal approval
 * and never posts a payment, invoice, recipient change or human-bank review.
 */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.PrismaUc023BillingEntityPreview = api;
})(typeof window !== 'undefined' ? window : null, function () {
    'use strict';
    var ENDPOINT = '/intranet-dev/ajax/alumnes/uc023BillingEntityPreview.php';

    function mount(host, csrf, fetcher, document) {
        if (!host || typeof host.querySelector !== 'function'
            || typeof csrf !== 'string' || !/^[a-f0-9]{64}$/i.test(csrf)
            || typeof fetcher !== 'function' || !document
            || typeof document.createElement !== 'function') {
            throw new TypeError('Falta autorització o suport de consulta d’entitats');
        }
        var get = function (key) {
            var element = host.querySelector('[data-uc023-' + key + ']');
            if (!element) throw new TypeError('Falta el control fiscal ' + key);
            return element;
        };
        var search = get('entity-search');
        var button = get('entity-search-button');
        var status = get('entity-status');
        var picker = get('saved-entity');
        var preview = get('entity-preview');
        var fields = get('entity-fields');
        var missing = get('entity-missing');
        var fiscal = get('fiscal-confirmation');
        var mode = get('billing-mode');
        var revision = 0;

        function clearChildren(element) {
            while (element.firstChild) element.removeChild(element.firstChild);
        }
        function clearPreview() {
            ++revision;
            clearChildren(fields);
            preview.hidden = true;
            missing.textContent = '';
            fiscal.checked = false;
        }
        async function request(data) {
            var response = await fetcher(ENDPOINT, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify(data)
            });
            if (!response || response.status !== 200) {
                throw new Error('La consulta d’entitats no està disponible');
            }
            var payload = await response.json();
            if (!payload || payload.ok !== true || payload.read_only !== true
                || payload.fiscal_snapshot_confirmed !== false) {
                throw new Error('La resposta fiscal no és una consulta segura');
            }
            return payload;
        }
        function addOption(id, label) {
            var opt = document.createElement('option');
            opt.value = String(id);
            opt.textContent = label;
            picker.appendChild(opt);
        }
        function resetEntities() {
            clearPreview();
            clearChildren(picker);
            addOption('', 'Selecciona una entitat...');
            picker.value = '';
        }
        async function searchEntities() {
            resetEntities();
            var text = search.value.trim();
            if (text.length < 2 || text.length > 80 || /[%_\x00-\x1f\x7f]/.test(text)) {
                status.textContent = 'Escriu entre 2 i 80 caràcters per cercar.';
                return;
            }
            var serial = revision;
            status.textContent = 'Consultant entitats...';
            try {
                var data = await request({action: 'SEARCH', search: text});
                if (serial !== revision || mode.value !== 'SAVED_ENTITY'
                    || search.value.trim() !== text) return;
                if (!Array.isArray(data.entities) || data.entities.length > 25) {
                    throw new Error('Resultat d’entitats inconsistent');
                }
                var ids = new Set();
                data.entities.forEach(function (item) {
                    if (!item || !Number.isSafeInteger(item.id) || item.id <= 0
                        || typeof item.name !== 'string' || !item.name.trim()
                        || ids.has(item.id)) {
                        throw new Error('Identitat d’entitat ambigua');
                    }
                    ids.add(item.id);
                    addOption(item.id, item.name);
                });
                status.textContent = data.entities.length
                    ? 'Selecciona una entitat i consulta les seves dades.'
                    : 'No s’han trobat entitats amb aquest criteri.';
            } catch (error) {
                if (serial !== revision) return;
                resetEntities();
                status.textContent = 'No s’han pogut consultar les entitats.';
            }
        }
        async function selectedEntity(id) {
            clearPreview();
            var serial = revision;
            var entityId = String(id);
            if (mode.value !== 'SAVED_ENTITY' || !/^[1-9][0-9]*$/.test(entityId)) return;
            status.textContent = 'Consultant dades fiscals...';
            try {
                var data = await request({action: 'DETAIL', entity_id: entityId});
                if (serial !== revision || mode.value !== 'SAVED_ENTITY'
                    || picker.value !== entityId) return;
                var proposal = data.proposal;
                if (!proposal || String(proposal.entity_id) !== entityId
                    || proposal.status !== 'READ_ONLY_FISCAL_PROPOSAL'
                    || proposal.sif_snapshot_confirmed !== false
                    || proposal.can_issue_invoice !== false
                    || proposal.read_only !== true || !proposal.billing
                    || !Array.isArray(proposal.missing_fields)) {
                    throw new Error('Proposta fiscal inconsistent');
                }
                var names = {name:'Raó social', nif:'NIF/CIF', address:'Adreça',
                    cp:'CP', city:'Població', province:'Província', country:'País'};
                clearChildren(fields);
                Object.keys(names).forEach(function (key) {
                    var dt = document.createElement('dt');
                    var dd = document.createElement('dd');
                    dt.textContent = names[key];
                    dd.textContent = typeof proposal.billing[key] === 'string'
                        ? proposal.billing[key] : 'Pendent';
                    fields.appendChild(dt);
                    fields.appendChild(dd);
                });
                preview.hidden = false;
                missing.textContent = proposal.missing_fields.length
                    ? 'Cal completar o verificar: ' + proposal.missing_fields.join(', ')
                    : 'Revisió final del receptor fiscal pendent al SIF.';
                status.textContent = 'Proposta carregada, encara no confirmada fiscalment.';
            } catch (error) {
                if (serial !== revision) return;
                clearPreview();
                status.textContent = 'No s’han pogut validar les dades d’aquesta entitat.';
            }
        }

        button.addEventListener('click', searchEntities);
        mode.addEventListener('change', resetEntities);
        picker.addEventListener('change', function () { selectedEntity(picker.value); });
        search.addEventListener('input', resetEntities);

        return Object.freeze({searchEntities: searchEntities, selectedEntity: selectedEntity});
    }
    return Object.freeze({mount: mount});
});
