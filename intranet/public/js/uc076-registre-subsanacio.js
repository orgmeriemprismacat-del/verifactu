(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root && root.document) api.mount(root.document);
}(typeof window === 'object' ? window : null, function () {
    'use strict';
    var ENDPOINT = '/intranet-dev/ajax/alumnes/uc076-registre-subsanacio.php';
    var mounted = typeof WeakMap === 'function' ? new WeakMap() : null;
    function mount(doc, options) {
        options = options || {};
        var main = doc.getElementById('uc076');
        if (!main) return null;
        if (mounted && mounted.has(main)) return mounted.get(main);
        var win = doc.defaultView;
        var fetcher = options.fetch || win.fetch.bind(win);
        var get = function (id) { return doc.getElementById('uc076-' + id); };
        var prepare = get('prepare'), recover = get('recover'), review = get('review');
        var status = get('status'), summary = get('summary'), confirmation = get('confirmed');
        var work = null, busy = false, dirty = false, uncertain = false, needsReload = false;
        var canApprove = main.dataset.canApprove === '1', canExecute = main.dataset.canExecute === '1';
        var controls = Array.from(main.querySelectorAll('input,select,textarea,button'));
        var phaseNames = {PROPOSED: 'Proposta pendent de confirmació', APPROVAL_UNKNOWN: 'Resultat de l’aprovació incert',
            APPROVED_PENDING_EXECUTION: 'Aprovació obtinguda, registre pendent', EXECUTION_UNKNOWN: 'Resultat del registre incert',
            QUEUED: 'Registre creat i en cua', DELIVERED: 'Registre remès', REQUIRES_REVIEW: 'Remissió pendent de revisió', REJECTED: 'Operació rebutjada'};
        function detail(label, value) {
            if (value === undefined || value === null) return;
            var term = doc.createElement('dt'), description = doc.createElement('dd');
            term.textContent = label; description.textContent = String(value);
            summary.append(term, description);
        }
        function buttons() {
            var phase = work && work.state;
            get('approve').hidden = !(canApprove && ['PROPOSED', 'APPROVAL_UNKNOWN'].includes(phase));
            get('execute').hidden = !(canExecute && ['APPROVED_PENDING_EXECUTION', 'EXECUTION_UNKNOWN'].includes(phase));
            get('refresh').hidden = !(canExecute && work && work.classification_event_uuid);
            get('reset').hidden = !work || ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN', 'APPROVED_PENDING_EXECUTION'].includes(phase);
            get('confirm-label').hidden = get('approve').hidden && get('execute').hidden;
            controls.forEach(function (node) { node.disabled = busy; });
            get('approve').disabled = busy || !confirmation.checked;
            get('execute').disabled = busy || !confirmation.checked;
            if (needsReload) controls.forEach(function (node) { node.disabled = true; });
            get('status-reload').disabled = busy;
            get('continuation').disabled = false;
        }
        function render(data) {
            // An error response without a workspace never erases a known operation.
            if (Object.prototype.hasOwnProperty.call(data, 'workspace')) work = data.workspace;
            confirmation.checked = false;
            prepare.hidden = !!work || !canApprove;
            recover.hidden = !!work;
            review.hidden = !work;
            if (Object.prototype.hasOwnProperty.call(data, 'continuation')) {
                get('continuation').value = data.continuation ? JSON.stringify(data.continuation) : '';
            }
            summary.replaceChildren();
            if (work) {
                var business = work.business_summary || work.input;
                detail('Estat de l’operació', phaseNames[work.state] || 'Estat pendent de revisió');
                detail('UUID de factura', work.uuid_factura);
                detail('Número de factura', work.invoice_summary && work.invoice_summary.num_visible);
                detail('Total de la factura', work.invoice_summary && work.invoice_summary.total);
                detail('Motiu fiscal', business && business.reason);
                detail('Modalitat verificada', business && business.subsanation_kind);
                detail('Detall', business && business.detail);
                detail('Base jurídica', work.approval_evidence && work.approval_evidence.legal_basis);
                detail('Fets', work.approval_evidence && work.approval_evidence.business_facts);
                detail('SHA de la proposta', work.proposal_fingerprint);
                detail('Decisió UC-074', work.classification_event_uuid);
                detail('Aprovador registrat', work.approved_by);
                detail('Ordre fiscal', work.result && work.result.fiscal_order);
                detail('Estat de remissió', work.result && work.result.delivery_status);
                detail('Resposta de l’AEAT', work.result && work.result.aeat_status);
                detail('Traça d’execució', work.result && work.result.execution_event_uuid);
                status.textContent = data.error || (work.result
                    ? 'El registre té resultat recuperable a SIF. La remissió i la resposta de l’AEAT es mostren separadament.'
                    : phaseNames[work.state] + '. Conserva el paquet de continuació abans de confirmar.');
                if (main.dataset.selectedUuid && work.uuid_factura !== main.dataset.selectedUuid) {
                    status.textContent += ' Hi ha una operació anterior d’una altra factura. Recupera-la o completa-la; la selecció nova no l’ha substituït.';
                }
            } else status.textContent = data.error || 'Prepara una subsanació o recupera una operació existent.';
            uncertain = !!work && ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN'].includes(work.state);
            buttons();
        }
        async function request(payload) {
            if (busy || (needsReload && payload.action !== 'status')) return;
            busy = true; buttons();
            main.setAttribute('aria-busy', 'true');
            status.textContent = 'Consultant SIF…';
            try {
                var response = await fetcher(ENDPOINT, {method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': main.dataset.csrf},
                    body: JSON.stringify(payload)});
                if (String(response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Invalid response');
                var data = await response.json();
                if (!data || typeof data !== 'object' || Array.isArray(data) || typeof data.ok !== 'boolean') throw new Error('Invalid response');
                if (data.ok && payload.action === 'status' && Object.prototype.hasOwnProperty.call(data, 'workspace')) needsReload = false;
                if (response.ok && data.ok && ['prepare', 'recover', 'reset'].includes(payload.action)) dirty = false;
                render(data);
            } catch (error) {
                // Never automatically repeat a write. Status/recovery uses the saved server workspace.
                if (['approve', 'execute'].includes(payload.action)) uncertain = true;
                needsReload = true;
                status.textContent = 'No s’ha pogut confirmar la resposta. Consulta l’operació desant el paquet de continuació; no preparis una petició nova.';
            } finally {
                busy = false; main.removeAttribute('aria-busy'); buttons();
            }
        }
        prepare.addEventListener('input', function () { dirty = true; });
        recover.addEventListener('input', function () { dirty = true; });
        prepare.addEventListener('submit', function (event) {
            event.preventDefault();
            var payload = {action: 'prepare'};
            ['uuid_factura', 'reason', 'subsanation_kind', 'detail', 'legal_basis', 'business_facts'].forEach(function (key) { payload[key] = prepare.elements.namedItem(key).value; });
            if (main.dataset.selectionId) payload.selection_id = main.dataset.selectionId;
            request(payload);
        });
        recover.addEventListener('submit', function (event) {
            event.preventDefault();
            try { request({action: 'recover', continuation: JSON.parse(recover.elements.namedItem('continuation').value)}); }
            catch (error) { status.textContent = 'El paquet de continuació no és JSON vàlid.'; }
        });
        confirmation.addEventListener('change', buttons);
        ['approve', 'execute'].forEach(function (action) {
            get(action).addEventListener('click', function () {
                if (!work || !confirmation.checked) return;
                request({action: action, operation_id: work.operation_id, confirmed: true});
            });
        });
        get('refresh').addEventListener('click', function () { if (work) request({action: 'refresh', operation_id: work.operation_id}); });
        get('reset').addEventListener('click', function () { request({action: 'reset'}); });
        win.addEventListener('beforeunload', function (event) {
            if (dirty || busy || uncertain) { event.preventDefault(); event.returnValue = ''; }
        });
        var api = {reload: function () { return request({action: 'status'}); }};
        get('status-reload').addEventListener('click', api.reload);
        if (mounted) mounted.set(main, api);
        api.ready = api.reload();
        return api;
    }
    return {mount: mount};
}));
