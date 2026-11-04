(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root && root.document) {
        root.InvoiceTreatmentReview = api;
        if (root.document.readyState === 'loading') {
            root.document.addEventListener('DOMContentLoaded', function () { api.mount(root.document); });
        } else api.mount(root.document);
    }
}(typeof window === 'object' ? window : null, function () {
    'use strict';

    var ENDPOINT = '/intranet-dev/ajax/alumnes/sifTractamentFactura.php';
    var DOCUMENT_ENDPOINT = '/intranet-dev/ajax/alumnes/sifDocument.php';
    var MAX_DOCUMENT_BYTES = 20971520;
    var UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
    var mounted = typeof WeakMap === 'function' ? new WeakMap() : null;

    function normalizeUuid(value) {
        if (typeof value !== 'string') return null;
        var normalized = value.trim().toLowerCase();
        return UUID.test(normalized) ? normalized : null;
    }

    function normalizeNumber(value) {
        if (typeof value !== 'string' || /[\u0000-\u001f\u007f-\u009f]/.test(value)) return null;
        // Match PHP/SIF trim + strtoupper: controls are rejected above, so only
        // ordinary edge spaces may be trimmed and only ASCII series letters folded.
        var normalized = value.replace(/^ +| +$/g, '').replace(/[a-z]/g, function (character) { return character.toUpperCase(); });
        // URI encoding rejects malformed lone surrogates instead of silently replacing them.
        try { encodeURIComponent(normalized); } catch (error) { return null; }
        return normalized !== '' && Array.from(normalized).length <= 40 ? normalized : null;
    }

    function errorMessage(status) {
        if (status === 401) return 'La sessió ha caducat. Torna a iniciar sessió.';
        if (status === 403) return 'No tens autorització per consultar aquesta factura.';
        if (status === 404) return 'No s’ha trobat cap factura autoritzada que coincideixi amb la cerca.';
        if (status === 409) return 'La cerca és ambigua o les dades de la factura han canviat. Cal revisar-les.';
        if (status === 422) return 'L’identificador de factura no és vàlid.';
        return 'La consulta no està disponible. Torna-ho a provar més endavant.';
    }

    function mount(doc, options) {
        options = options || {};
        var form = doc.getElementById('treatment-search');
        var input = doc.getElementById('treatment-uuid');
        var criterion = doc.getElementById('treatment-criterion');
        var identifierLabel = doc.getElementById('treatment-identifier-label');
        var result = doc.getElementById('treatment-result');
        var status = doc.getElementById('treatment-status');
        if (!form || !input || !result || !status) return null;
        if (mounted && mounted.has(form)) return mounted.get(form);
        var win = doc.defaultView;
        var fetcher = options.fetch || win.fetch.bind(win);
        var confirmDiscard = options.confirm || win.confirm.bind(win);
        var generation = 0;
        var pending = null;
        var documentPending = null;
        var documentGeneration = 0;
        var dirty = false;
        var dirtySources = {};
        var currentUuid = null;
        var subsanationEntry = null;
        var facts = null;
        var operation = null;
        var fiscalCaseController = null;
        var activeRectificationController = null;
        var mode = criterion ? validMode(criterion.value) : 'uuid_factura';
        var lookupButton = form.querySelector('button[type="submit"]') || form.querySelector('button');
        var clearButton = doc.getElementById('treatment-clear');
        if (!clearButton) {
            clearButton = element('button', 'Neteja la consulta', 'treatment-secondary');
            clearButton.id = 'treatment-clear';
            clearButton.type = 'button';
            form.appendChild(clearButton);
        }

        function element(tag, text, className) {
            var node = doc.createElement(tag);
            if (text !== undefined && text !== null) node.textContent = String(text);
            if (className) node.className = className;
            return node;
        }

        function setStatus(message, state) {
            status.textContent = message;
            status.dataset.state = state;
        }

        function canLeaveWork() {
            return (!fiscalCaseController || fiscalCaseController.canLeave())
                && (!activeRectificationController || activeRectificationController.canLeave());
        }

        function beforeUnload(event) {
            if (!dirty && canLeaveWork()) return;
            event.preventDefault();
            event.returnValue = '';
        }

        function setDirty(value, source) {
            dirtySources[source || 'local'] = value === true;
            dirty = Object.keys(dirtySources).some(function (key) { return dirtySources[key]; });
        }

        // Draft changes and an uncertain execution are independent navigation guards.
        win.addEventListener('beforeunload', beforeUnload);
        doc.addEventListener('invoice-treatment-draft-state', function (event) {
            if (event.detail && typeof event.detail.dirty === 'boolean') setDirty(event.detail.dirty, 'uc074');
        });

        function stopDocumentDownload() {
            documentGeneration++;
            if (documentPending) documentPending.abort();
            documentPending = null;
        }

        function resetResult() {
            if (subsanationEntry) subsanationEntry.destroy();
            subsanationEntry = null;
            stopDocumentDownload();
            doc.dispatchEvent(new win.CustomEvent('invoice-treatment-cleared'));
            activeRectificationController = null;
            fiscalCaseController = null;
            result.replaceChildren();
            dirtySources = {}; setDirty(false);
            currentUuid = null;
            facts = operation = null;
        }

        function stopPending() {
            generation++;
            stopDocumentDownload();
            if (pending) pending.abort();
            pending = null;
            form.removeAttribute('aria-busy');
            if (lookupButton) lookupButton.disabled = false;
        }

        function mayDiscard() {
            if (!canLeaveWork()) {
                setStatus('Cal recuperar el resultat del mateix cas abans de canviar de circuit.', 'error');
                return false;
            }
            return !dirty || confirmDiscard('Descartes els fets que has escrit? Encara no s’han desat ni enviat.');
        }

        function validMode(value) {
            return value === 'num_visible' || value === 'uuid_factura' ? value : null;
        }

        function presentMode() {
            if (mode) input.name = mode;
            else input.removeAttribute('name');
            // HTML counts UTF-16 units; validation below counts Unicode characters.
            input.maxLength = mode === 'uuid_factura' ? 36 : 80;
            if (identifierLabel) identifierLabel.textContent = mode === 'num_visible'
                ? 'Número de factura' : (mode === 'uuid_factura' ? 'UUID de factura' : 'Identificador de factura');
        }

        presentMode();
        if (criterion) criterion.addEventListener('change', function () {
            var nextMode = validMode(criterion.value);
            if (nextMode === mode) return;
            if (!mayDiscard()) {
                criterion.value = mode || '';
                presentMode();
                return;
            }
            stopPending();
            resetResult();
            mode = nextMode;
            presentMode();
            input.value = '';
            setStatus(mode ? 'Criteri de cerca canviat. Introdueix la factura que vols consultar.' : errorMessage(422), mode ? 'idle' : 'error');
            input.focus();
        });

        function detail(list, label, value) {
            list.appendChild(element('dt', label));
            list.appendChild(element('dd', value === undefined || value === null || value === '' ? 'No informat' : value));
        }

        function contextSection(id, title, explanation, collection, columns) {
            var section = element('section', null, 'treatment-context');
            section.id = id;
            var heading = element('h3', title);
            heading.id = id + '-title';
            section.setAttribute('aria-labelledby', heading.id);
            section.append(heading, element('p', explanation));
            var rows = collection && collection.availability === 'ROWS_EXPOSED'
                && Array.isArray(collection.rows) && collection.rows.length > 0
                && collection.rows.every(function (row) { return row && typeof row === 'object' && !Array.isArray(row); })
                ? collection.rows : null;
            if (!rows) {
                var empty = collection && collection.availability === 'EMPTY_PROJECTION'
                    && Array.isArray(collection.rows) && collection.rows.length === 0;
                section.appendChild(element('p', empty
                    ? 'La resposta de consulta no exposa files d’aquest apartat; això no acredita inexistència de relacions o moviments.'
                    : 'Dades no disponibles en aquesta resposta. No se’n poden deduir relacions, imports o efectes.', 'treatment-notice'));
                return section;
            }
            var wrapper = element('div', null, 'treatment-table-scroll');
            wrapper.tabIndex = 0;
            wrapper.setAttribute('role', 'region');
            wrapper.setAttribute('aria-labelledby', heading.id);
            var table = element('table', null, 'treatment-context-table');
            table.appendChild(element('caption', title + ' exposats per la consulta autoritzada'));
            var headers = element('tr');
            columns.forEach(function (column) {
                var th = element('th', column.label);
                th.scope = 'col';
                headers.appendChild(th);
            });
            var head = element('thead');
            head.appendChild(headers);
            var body = element('tbody');
            rows.forEach(function (row) {
                var tr = element('tr');
                columns.forEach(function (column) {
                    var value = column.value ? column.value(row) : row[column.key];
                    tr.appendChild(element('td', typeof value === 'string'
                        ? (String(value) === '' ? 'No informat' : String(value)) : 'No informat'));
                });
                body.appendChild(tr);
            });
            table.append(head, body);
            wrapper.appendChild(table);
            section.appendChild(wrapper);
            return section;
        }

        function openFamilyInvoice(uuid) {
            if (normalizeUuid(uuid) !== uuid || uuid === currentUuid || !mayDiscard()) return;
            // An existing family edge is navigation data, never an authorization.
            // The same fixed read endpoint must authorize this UUID independently.
            mode = 'uuid_factura';
            if (criterion) criterion.value = mode;
            presentMode();
            return requestInvoice(mode, uuid);
        }

        function familySection(collection) {
            var section = element('section', null, 'treatment-context');
            section.id = 'treatment-fiscal-family';
            var heading = element('h3', 'Factures originals i rectificatives vinculades');
            heading.id = section.id + '-title';
            section.setAttribute('aria-labelledby', heading.id);
            section.append(heading, element('p', 'Relacions registrades de la família de factures. Obrir-ne una torna a comprovar-ne l’accés; la relació no autoritza a rectificar-la ni a retornar diners.'));
            var rows = collection && collection.availability === 'ROWS_EXPOSED'
                && Array.isArray(collection.rows) && collection.rows.length > 0
                && collection.rows.every(function (row) {
                    return row && typeof row === 'object' && !Array.isArray(row)
                        && typeof row.original_uuid === 'string' && normalizeUuid(row.original_uuid) === row.original_uuid
                        && typeof row.rectification_uuid === 'string' && normalizeUuid(row.rectification_uuid) === row.rectification_uuid
                        && row.original_uuid !== row.rectification_uuid;
                }) ? collection.rows : null;
            if (!rows) {
                var empty = collection && collection.availability === 'EMPTY_PROJECTION'
                    && Array.isArray(collection.rows) && collection.rows.length === 0;
                section.appendChild(element('p', empty
                    ? 'La resposta de consulta no exposa relacions entre originals i rectificatives; això no acredita que no existeixin.'
                    : 'Família de factures no disponible en aquesta resposta. No se’n poden deduir rectificacions o permisos.', 'treatment-notice'));
                return section;
            }
            var wrapper = element('div', null, 'treatment-table-scroll');
            wrapper.tabIndex = 0;
            wrapper.setAttribute('role', 'region');
            wrapper.setAttribute('aria-labelledby', heading.id);
            var table = element('table', null, 'treatment-context-table');
            table.appendChild(element('caption', 'Factura original → factura rectificativa: relacions registrades exposades per la consulta autoritzada'));
            var headerRow = element('tr');
            ['Factura original', 'Factura rectificativa', 'Motiu registrat', 'Mode registrat', 'Data registrada'].forEach(function (label) {
                var th = element('th', label);
                th.scope = 'col';
                headerRow.appendChild(th);
            });
            var head = element('thead');
            head.appendChild(headerRow);
            var body = element('tbody');
            function endpoint(row, role) {
                var uuid = role === 'original' ? row.original_uuid : row.rectification_uuid;
                var number = role === 'original' ? row.original_number : row.rectification_number;
                var cell = element('td');
                cell.appendChild(element('div', typeof number === 'string' && number !== '' ? number : 'Número no informat'));
                cell.appendChild(element('div', uuid));
                if (uuid === currentUuid) {
                    cell.appendChild(element('span', 'Factura actual', 'treatment-family-current'));
                } else {
                    var button = element('button', role === 'original' ? 'Obrir original' : 'Obrir rectificativa', 'treatment-secondary treatment-family-open');
                    button.type = 'button';
                    button.dataset.uuid = uuid;
                    button.dataset.familyUuid = uuid;
                    button.dataset.familyRole = role;
                    button.setAttribute('aria-label', (role === 'original' ? 'Obrir factura original ' : 'Obrir factura rectificativa ') + uuid);
                    button.addEventListener('click', function () {
                        if (result.contains(button)) openFamilyInvoice(uuid);
                    });
                    cell.appendChild(button);
                }
                return cell;
            }
            rows.forEach(function (row) {
                var tr = element('tr');
                tr.append(endpoint(row, 'original'), endpoint(row, 'rectification'));
                ['reason', 'mode', 'created_at'].forEach(function (key) {
                    tr.appendChild(element('td', typeof row[key] === 'string' && row[key] !== '' ? row[key] : 'No informat'));
                });
                body.appendChild(tr);
            });
            table.append(head, body);
            wrapper.appendChild(table);
            section.appendChild(wrapper);
            return section;
        }

        function documentId(value) {
            return typeof value === 'string' && /^[1-9][0-9]{0,9}$/.test(value)
                && (value.length < 10 || value <= '2147483647') ? value : null;
        }

        function documentKind(row) {
            if (!row || (row.state !== 'READY' && row.state !== 'ARCHIVED')) return null;
            if (row.type === 'PDF') return {media: 'application/pdf', extension: 'pdf'};
            return null;
        }

        function documentError(code) {
            if (code === 401) return 'La sessió ha caducat. Torna a iniciar sessió per descarregar el document.';
            if (code === 403) return 'No tens autorització per descarregar aquest document.';
            if (code === 404) return 'No s’ha trobat el document sol·licitat.';
            if (code === 409) return 'No es pot verificar la integritat del document. Cal revisar-lo pel circuit autoritzat.';
            return 'El document no està disponible per descarregar. Torna-ho a provar més endavant.';
        }

        async function downloadDocument(row, button, documentStatus) {
            var id = documentId(row.id);
            var kind = documentKind(row);
            var invoiceUuid = currentUuid;
            if (!id || !kind || row.invoice_uuid !== invoiceUuid || !result.contains(button) || documentPending) return;
            var requestGeneration = generation;
            var downloadGeneration = ++documentGeneration;
            var controller = new win.AbortController();
            documentPending = controller;
            var buttons = Array.from(result.querySelectorAll('.treatment-document-download'));
            buttons.forEach(function (node) { node.disabled = true; });
            documentStatus.textContent = 'Comprovant l’accés i descarregant el document…';
            documentStatus.dataset.state = 'loading';
            function active() {
                return generation === requestGeneration && documentGeneration === downloadGeneration
                    && !controller.signal.aborted && currentUuid === invoiceUuid && result.contains(button);
            }
            try {
                var response = await fetcher(DOCUMENT_ENDPOINT, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'Accept': kind.media, 'X-Requested-With': 'XMLHttpRequest'},
                    body: JSON.stringify({document_id: id}), signal: controller.signal
                });
                if (!active()) return;
                if (!response.ok) {
                    documentStatus.textContent = documentError(response.status);
                    documentStatus.dataset.state = 'error';
                    return;
                }
                var media = String(response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();
                var length = response.headers.get('Content-Length');
                if (media !== kind.media || (length !== null && (!/^[0-9]+$/.test(length)
                    || Number(length) < 1 || Number(length) > MAX_DOCUMENT_BYTES))) {
                    throw new Error('Invalid document response');
                }
                var bytes = await response.blob();
                if (!active()) return;
                if (!bytes || bytes.size < 1 || bytes.size > MAX_DOCUMENT_BYTES) throw new Error('Invalid document size');
                // Never trust upstream paths, filenames or browser-renderable HTML.
                // The existing document service verifies custody and the hash.
                var objectUrl = win.URL.createObjectURL(bytes);
                var link = element('a');
                link.href = objectUrl;
                link.download = 'factura-document-' + id + '.' + kind.extension;
                doc.body.appendChild(link);
                try { link.click(); }
                finally {
                    link.remove();
                    win.setTimeout(function () { win.URL.revokeObjectURL(objectUrl); }, 1000);
                }
                documentStatus.textContent = 'Descàrrega iniciada. No s’ha modificat la factura ni l’esborrany.';
                documentStatus.dataset.state = 'ready';
            } catch (error) {
                if (!active()) return;
                documentStatus.textContent = documentError(503);
                documentStatus.dataset.state = 'error';
            } finally {
                if (active()) {
                    documentPending = null;
                    buttons.forEach(function (node) { if (result.contains(node)) node.disabled = false; });
                }
            }
        }

        function documentsSection(view) {
            var section = element('section', null, 'treatment-context');
            section.id = 'treatment-documents';
            var heading = element('h3', 'Documents vinculats a la factura');
            heading.id = 'treatment-documents-title';
            section.setAttribute('aria-labelledby', heading.id);
            section.append(heading, element('p', 'L’estat del PDF i les metadades són informació de consulta. La descàrrega del PDF torna a comprovar els permisos i la integritat al circuit documental. No es genera ni es regenera cap document des d’aquí.'));
            var pdf = element('dl', null, 'treatment-details');
            detail(pdf, 'Estat de generació del PDF', typeof view.invoice.pdf_status === 'string' ? view.invoice.pdf_status : null);
            section.appendChild(pdf);
            var collection = view.documents;
            var rows = collection && collection.availability === 'ROWS_EXPOSED'
                && Array.isArray(collection.rows) && collection.rows.length > 0
                && collection.rows.every(function (row) {
                    return row && typeof row === 'object' && !Array.isArray(row)
                        && documentId(row.id) && row.invoice_uuid === currentUuid;
                }) ? collection.rows : null;
            if (!rows) {
                var empty = collection && collection.availability === 'EMPTY_PROJECTION'
                    && Array.isArray(collection.rows) && collection.rows.length === 0;
                section.appendChild(element('p', empty
                    ? 'La resposta de consulta no exposa documents; això no acredita que no existeixin.'
                    : 'Els documents no estan disponibles en aquesta resposta. No se’n pot deduir l’existència ni la disponibilitat de descàrrega.', 'treatment-notice'));
                return section;
            }
            var wrapper = element('div', null, 'treatment-table-scroll');
            wrapper.tabIndex = 0;
            wrapper.setAttribute('role', 'region');
            wrapper.setAttribute('aria-labelledby', heading.id);
            var table = element('table', null, 'treatment-context-table');
            table.appendChild(element('caption', 'Documents exposats per la consulta autoritzada de la factura actual'));
            var head = element('thead');
            var header = element('tr');
            ['Document', 'Tipus registrat', 'Estat registrat', 'Data registrada', 'Consulta del document'].forEach(function (label) {
                var th = element('th', label);
                th.scope = 'col';
                header.appendChild(th);
            });
            head.appendChild(header);
            var body = element('tbody');
            var documentStatus = element('p');
            documentStatus.id = 'treatment-document-status';
            documentStatus.setAttribute('role', 'status');
            documentStatus.setAttribute('aria-live', 'polite');
            rows.forEach(function (row) {
                var tr = element('tr');
                ['id', 'type', 'state', 'created_at'].forEach(function (key) {
                    tr.appendChild(element('td', typeof row[key] === 'string' && row[key] !== '' ? row[key] : 'No informat'));
                });
                var action = element('td');
                if (documentKind(row)) {
                    var button = element('button', 'Descarregar document', 'treatment-secondary treatment-document-download');
                    button.type = 'button';
                    button.dataset.documentId = row.id;
                    button.setAttribute('aria-label', 'Descarregar document ' + row.id + ' de tipus ' + row.type);
                    button.addEventListener('click', function () { downloadDocument(row, button, documentStatus); });
                    action.appendChild(button);
                } else action.textContent = 'Descàrrega no disponible per a aquest tipus o estat';
                tr.appendChild(action);
                body.appendChild(tr);
            });
            table.append(head, body);
            wrapper.appendChild(table);
            section.append(wrapper, documentStatus);
            return section;
        }

        function render(view, resumeApproved) {
            var invoice = view.invoice;
            currentUuid = invoice.uuid;
            result.appendChild(element('h2', 'Revisar tractament de la factura'));
            result.appendChild(element('p', 'Consulta immutable. La factura emesa no s’edita des d’aquesta pantalla.', 'treatment-notice'));
            var data = element('dl', null, 'treatment-details');
            data.id = 'treatment-invoice-details';
            detail(data, 'Número', invoice.number);
            detail(data, 'UUID', invoice.uuid);
            detail(data, 'Emissió', invoice.issued_at);
            detail(data, 'Tipus', invoice.type);
            detail(data, 'Estat de la factura', invoice.state);
            detail(data, 'Estat de cobrament registrat', invoice.payment_state);
            detail(data, 'Estat AEAT de la factura', invoice.aeat_state);
            detail(data, 'Estat AEAT de l’últim registre (resum)', invoice.aeat_record_state);
            detail(data, 'Receptor', invoice.billing && invoice.billing.name);
            detail(data, 'NIF/CIF', invoice.billing && invoice.billing.nif);
            var totalLabel = invoice.total === null || invoice.total === undefined || String(invoice.total).trim() === ''
                ? null : String(invoice.total).trim();
            var currency = invoice.currency === null || invoice.currency === undefined ? '' : String(invoice.currency).trim();
            detail(data, 'Import facturat', totalLabel === null ? null : totalLabel + (currency ? ' ' + currency : ''));
            result.appendChild(data);
            if (invoice.aeat_divergent === true) {
                var divergence = element('p', 'SIF assenyala una divergència entre l’estat AEAT de la factura i el de l’últim registre. Cal revisar-la pel circuit autoritzat.', 'treatment-notice');
                divergence.id = 'treatment-aeat-divergence';
                result.appendChild(divergence);
            }
            var fiscal = element('section', null, 'treatment-context');
            fiscal.id = 'treatment-fiscal-record';
            var fiscalHeading = element('h3', 'Últim registre fiscal exposat');
            fiscalHeading.id = 'treatment-fiscal-record-title';
            fiscal.setAttribute('aria-labelledby', fiscalHeading.id);
            fiscal.appendChild(fiscalHeading);
            if (view.fiscal_record && view.fiscal_record.availability === 'ROW_EXPOSED') {
                var fiscalDetails = element('dl', null, 'treatment-details');
                detail(fiscalDetails, 'Estat AEAT del registre', view.fiscal_record.state);
                detail(fiscalDetails, 'Tipus de registre', view.fiscal_record.type);
                detail(fiscalDetails, 'Data de creació registrada', view.fiscal_record.created_at);
                detail(fiscalDetails, 'Data d’enviament registrada', view.fiscal_record.sent_at);
                fiscal.appendChild(fiscalDetails);
            } else {
                fiscal.appendChild(element('p', 'El detall de l’últim registre fiscal no està exposat en aquesta resposta. Això no acredita que no existeixi.', 'treatment-notice'));
            }
            result.appendChild(fiscal);
            if (Array.isArray(view.lines) && view.lines.length) {
                result.appendChild(element('h3', 'Prestació facturada'));
                var lines = element('ul');
                view.lines.forEach(function (line) {
                    lines.appendChild(element('li', String(line.description || '') + ' · ' + String(line.total || '')));
                });
                result.appendChild(lines);
            }

            result.appendChild(contextSection('treatment-relations', 'Relacions amb els orígens',
                'Cada fila és una relació registrada; no és un recompte d’alumnes ni acredita l’estat acadèmic d’una inscripció. Les relacions heretades provenen de la factura original rectificada.',
                view.relations, [
                    {label: 'Tipus d’origen', key: 'source_type'},
                    {label: 'Referència d’origen', key: 'source_id'},
                    {label: 'Tipus de relació', key: 'relation_type'},
                    {label: 'Factura d’origen (UUID)', key: 'source_invoice_uuid'},
                    {label: 'Procedència de la relació', value: function (row) {
                        return row.resolution === 'DIRECT' ? 'Directa'
                            : (row.resolution === 'RECTIFIED_ORIGIN' ? 'Heretada de la factura original rectificada' : null);
                    }},
                    {label: 'Relació històrica', key: 'legacy_relation'},
                    {label: 'IDPAG de la relació', key: 'idpag'}
                ]));
            result.appendChild(contextSection('treatment-movements', 'Moviments econòmics assignats',
                'Cada fila és una assignació a aquesta factura. Un mateix moviment pot aparèixer en diverses files. L’import total del moviment i l’import assignat són dades diferents: no es sumen aquí ni acrediten saldo retornable o una devolució bancària.',
                view.movements, [
                    {label: 'Moviment (UUID)', key: 'payment_uuid'},
                    {label: 'Data del moviment', key: 'occurred_at'},
                    {label: 'Tipus de moviment', key: 'type'},
                    {label: 'Mètode', key: 'method'},
                    {label: 'Import total del moviment', key: 'transaction_amount'},
                    {label: 'Import assignat a la factura', key: 'allocated_amount'},
                    {label: 'Tipus d’assignació', key: 'allocation_type'},
                    {label: 'Estat registrat', key: 'state'}
                ]));

            result.appendChild(familySection(view.fiscal_family));
            result.appendChild(documentsSection(view));

            var history = element('section', null, 'treatment-history');
            history.appendChild(element('h3', 'Última classificació fiscal exposada'));
            history.appendChild(element('p', 'La consulta exposa l’última classificació disponible, no un historial complet. La informació registrada no és una proposta nova ni acredita que es pugui executar ara.'));
            if (view.decision) {
                var decision = view.decision;
                var record = element('dl', null, 'treatment-details');
                detail(record, 'Esdeveniment registrat', decision.event_uuid);
                detail(record, 'Tractament registrat', decision.decision);
                detail(record, 'Versió de política registrada', decision.policy_version);
                detail(record, 'Motiu registrat', decision.reason_code);
                detail(record, 'Tipus fiscal registrat', decision.invoice_type);
                detail(record, 'Mode registrat', decision.mode);
                detail(record, 'Data registrada', decision.occurred_at);
                detail(record, 'Execució registrada', decision.executed === true ? 'Consta execució fiscal'
                    : (decision.executed === false ? 'La consulta no retorna cap execució associada a aquesta classificació.'
                        : 'Execució no exposada en aquesta resposta.'));
                if (decision.executed === true && decision.execution) {
                    detail(record, 'Document de l’execució', decision.execution.uuid_invoice);
                    detail(record, 'Resultat registrat', decision.execution.result);
                }
                history.appendChild(record);
            } else history.appendChild(element('p', 'No hi ha una classificació fiscal consultable en aquesta resposta.'));
            result.appendChild(history);
            result.appendChild(element('p', 'L’import facturat no és el saldo retornable. Una rectificativa no implica una devolució bancària; qualsevol operació econòmica requereix el seu circuit i evidència.', 'treatment-notice'));

            var draft = element('section', null, 'treatment-draft');
            draft.appendChild(element('h3', 'Fets i causa a revisar'));
            draft.appendChild(element('p', 'Esborrany temporal en aquesta pantalla. No es desa ni s’envia; es descarta quan neteges o canvies la consulta.'));
            var operationLabel = element('label', 'Referència de l’operació d’origen');
            operationLabel.htmlFor = 'treatment-operation';
            operation = element('input');
            operation.id = 'treatment-operation';
            operation.type = 'text';
            operation.maxLength = 190;
            operation.autocomplete = 'off';
            var factsLabel = element('label', 'Què ha passat i quins fets cal revisar?');
            factsLabel.htmlFor = 'treatment-facts';
            facts = element('textarea');
            facts.id = 'treatment-facts';
            facts.maxLength = 4000;
            facts.rows = 5;
            facts.autocomplete = 'off';
            function markDirty() { setDirty(operation.value !== '' || facts.value !== '', fiscalCaseController ? 'uc074' : 'local'); }
            operation.addEventListener('input', markDirty);
            facts.addEventListener('input', markDirty);
            draft.append(operationLabel, operation, factsLabel, facts);
            var workflowController = null;
            var cancel = element('button', 'Descarta l’esborrany', 'treatment-secondary');
            cancel.type = 'button';
            cancel.id = 'treatment-discard';
            cancel.addEventListener('click', function () {
                if (!mayDiscard()) return;
                if (workflowController && !workflowController.discard()) return;
                operation.value = '';
                facts.value = '';
                dirtySources = {}; setDirty(false);
                doc.dispatchEvent(new win.CustomEvent('invoice-treatment-draft-discarded'));
                setStatus('Esborrany descartat. La factura continua en consulta.', 'ready');
            });
            draft.appendChild(cancel);
            var unavailable = element('p', 'La sol·licitud de proposta i la confirmació de classificació encara no estan disponibles en aquest canal. Els fets escrits no autoritzen cap canvi fiscal.', 'treatment-blocked');
            unavailable.id = 'treatment-unavailable';
            draft.appendChild(unavailable);
            [['treatment-request-proposal', 'Sol·licitar proposta fiscal'], ['treatment-confirm-classification', 'Confirmar classificació']].forEach(function (item) {
                var button = element('button', item[1]);
                button.type = 'button';
                button.id = item[0];
                button.disabled = true;
                button.setAttribute('aria-describedby', unavailable.id);
                draft.appendChild(button);
            });
            var commonCaseController = win.InvoiceFiscalCase ? win.InvoiceFiscalCase.mount(doc) : null;
            fiscalCaseController = resumeApproved ? null : commonCaseController;
            if (!fiscalCaseController && win.InvoiceTreatmentWorkflow) {
                unavailable.remove();
                Array.from(draft.querySelectorAll('#treatment-request-proposal, #treatment-confirm-classification')).forEach(function (node) { node.remove(); });
                draft.querySelector('p').textContent = 'Els fets es mantenen localment fins que demanes una proposta. El SIF en conserva després l’evidència; descartar el text no esborra l’auditoria.';
                operationLabel.hidden = true; operation.hidden = true; operation.disabled = true;
                workflowController = win.InvoiceTreatmentWorkflow.mount(draft, {uuid:currentUuid,billing:view.invoice.billing,facts:facts,dirty:function (value) { setDirty(value, 'local'); }});
                activeRectificationController = workflowController;
            }
            result.appendChild(draft);
            if (win.Uc076InvoiceSelection) {
                var entryContext = doc.getElementById('invoice-treatment-review');
                subsanationEntry = win.Uc076InvoiceSelection.mount(result, {
                    uuid: currentUuid, csrf: entryContext ? entryContext.dataset.uc076EntryCsrf : '',
                    beforeNavigate: function () {
                        if (workflowController && !workflowController.canLeave()) {
                            setStatus('Cal consultar o completar l’operació pendent abans de canviar de circuit.', 'error');
                            return false;
                        }
                        return mayDiscard();
                    },
                    onNavigate: function () { dirtySources = {}; setDirty(false); }
                });
            }
            var link = element('a', 'Obrir la consulta de factures i el circuit autoritzat disponible');
            link.id = 'treatment-query-link';
            link.href = '/intranet-dev/alumnes/factura/#/uuid/' + encodeURIComponent(currentUuid);
            result.appendChild(link);
            if (commonCaseController && win.InvoiceTreatmentWorkflow) {
                var switchWorkflow = element('button', resumeApproved ? 'Tornar a la proposta del cas fiscal' : 'Reprendre una rectificació ja aprovada', 'treatment-secondary');
                switchWorkflow.type = 'button';
                switchWorkflow.id = 'treatment-switch-workflow';
                switchWorkflow.addEventListener('click', function () {
                    if (!mayDiscard()) return;
                    resetResult();
                    render(view, !resumeApproved);
                    setStatus(resumeApproved ? 'Circuit de proposta fiscal disponible.' : 'Consulta la rectificació ja aprovada abans de previsualitzar-la.', 'ready');
                });
                result.appendChild(switchWorkflow);
            }
            if (!resumeApproved) doc.dispatchEvent(new win.CustomEvent('invoice-treatment-loaded', {detail: {uuid_factura: invoice.uuid}}));
        }

        async function search(event) {
            if (event) event.preventDefault();
            if (!mayDiscard()) return;
            var requestMode = mode;
            var identifier = requestMode === 'uuid_factura' ? normalizeUuid(input.value)
                : (requestMode === 'num_visible' ? normalizeNumber(input.value) : null);
            return requestInvoice(requestMode, identifier);
        }

        async function requestInvoice(requestMode, identifier) {
            stopPending();
            resetResult();
            if (!identifier) { setStatus(errorMessage(422), 'error'); return; }
            input.value = identifier;
            var query = {};
            query[requestMode] = identifier;
            var requestGeneration = generation;
            pending = new win.AbortController();
            form.setAttribute('aria-busy', 'true');
            if (lookupButton) lookupButton.disabled = true;
            setStatus('Consultant la factura…', 'loading');
            try {
                var response = await fetcher(ENDPOINT, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    body: JSON.stringify(query), signal: pending.signal
                });
                if (requestGeneration !== generation) return;
                if (!response.ok) {
                    setStatus(errorMessage(response.status), 'error');
                    return;
                }
                var view = await response.json();
                if (requestGeneration !== generation) return;
                if (!view || view.ok !== true || !view.invoice
                    || typeof view.invoice.uuid !== 'string' || normalizeUuid(view.invoice.uuid) !== view.invoice.uuid
                    || (requestMode === 'uuid_factura' && view.invoice.uuid !== identifier)
                    || (requestMode === 'num_visible' && view.invoice.number !== identifier)) {
                    setStatus(errorMessage(409), 'error');
                    return;
                }
                render(view);
                setStatus('Consulta carregada. Les accions disponibles es validen separadament amb el servei fiscal.', 'ready');
            } catch (error) {
                if (requestGeneration !== generation) return;
                resetResult();
                setStatus(errorMessage(503), 'error');
            } finally {
                if (requestGeneration === generation) {
                    pending = null;
                    form.removeAttribute('aria-busy');
                    if (lookupButton) lookupButton.disabled = false;
                }
            }
        }

        form.addEventListener('submit', search);
        clearButton.addEventListener('click', function () {
            if (!mayDiscard()) return;
            stopPending();
            resetResult();
            input.value = '';
            setStatus('Consulta netejada. No s’ha modificat cap factura.', 'idle');
            input.focus();
        });
        var controller = {search: search, clearButton: clearButton};
        if (mounted) mounted.set(form, controller);
        return controller;
    }

    return {mount: mount, normalizeUuid: normalizeUuid, normalizeNumber: normalizeNumber, errorMessage: errorMessage};
}));
