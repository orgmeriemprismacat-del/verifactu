/* UC-023: read-only WEB->signed SIF commercial-scope observation.
 * Never supplies UUID_OPERATION, IDPAG, actor, fiscal recipient or payment
 * authority from a browser. The source event only populates a draft selector.
 */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.PrismaUc023ScopePreview = api;
})(typeof window !== 'undefined' ? window : null, function () {
    'use strict';
    var url = '/intranet-dev/ajax/alumnes/uc023ScopePreview.php';
    function mount(host, csrf, fetcher, root, document, onScope) {
        if (!host || typeof host.querySelector !== 'function'
            || typeof csrf !== 'string' || !/^[a-f0-9]{64}$/i.test(csrf)
            || typeof fetcher !== 'function' || !root
            || typeof root.addEventListener !== 'function'
            || !document || typeof document.createElement !== 'function') {
            throw new TypeError('No es pot muntar el preflight SIF');
        }
        var idInsc = host.querySelector('[data-uc023-id-insc]');
        var amount = host.querySelector('[data-uc023-amount]');
        var button = host.querySelector('[data-uc023-scope-preview-button]');
        var status = host.querySelector('[data-uc023-scope-preview-status]');
        if (!idInsc || !amount || !button || !status) throw new TypeError('Falten camps SIF');
        var permittedIds = new Set();
        var revision = 0;
        function resetStatus() {
            ++revision;
            if (typeof onScope === 'function') onScope(null);
            status.textContent = 'Encara no hi ha una conciliació SIF validada.';
        }
        function clearSelect() {
            while (idInsc.firstChild) idInsc.removeChild(idInsc.firstChild);
            var blank = document.createElement('option');
            blank.value = '';
            blank.textContent = 'Selecciona una inscripció de la factura SIF...';
            idInsc.appendChild(blank);
            idInsc.value = '';
        }
        function onSifEnrollments(event) {
            resetStatus();
            permittedIds.clear();
            clearSelect();
            var detail = event && event.detail;
            var ids = detail && detail.enrollment_ids;
            if (!detail || typeof detail.invoice_uuid !== 'string'
                || !Array.isArray(ids) || ids.length > 100) {
                status.textContent = 'No es disposa d’inscripcions SIF verificades.';
                return;
            }
            ids.forEach(function (id) {
                if (!Number.isSafeInteger(id) || id <= 0 || permittedIds.has(id)) return;
                permittedIds.add(id);
                var option = document.createElement('option');
                option.value = String(id);
                option.textContent = 'Matrícula ' + String(id);
                idInsc.appendChild(option);
            });
            if (permittedIds.size === 1) {
                idInsc.value = String(permittedIds.values().next().value);
                // Programmatic selection must invalidate any prior bank/fiscal
                // checkbox in the canonical draft form.
                if (typeof idInsc.dispatchEvent === 'function'
                    && typeof root.Event === 'function') {
                    idInsc.dispatchEvent(new root.Event('change'));
                }
            }
            status.textContent = permittedIds.size
                ? 'Tria la matrícula i consulta la cobertura al SIF.'
                : 'La lectura SIF no ofereix cap matrícula per a aquest cobrament.';
        }
        async function inspect() {
            resetStatus();
            var serial = revision;
            var rawId = idInsc.value;
            var amountValue = amount.value.trim();
            if (!/^[1-9][0-9]*$/.test(rawId)
                || !permittedIds.has(Number(rawId))
                || !/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/.test(amountValue)) {
                status.textContent = 'Cal seleccionar una matrícula SIF i un import exacte.';
                return;
            }
            status.textContent = 'Comprovant matrícula i cobertura a WEB/SIF...';
            try {
                var response = await fetcher(url, {
                    method:'POST', credentials:'same-origin', cache:'no-store',
                    headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
                    body:JSON.stringify({action:'PREVIEW_SCOPE',id_insc:rawId,amount:amountValue})
                });
                if (!response || response.status !== 200) {
                    throw new Error('SIF no disponible');
                }
                var data = await response.json();
                if (serial !== revision || idInsc.value !== rawId
                    || amount.value.trim() !== amountValue) return;
                var scope = data && data.scope;
                if (!data || data.ok !== true || data.read_only !== true
                    || data.payment_authorized !== false
                    || data.billing_snapshot_confirmed !== false
                    || data.mutation_performed !== false
                    || !scope || scope.origin !== 'SIF_FROZEN_COMMERCIAL_SCOPE'
                    || scope.inscription_id !== Number(rawId)
                    || scope.payment_authorized !== false
                    || scope.invoice_issuance_authorized !== false
                    || scope.billing_snapshot_confirmed !== false
                    || scope.requires_locked_revalidation !== true
                    || scope.consistent_snapshot !== false) {
                    throw new Error('SIF snapshot incoherent');
                }
                if (typeof onScope === 'function') onScope(Object.freeze({
                    id_insc:Number(rawId), amount:amountValue,
                    invoice_already_issued:scope.invoice_already_issued,
                    observed_only:true
                }));
                status.textContent = scope.invoice_already_issued === true
                    ? 'SIF observa una F1 existent. Cal confirmar de nou sota lock abans de cobrar.'
                    : scope.invoice_already_issued === false
                        ? 'SIF no observa cap F1 conciliada. La primera F1 exigeix confirmació fiscal i emissor propi.'
                        : 'Cobertura ambigua: cal revisió fiscal.';
            } catch (error) {
                if (serial !== revision) return;
                status.textContent = 'No s’ha pogut confirmar el context WEB/SIF; no registris cap cobrament.';
            }
        }
        clearSelect();
        root.addEventListener('prisma:uc023-sif-enrollments', onSifEnrollments);
        idInsc.addEventListener('change', resetStatus);
        ['input','change'].forEach(function (event) {
            amount.addEventListener(event, resetStatus);
        });
        button.addEventListener('click', inspect);
        return Object.freeze({inspect:inspect,onSifEnrollments:onSifEnrollments});
    }
    return Object.freeze({mount:mount});
});
