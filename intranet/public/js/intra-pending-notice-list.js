/* CUR-012. WEB review, separate queue and confirmed DEV mailbox test. */
(function () {
    'use strict';
    const panel = document.getElementById('intra-pending-notice');
    const form = document.getElementById('intra-pending-notice-list-form');
    if (!panel || !form) return;
    const csrf = panel.getAttribute('data-csrf') || '';
    const status = document.getElementById('intra-pending-notice-list-status');
    const tableWrap = document.getElementById('intra-pending-notice-table-wrap');
    const tbody = document.getElementById('intra-pending-notice-tbody');
    const next = document.getElementById('intra-pending-notice-next');
    const previews = document.getElementById('intra-pending-notice-drafts');
    const prepare = document.getElementById('intra-pending-notice-prepare');
    const queueStatus = document.getElementById('intra-pending-notice-queue-status');
    const previewEnabled = panel.dataset.preview === '1';
    const qaEnabled = panel.dataset.qa === '1';
    const canPrepare = panel.getAttribute('data-can-prepare') === '1';
    const canEditObservations = panel.getAttribute('data-can-edit-observations') === '1';
    const canResponse = panel.dataset.canResponse === '1';
    const draftBox = document.getElementById('intra-pending-notice-drafts-output');
    const singleForm = document.getElementById('intra-pending-notice-form');
    const editions = document.getElementById('pending-notice-edition');
    const editionRefresh = document.getElementById('pending-notice-edition-refresh');
    const editionNext = document.getElementById('pending-notice-edition-next');
    const editionStatus = document.getElementById('pending-notice-edition-status');
    let editionAfter = null;
    let editionBusy = false;
    const selected = new Map();
    let filter = null;
    let after = 0;
    let busy = false;
    let sequence = 0;
    let approvedPreview = null;
    let previewRequest = 0;
    const selectionTools = panel.querySelector('[data-selection]');
    function invalidateDrafts() {
        ++previewRequest;
        approvedPreview = null;
        if (prepare) { prepare.hidden = true; prepare.disabled = true; }
        if (queueStatus) queueStatus.textContent = '';
        draftBox.hidden = true;
        draftBox.replaceChildren();
    }

    function child(tag, content, className) {
        const element = document.createElement(tag);
        if (content !== null && content !== undefined) element.textContent = String(content);
        if (className) element.className = className;
        return element;
    }
    function td(row, content) {
        const cell = child('td', content);
        cell.dataset.label = tableWrap.querySelectorAll('thead th')[row.cells.length].textContent;
        row.appendChild(cell);
        return cell;
    }
    function reset() {
        invalidateDrafts();
        selected.clear();
        tbody.replaceChildren();
        after = 0;
        next.hidden = true;
        tableWrap.hidden = true;
        if (selectionTools) selectionTools.hidden = true;
        previews.disabled = true;
        previews.textContent = 'Previsualitzar avisos seleccionats';
    }
    function updateSelection() {
        invalidateDrafts();
        previews.disabled = selected.size === 0;
        previews.textContent = 'Previsualitzar avisos seleccionats (' + selected.size + ')';
        if (!selectionTools) return;
        const available = tbody.querySelectorAll('input[type=checkbox]:enabled');
        selectionTools.hidden = !available.length;
        selectionTools.querySelector('[data-select]').disabled = selected.size >= Math.min(30, available.length);
        selectionTools.querySelector('[data-clear]').disabled = !selected.size;
        selectionTools.querySelector('output').textContent = selected.size + ' de ' + available.length + ' seleccionats';
    }
    selectionTools?.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || busy) return;
        const select = button.hasAttribute('data-select');
        for (const box of tbody.querySelectorAll('input[type=checkbox]:enabled')) {
            if (select && selected.size === 30) break;
            if (box.checked !== select) {
                box.checked = select;
                box.dispatchEvent(new Event('change'));
            }
        }
    });
    function presentState(entry) {
        switch (entry.payment_state) {
            case 'NO_PAYMENT_REQUIRED': return 'Sense import a pagar';
            case 'PAID': return 'Pagament complet';
            case 'UNPAID': return 'Sense pagament registrat';
            case 'PARTIAL': return 'Pagament parcial';
            default: return 'Cal revisió';
        }
    }
    function qaReview(entry) {
        return ['SENT','REVIEW','UNAVAILABLE'].includes(entry.qa_notice_state);
    }
    function qaLabel(state) {
        return {SENT:'Enviat a proves',COPY_PENDING:'Avís de prova enviat · Resguard pendent',NOTICE_PENDING:'Resguard de prova enviat · Avís pendent',
            REVIEW:'Cal revisar l’enviament de proves',UNAVAILABLE:'Registre de proves no disponible'}[state] || '';
    }
    function canSelect(entry) {
        return previewEnabled && entry && entry.notice_eligible === true
            && (!qaEnabled || canPrepare || !qaReview(entry))
            && ['UNPAID','PARTIAL','PAID','NO_PAYMENT_REQUIRED','REVIEW'].includes(entry.payment_state)
            && typeof entry.correu === 'string'
            && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(entry.correu)
            && entry.correu.length <= 254;
    }
    function observationCell(tr, entry) {
        const cell = td(tr, null);
        const display = child('div', entry.observacions || '—');

        cell.appendChild(display);
        if (!canEditObservations || !/^[a-f0-9]{64}$/.test(entry.observacions_version || '')) return;
        const edit = child('button', 'Editar', 'btn btn-sm btn-outline-secondary');
        const editor = child('textarea', null, 'form-control');
        const save = child('button', 'Desar', 'btn btn-sm btn-primary');
        const cancel = child('button', 'Cancel·lar', 'btn btn-sm btn-outline-secondary');
        const message = child('div', '', 'small');
        message.setAttribute('role', 'status');
        message.setAttribute('aria-live', 'polite');
        editor.setAttribute('aria-label', 'Observacions de la matrícula ' + entry.id_insc);
        editor.rows = 3;
        editor.maxLength = 16384;
        edit.type = save.type = cancel.type = 'button';
        editor.hidden = save.hidden = cancel.hidden = true;
        cell.append(edit, editor, save, cancel, message);
        function closeEditor() {
            editor.hidden = save.hidden = cancel.hidden = true;
            display.hidden = edit.hidden = false;
            edit.focus();
        }
        edit.addEventListener('click', function () {
            editor.value = entry.observacions || '';
            display.hidden = edit.hidden = true;
            editor.hidden = save.hidden = cancel.hidden = false;
            message.textContent = '';
            editor.focus();
        });
        cancel.addEventListener('click', function () {
            message.textContent = '';
            closeEditor();
        });
        save.addEventListener('click', async function () {
            const requested = editor.value;
            save.disabled = cancel.disabled = editor.disabled = true;
            message.textContent = 'Desant observacions…';
            try {
                const response = await fetch('/ajax/avisos-cursos-pendents-observacions.php', {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf},
                    body: JSON.stringify({id_insc: entry.id_insc, curs: entry.curs, any: entry.any,
                        mes: entry.mes, version: entry.observacions_version, observacions: requested})
                });
                if (response.status === 409) {
                    message.textContent = 'Les observacions o l’edició han canviat. Copia el teu text i torna a consultar la matrícula abans de desar.';
                    return;
                }
                if (!response.ok) throw new Error(response.status === 422
                    ? 'Text no vàlid o massa llarg per al camp de WEB.'
                    : 'No s’han pogut confirmar les observacions (' + response.status + '). Torna a consultar abans de reintentar.');
                const data = await response.json();
                if (data.ok !== true || data.id_insc !== entry.id_insc
                    || data.observacions !== requested || !/^[a-f0-9]{64}$/.test(data.version || '')
                    || data.email_sent !== false) throw new Error('Resposta no verificada; torna a consultar.');
                entry.observacions = data.observacions;
                entry.observacions_version = data.version;
                display.textContent = entry.observacions || '—';
                if (cell.isConnected) closeEditor();
                message.textContent = 'Observacions desades.';
            } catch (error) {
                message.textContent = error.message || 'No s’ha pogut confirmar el desament.';
            } finally {
                save.disabled = cancel.disabled = editor.disabled = false;
            }
        });
    }
    function responseLabel(state) {
        return {NONE:'Sense resposta',LEGACY:'Resposta històrica',PENDING:'Resposta desada · Correu i resguard pendents',
            NOTICE_PENDING:'Resguard acceptat · Correu pendent',SENT:'Resposta desada · Correu i resguard acceptats a proves',
            REVIEW:'Resposta desada · Cal revisar el correu'}[state] || 'Historial no disponible';
    }
    function responseCell(tr, entry) {
        const cell = td(tr, null);
        cell.className = 'notice-response-cell';
        const text = child('div', entry.response?.text || '—');
        const label = child('div', responseLabel(entry.response?.state), 'small');
        cell.append(text,label);
        if (!canResponse || !/^[a-f0-9]{64}$/.test(entry.response?.version || '')
            || entry.response.state === 'REVIEW') return;
        const button = child('button','Enregistrar resposta','btn btn-sm btn-outline-primary');
        button.type = 'button';
        cell.append(button);
        function update() {
            text.textContent = entry.response?.text || '—';
            label.textContent = responseLabel(entry.response?.state);
            button.hidden = !entry.response || entry.response.state === 'REVIEW';
            button.textContent = ['PENDING','NOTICE_PENDING'].includes(entry.response?.state)
                ? 'Completar correus' : entry.response?.text ? 'Editar resposta' : 'Enregistrar resposta';
        }
        update();
        button.addEventListener('click', () => {
            const dialog = document.getElementById('cur012-response');
            const editor = dialog.querySelector('textarea');
            const review = dialog.querySelector('[data-response-preview]');
            const preview = dialog.querySelector('[data-preview-response]');
            const save = dialog.querySelector('[data-save-response]');
            const close = dialog.querySelector('[value=close]');
            const output = dialog.querySelector('output');
            let token = null, sending = false, snapshot = null;
            editor.value = entry.response.text;
            editor.disabled = ['PENDING','NOTICE_PENDING'].includes(entry.response.state);
            dialog.querySelector('[data-recipient]').textContent = entry.nom + ' ' + (entry.cognoms || '') + ' · Matrícula ' + entry.id_insc;
            review.hidden = save.hidden = true;
            preview.hidden = false;
            preview.disabled = save.disabled = close.disabled = false;
            output.textContent = '';
            const invalidate = () => { token = null; snapshot = null; review.hidden = save.hidden = true; };
            editor.oninput = invalidate;
            dialog.oncancel = event => { if (sending) event.preventDefault(); };
            async function post(action) {
                const input = {action,id_insc:entry.id_insc,curs:entry.curs,any:entry.any,mes:entry.mes,
                    version:entry.response.version,response:editor.value};
                if (action === 'commit') input.token = token;
                const res = await fetch('/ajax/avisos-cursos-pendents-resposta.php', {
                    method:'POST', credentials:'same-origin', cache:'no-store', redirect:'error',
                    headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                    body:JSON.stringify(input)
                });
                const data = await res.json();
                if (!res.ok || data.ok !== true || data.id_insc !== entry.id_insc) {
                    throw new Error(res.status === 409
                        ? 'La resposta, les dades o la previsualització han canviat. Torna a consultar la matrícula.'
                        : 'No s’ha pogut confirmar l’operació. Torna a consultar la matrícula abans de repetir-la.');
                }
                return data;
            }
            preview.onclick = async () => {
                if (sending) return;
                invalidate();
                if (!editor.value.trim()) { output.textContent='Introdueix la resposta de l’alumne.'; return; }
                if (['NONE','LEGACY','SENT'].includes(entry.response.state) && editor.value === entry.response.text) {
                    output.textContent='La resposta no ha canviat.'; return;
                }
                sending = true; preview.disabled = close.disabled = editor.disabled = true;
                output.textContent = 'Preparant el correu…';
                try {
                    const data = await post('preview');
                    if (!/^[a-f0-9]{48}$/.test(data.token) || typeof data.subject !== 'string'
                        || typeof data.body_text !== 'string' || data.saved !== false || data.email_sent !== false) throw new Error('Previsualització no verificada.');
                    token = data.token; snapshot = editor.value;
                    dialog.querySelector('[data-subject]').textContent = data.subject;
                    dialog.querySelector('[data-body]').textContent = data.body_text;
                    review.hidden = save.hidden = false; output.textContent = '';
                } catch (error) { output.textContent = error.message; }
                finally {
                    sending = false; preview.disabled = close.disabled = false;
                    editor.disabled = ['PENDING','NOTICE_PENDING'].includes(entry.response.state);
                }
            };
            save.onclick = async () => {
                if (sending || !token || snapshot !== editor.value) return;
                sending = true; save.disabled = preview.disabled = close.disabled = editor.disabled = true;
                output.textContent = 'Desant la resposta i enviant a proves…';
                try {
                    const data = await post('commit');
                    if (data.saved !== true || !data.response || data.response.text !== snapshot
                        || !/^[a-f0-9]{64}$/.test(data.response.version)
                        || !['PENDING','NOTICE_PENDING','SENT','REVIEW'].includes(data.response.state)) throw new Error('Resultat no verificat. Torna a consultar.');
                    entry.response = data.response;
                    update(); invalidate();
                    preview.hidden = true;
                    output.textContent = responseLabel(data.response.state);
                    if (data.response.state !== 'SENT') output.textContent += '. Torna a consultar abans de continuar.';
                } catch (error) {
                    // Unknown result: never blindly replay. Refresh before retry.
                    invalidate(); preview.hidden = true; output.textContent = error.message;
                    button.disabled = true;
                } finally { sending = false; close.disabled = false; }
            };
            dialog.showModal();
        });
    }
    function rowNode(entry) {
        const tr = child('tr');
        tr.dataset.enrollment = entry.id_insc;
        const selectCell = td(tr, null);
        const check = child('input');
        check.type = 'checkbox';
        check.setAttribute('aria-label', 'Seleccionar matrícula ' + entry.id_insc);
        check.disabled = !canSelect(entry);
        check.checked = selected.has(entry.id_insc)
            || (canSelect(entry) && entry.default_notice_selection === true && selected.size < 30);
        if (check.checked) selected.set(entry.id_insc, entry);
        check.addEventListener('change', function () {
            if (check.checked) {
                if (selected.size >= 30) {
                    check.checked = false;
                    status.textContent = 'Pots previsualitzar fins a 30 alumnes per selecció.';
                    return;
                }
                selected.set(entry.id_insc, entry);
            } else {
                selected.delete(entry.id_insc);
            }
            updateSelection();
        });
        selectCell.appendChild(check);
        td(tr, entry.id_insc);
        td(tr, [entry.nom || '', entry.cognoms || ''].join(' ').trim());
        td(tr, entry.correu || '—');
        td(tr, [entry.curs || '', entry.mes || '', entry.any || ''].filter(Boolean).join(' / '));
        td(tr, entry.data_insc || '—');
        observationCell(tr, entry);
        responseCell(tr, entry);
        const webStatus = entry.notice_state === 'SENT' ? 'AVISAT/DA'
            : (entry.notice_state === 'NOT_SENT' ? 'Pendent' : 'Revisar');
        const noticeCell = td(tr, webStatus);
        const qaStatus = child('div', qaLabel(entry.qa_notice_state), 'small notice-qa-status');
        qaStatus.hidden = !qaStatus.textContent;
        noticeCell.appendChild(qaStatus);
        const paymentCell = td(tr, typeof entry.recorded_payment === 'string'
            && /^-?[0-9]{1,9}(?:\.[0-9]{1,2})?$/.test(entry.recorded_payment) ? entry.recorded_payment + ' €' : '—');
        paymentCell.appendChild(child('div', presentState(entry), 'small'));
        td(tr, entry.amount_due === null ? 'Revisar' : entry.amount_due + ' €');
        const action = td(tr, null);
        const button = child('button', 'Consultar', 'btn btn-sm btn-outline-primary');
        button.type = 'button';
        button.addEventListener('click', function () {
            singleForm.elements.id_insc.value = String(entry.id_insc);
            singleForm.requestSubmit();
            singleForm.scrollIntoView({block:'center'});
        });
        action.appendChild(button);
        if (previewEnabled && !canSelect(entry)) {
            tr.title = entry.already_notified === true
                ? 'Avís ja enviat segons el WEB: no repetir'
                : (qaEnabled && qaReview(entry) ? qaLabel(entry.qa_notice_state) : entry.notice_state === 'REVIEW'
                    ? 'Estat de notificació no reconegut'
                    : 'Falta una adreça de correu electrònic vàlida');
        }
        return tr;
    }
    async function load(more) {
        if (busy || !filter) return;
        busy = true;
        editions.disabled = true;
        Array.from(form.querySelectorAll('input')).forEach(input => input.readOnly = true);
        const current = sequence;
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        next.disabled = true;
        status.textContent = 'Consultant les matrícules al WEB…';
        try {
            const response = await fetch('/ajax/avisos-cursos-pendents-llistat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    action: 'list', curs: filter.curs, any: filter.any,
                    mes: filter.mes, after: more ? after : 0
                })
            });
            if (!response.ok) throw new Error('El llistat no està disponible (' + response.status + ').');
            const data = await response.json();
            if (current !== sequence) return;
            if (!data || data.ok !== true || data.source !== 'WEB_INSCRIPCIONS'
                || data.course_scope !== 'LEGACY_PENDING_COURSE'
                || data.email_sent !== false || data.mutation_performed !== false
                || !Array.isArray(data.entries) || data.entries.length > 30) {
                throw new Error('Resposta del llistat no verificada.');
            }
            data.entries.forEach(function (entry) {
                if (Number.isInteger(entry.id_insc) && entry.id_insc > 0) {
                    tbody.appendChild(rowNode(entry));
                }
            });
            tableWrap.hidden = tbody.children.length === 0;
            updateSelection();
            next.hidden = data.has_more !== true;
            after = Number.isInteger(data.next_after) ? data.next_after : 0;
            status.textContent = (tbody.children.length === 1 ? '1 matrícula carregada. ' : tbody.children.length + ' matrícules carregades. ')
                + (next.hidden ? 'Llistat complet.' : 'Hi ha més resultats.')
                + (previewEnabled ? ' Selecciona els destinataris per revisar els avisos.' : '');
        } catch (error) {
            if (current === sequence) {
                status.textContent = error.message || 'No es pot obtenir el llistat.';
                next.hidden = true;
            }
        } finally {
            busy = false;
            editions.disabled = false;
            Array.from(form.querySelectorAll('input')).forEach(input => input.readOnly = false);
            button.disabled = false;
            next.disabled = false;
        }
    }
    function invalidateEdition() {
        sequence++;
        filter = null;
        reset();
        status.textContent = '';
        singleForm.reset();
    }
    form.addEventListener('input', function () {
        editions.value = '';
        invalidateEdition();
    });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        invalidateEdition();
        filter = {
            curs: form.elements.curs.value.trim(),
            any: Number(form.elements.any.value),
            mes: form.elements.mes.value.trim()
        };
        load(false);
    });
    next.addEventListener('click', function () { load(true); });


    function validEditionCursor(cursor) {
        return cursor !== null && typeof cursor === 'object'
            && Object.keys(cursor).length === 3
            && ['any', 'mes', 'curs'].every(function (key) {
                return typeof cursor[key] === 'string';
            });
    }
    async function loadEditions(more) {
        if (!editions || !editionRefresh || !editionNext || !editionStatus
            || editionBusy || busy || (more && !editionAfter)) return;
        editionBusy = true;
        editionRefresh.disabled = true;
        editionNext.disabled = true;
        const requestedAfter = more ? editionAfter : null;
        editionStatus.textContent = 'Consultant les edicions pendents…';
        try {
            const response = await fetch('/ajax/avisos-cursos-pendents-llistat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({action: 'editions', after: requestedAfter})
            });
            if (!response.ok) throw new Error('No es poden consultar els cursos pendents.');
            const payload = await response.json();
            if (!payload || payload.ok !== true || payload.email_sent !== false
                || payload.mutation_performed !== false
                || !Array.isArray(payload.editions) || payload.editions.length > 60
                || typeof payload.has_more !== 'boolean'
                || (payload.has_more && (payload.editions.length !== 60
                    || !validEditionCursor(payload.next_after)
                    || (requestedAfter && ['any', 'mes', 'curs'].every(function (key) {
                        return requestedAfter[key] === payload.next_after[key];
                    }))))
                || (!payload.has_more && payload.next_after !== null)) {
                throw new Error('Llistat d’edicions no verificat.');
            }
            if (!payload.editions.every(function (e) {
                return e && typeof e.curs === 'string' && typeof e.mes === 'string'
                    && typeof e.any === 'string';
            })) throw new Error('Edició no vàlida.');
            const previousSelection = editions.value;
            if (!more) {
                editions.replaceChildren();
                editions.appendChild(new Option(
                    payload.editions.length ? 'Selecciona un curs pendent…' : 'No hi ha cursos pendents', ''
                ));
            }
            const known = new Set(Array.from(editions.options, function (option) { return option.value; }));
            payload.editions.forEach(function (e) {
                const value = JSON.stringify([e.curs, e.any, e.mes]);
                if (known.has(value)) return;
                const option = new Option(
                    e.curs + ' · ' + (e.title || '') + ' (' + e.mes + '/' + e.any + ')', value
                );
                option.dataset.curs = e.curs;
                option.dataset.any = e.any;
                option.dataset.mes = e.mes;
                editions.appendChild(option);
                known.add(value);
            });
            if (known.has(previousSelection)) {
                editions.value = previousSelection;
                if (!more && previousSelection) editions.dispatchEvent(new Event('change'));
            }
            else if (!more && previousSelection) invalidateEdition();
            editionAfter = payload.next_after;
            editionNext.hidden = !payload.has_more;
            editionStatus.textContent = (editions.options.length === 2 ? '1 edició carregada' : (editions.options.length - 1) + ' edicions carregades')
                + (payload.has_more ? '. N’hi ha més.' : '. Fi del llistat.');
        } catch (error) {
            if (editions.options.length === 1 && !editionAfter) {
                editions.options[0].textContent = 'Edicions no disponibles. Utilitza el filtre manual.';
            }
            editionStatus.textContent = error.message || 'No es poden consultar els cursos pendents.';
        } finally {
            editionBusy = false;
            editionRefresh.disabled = false;
            editionNext.disabled = false;
        }
    }
    if (editions) {
        editions.addEventListener('change', function () {
            const option = editions.selectedOptions[0];
            invalidateEdition();
            if (!option || !option.dataset.curs) { form.reset(); return; }
            form.elements.curs.value = option.dataset.curs;
            form.elements.any.value = option.dataset.any;
            form.elements.mes.value = option.dataset.mes;
            if (!form.checkValidity()) {
                status.textContent = 'Comprova el codi, l’any i el mes de l’edició.';
                form.closest('details').open = true;
                return;
            }
            form.requestSubmit();
        });
        editionRefresh.addEventListener('click', function () {
            if (editionBusy || busy) return;
            if (editions.value) invalidateEdition();
            loadEditions(false);
        });
        if (editionNext) editionNext.addEventListener('click', function () { loadEditions(true); });
        loadEditions(false);
    }

    if (prepare) prepare.addEventListener('click', async function () {
        const plan = approvedPreview;
        if (!canPrepare || !plan || plan.sequence !== sequence || !Array.isArray(plan.ids)
            || plan.ids.length === 0 || plan.ids.length > 30) return;
        const dialog = document.getElementById('notice-confirm');
        dialog.returnValue = '';
        const decision = new Promise(resolve => dialog.addEventListener('close', () => resolve(dialog.returnValue), {once:true}));
        dialog.showModal();
        if (await decision !== 'prepare' || approvedPreview !== plan) return;
        prepare.disabled = true;
        if (queueStatus) queueStatus.textContent = 'Registrant els avisos a la cua…';
        try {
            const response = await fetch('/ajax/avisos-cursos-pendents-preparar.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    action: 'prepare', curs: plan.curs, any: plan.any,
                    mes: plan.mes, ids: plan.ids, batch: plan.batch
                })
            });
            if (response.status === 409) throw new Error('Torna a previsualitzar la selecció abans de registrar-la.');
            if (!response.ok) throw new Error('No es pot registrar la cua (' + response.status + ').');
            const result = await response.json();
            if (plan !== approvedPreview || plan.sequence !== sequence) return;
            if (!result || result.ok !== true || !Array.isArray(result.prepared)
                || !Array.isArray(result.held)
                || result.emails_sent_by_request !== 0 || result.smtp_enabled !== false) {
                throw new Error('La resposta de la cua no és vàlida.');
            }
            const heldPayments = result.prepared.filter(function (item) {
                return item.status === 'HOLD_PAYMENT_LINK';
            }).length;
            const heldReview = result.prepared.filter(item => item.status === 'HOLD_REVIEW').length;
            const reused = result.prepared.filter(function (item) {
                return item.idempotency_reused === true;
            }).length;
            if (queueStatus) queueStatus.textContent = result.prepared.length
                + ' avisos a la cua (' + reused + ' ja existien), '
                + heldPayments + ' retingudes per enllaç de pagament i '
                + (heldReview + result.held.length) + ' per revisió. No s’ha enviat cap correu.';
            approvedPreview = null;
            prepare.hidden = true;
        } catch (error) {
            if (plan === approvedPreview && plan.sequence === sequence && queueStatus) {
                queueStatus.textContent = error.message || 'La cua no està disponible.';
            }
        } finally {
            if (plan === approvedPreview) prepare.disabled = true;
        }
    });

    function refreshQaRow(id,state) {
        const entry = selected.get(id);
        const row = tbody.querySelector('tr[data-enrollment="' + id + '"]');
        if (!entry || !row) return;
        entry.qa_notice_state = state;
        const badge = row.querySelector('.notice-qa-status');
        if (badge) { badge.textContent = qaLabel(state); badge.hidden = !badge.textContent; }
        if (!canPrepare && qaReview(entry)) {
            const check = row.querySelector('input[type=checkbox]');
            if (check) { check.checked = false; check.disabled = true; }
            selected.delete(id);
            previews.disabled = !selected.size;
            previews.textContent = 'Previsualitzar avisos seleccionats (' + selected.size + ')';
            const available = tbody.querySelectorAll('input[type=checkbox]:enabled');
            selectionTools.hidden = !available.length;
            selectionTools.querySelector('[data-select]').disabled = selected.size >= Math.min(30,available.length);
            selectionTools.querySelector('[data-clear]').disabled = !selected.size;
            selectionTools.querySelector('output').textContent = selected.size + ' de ' + available.length + ' seleccionats';
        }
    }

    function offerTest(data) {
        if (!qaEnabled || !data.drafts.length || !/^[a-f0-9]{48}$/.test(data.batch)) return;
        const dialog = document.getElementById('cur012-confirm');
        const open = child('button','Envia a la bústia de proves','btn btn-primary');
        const confirm = dialog.querySelector('[data-confirm]');
        const close = dialog.querySelector('[value=close]');
        const progress = dialog.querySelector('output');
        const ids = data.drafts.filter(item => {
            const entry = selected.get(item.id_insc);
            return entry && !qaReview(entry);
        }).map(item => item.id_insc);
        if (!ids.length) return;
        draftBox.appendChild(open);
        open.onclick = () => {
            progress.textContent = '';
            dialog.querySelector('p').textContent = 'Matrícules seleccionades (' + ids.length + '): ' + ids.join(', ')
                + '. Per a cadascuna s’enviarà l’avís i el resguard només a la bústia de proves, sense enllaços de cobrament.';
            confirm.hidden = false;
            dialog.showModal();
        };
        dialog.oncancel = event => { if (close.disabled) event.preventDefault(); };
        confirm.onclick = async () => {
            if (close.disabled || !open.isConnected) return;
            close.disabled = true;
            open.disabled = true;
            confirm.hidden = true;
            const messages = {
                sent:'Avís i resguard acceptats per l’SMTP de proves.',
                duplicate:'Ja enviat a proves. No s’ha repetit.',
                stale:'Torna a previsualitzar la selecció.',
                profile:'Revisa el perfil SMTP de Secretaria a WEB.',
                mailer:'No s’ha pogut preparar el servei de correu.',
                storage:'Revisa els permisos del directori privat cur012.',
                review:'Resultat incert. Revisa l’SMTP abans de continuar.',
                copy_review:'Cal revisar l’enviament del resguard.',
                copy_blocked:'Resguard bloquejat.',
                copy_storage:'No s’ha pogut reservar el resguard.',
                blocked:'Revisa els permisos i la configuració de correu de DEV.'
            };
            const lines = [];
            for (const id of ids) {
                progress.textContent = 'Enviant la prova de la matrícula ' + id + '…';
                try {
                    const response = await fetch('/ajax/alumnes/sendMsgAvisCursosPendents.php', {
                        method:'POST', credentials:'same-origin', redirect:'error', cache:'no-store',
                        headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                        body:JSON.stringify({action:'send_qa',id,batch:data.batch})
                    });
                    const result = await response.json();
                    if (!Object.hasOwn(messages,result.status) || (!response.ok && ['sent','duplicate'].includes(result.status))) throw new Error();
                    lines.push(id + ' · ' + messages[result.status]);
                    const state = result.qa_notice_state;
                    if (['NOT_SENT','SENT','COPY_PENDING','NOTICE_PENDING','REVIEW','UNAVAILABLE'].includes(state)) {
                        refreshQaRow(id,state);
                        if (['COPY_PENDING','NOTICE_PENDING'].includes(state)) lines.push(qaLabel(state));
                    } else if (['sent','duplicate'].includes(result.status)) refreshQaRow(id,'SENT');
                    else if (['review','copy_review'].includes(result.status)) refreshQaRow(id,'REVIEW');
                    if (!['sent','duplicate'].includes(result.status)) break;
                } catch {
                    refreshQaRow(id,'REVIEW');
                    lines.push(id + ' · Resposta incerta. Comprova l’última tramesa.');
                    break;
                }
            }
            if (lines.length < ids.length) lines.push('Lot aturat. Queden ' + (ids.length-lines.length) + ' matrícules sense processar.');
            progress.textContent = lines.join(' ');
            status.textContent = progress.textContent;
            close.disabled = false;
        };
    }
    previews.addEventListener('click', async function () {
        if (!previewEnabled || busy || !filter || !filter.mes || selected.size === 0) {
            status.textContent = 'Selecciona una edició concreta (inclòs el mes) i almenys un alumne.';
            return;
        }
        approvedPreview = null;
        if (prepare) { prepare.hidden = true; prepare.disabled = true; }
        const request = ++previewRequest;
        const draftSequence = sequence;
        const draftIds = Array.from(selected.keys());
        previews.disabled = true;
        draftBox.hidden = false;
        draftBox.replaceChildren();
        draftBox.appendChild(child('p', 'Preparant els correus originals amb dades actuals del WEB…'));
        try {
            const response = await fetch('/ajax/avisos-cursos-pendents-esborrany.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    action: 'preview', curs: filter.curs, any: filter.any,
                    mes: filter.mes, ids: draftIds
                })
            });
            if (!response.ok) throw new Error('No es pot preparar el correu original (' + response.status + ').');
            const data = await response.json();
            if (request !== previewRequest || draftSequence !== sequence
                || draftIds.length !== selected.size
                || draftIds.some(function (id) { return !selected.has(id); })) return;
            if (!data || data.ok !== true || !Array.isArray(data.drafts)
                || !/^[a-f0-9]{48}$/.test(data.batch)
                || new Set(data.drafts.map(d => d?.id_insc)).size !== data.drafts.length
                || data.drafts.some(d => !d || !selected.has(d.id_insc) || typeof d.body_text !== 'string'
                    || d.body_text.length > 12000 || typeof d.recipient !== 'string')
                || !Array.isArray(data.blocked) || data.email_sent !== false
                || data.mutation_performed !== false) {
                throw new Error('La previsualització no ha estat verificada.');
            }
            draftBox.replaceChildren();
            draftBox.appendChild(child('h4', 'Esborrany del correu original per destinatari', 'h6'));
            draftBox.appendChild(child('p',
                'La composició s’ha recalculat al servidor; no s’ha enviat cap correu ni s’ha generat cap enllaç.',
                'small text-muted'));
            data.drafts.forEach(function (draft) {
                if (!draft || !Number.isInteger(draft.id_insc)
                    || typeof draft.body_text !== 'string' || draft.body_text.length > 12000
                    || typeof draft.recipient !== 'string') return;
                const article = child('article', null, 'intra-notice-draft');
                article.appendChild(child('h5',
                    'Matrícula ' + draft.id_insc + ' · ' + draft.recipient, 'h6'));
                article.appendChild(child('p', 'Assumpte: ' + (draft.subject || '')));
                article.appendChild(child('pre', draft.body_text, 'intra-notice-mail-text'));
                const payment = draft.payment || {};
                if (payment.requires_staff_review === true) {
                    article.appendChild(child('p',
                        'REVISIÓ: l’estat de pagament no permet incloure cap instrucció automàtica. '
                        + 'Cal revisar les dades abans d’enviar.',
                        'small text-muted'));
                } else if (payment.append_payment_instructions === true) {
                    article.appendChild(child('p',
                        'BLOC ADDICIONAL PENDENT · Maneres de pagar. Import restant al WEB: '
                        + (payment.amount_due || '—') + ' €. '
                        + 'L’enllaç de pagament encara no està disponible per a aquest avís.',
                        'small text-muted'));
                } else {
                    article.appendChild(child('p',
                        'No cal afegir l’apartat de pagament segons el WEB.', 'small text-muted'));
                }
                article.appendChild(child('p',
                    'La previsualització no envia cap missatge.',
                    'small text-muted'));
                draftBox.appendChild(article);
            });
            data.blocked.forEach(function (held) {
                if (!held || !Number.isInteger(held.id_insc)) return;
                const article = child('article', null, 'intra-notice-draft');
                article.appendChild(child('h5', 'Matrícula ' + held.id_insc + ' · NO PREPARABLE', 'h6'));
                article.appendChild(child('p', String(held.message || 'Cal revisió manual.')));
                draftBox.appendChild(article);
            });
            offerTest(data);
            if (canPrepare && prepare && data.drafts.length > 0) {
                approvedPreview = {
                    sequence: draftSequence, batch: data.batch,
                    curs: filter.curs, any: filter.any, mes: filter.mes,
                    ids: data.drafts.filter(function (item) {
                        return Number.isInteger(item.id_insc) && item.id_insc > 0;
                    }).map(function (item) { return item.id_insc; })
                };
                prepare.hidden = approvedPreview.ids.length === 0;
                prepare.disabled = approvedPreview.ids.length === 0;
            }
            status.textContent = data.drafts.length + ' correus previsualitzats; '
                + data.blocked.length + ' matrícules retingudes per revisió. Cap correu enviat.';
            if (data.drafts.length === 0 && data.blocked.length === 0) {
                draftBox.appendChild(child('p', 'No hi ha alumnes seleccionats disponibles.'));
            }
        } catch (error) {
            if (request !== previewRequest || draftSequence !== sequence) return;
            draftBox.replaceChildren();
            draftBox.appendChild(child('p',
                error.message || 'No es poden preparar els esborranys.'));
        } finally {
            if (request === previewRequest) previews.disabled = selected.size === 0;
        }
    });
}());

