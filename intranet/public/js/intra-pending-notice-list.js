/* Original course-edition selection rebuilt with read-only WEB status; NEVER sends email. */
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
    const draftBox = document.getElementById('intra-pending-notice-drafts-output');
    const singleForm = document.getElementById('intra-pending-notice-form');
    const editions = document.getElementById('pending-notice-edition');
    const editionRefresh = document.getElementById('pending-notice-edition-refresh');
    const selected = new Map();
    let filter = null;
    let after = 0;
    let busy = false;
    let sequence = 0;

    function child(tag, content, className) {
        const element = document.createElement(tag);
        if (content !== null && content !== undefined) element.textContent = String(content);
        if (className) element.className = className;
        return element;
    }
    function td(row, content) {
        const cell = child('td', content);
        row.appendChild(cell);
        return cell;
    }
    function reset() {
        selected.clear();
        tbody.replaceChildren();
        after = 0;
        next.hidden = true;
        tableWrap.hidden = true;
        draftBox.hidden = true;
        draftBox.replaceChildren();
        previews.disabled = true;
    }
    function updateSelection() {
        previews.disabled = selected.size === 0;
        previews.textContent = 'Previsualitzar avisos seleccionats (' + selected.size + ')';
        draftBox.hidden = true;
        draftBox.replaceChildren();
    }
    function presentState(entry) {
        switch (entry.payment_state) {
            case 'NO_PAYMENT_REQUIRED': return 'Sense import a pagar';
            case 'PAID': return 'Pagament complet';
            case 'UNPAID': return 'Sense pagament registrat';
            case 'PARTIAL': return 'Pagament parcial';
            default: return 'Cal revisió';
        }
    }
    function canSelect(entry) {
        return entry && entry.notice_eligible === true
            && ['UNPAID','PARTIAL','PAID','NO_PAYMENT_REQUIRED','REVIEW'].includes(entry.payment_state)
            && typeof entry.correu === 'string'
            && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(entry.correu)
            && entry.correu.length <= 254;
    }
    function rowNode(entry) {
        const tr = child('tr');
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
        td(tr, entry.observacions || '—');
        td(tr, entry.notice_state === 'SENT' ? 'AVISAT/DA'
            : (entry.notice_state === 'NOT_SENT' ? 'Pendent' : 'Revisar'));
        td(tr, presentState(entry));
        td(tr, entry.amount_due === null ? 'Revisar' : entry.amount_due + ' €');
        const action = td(tr, null);
        const button = child('button', 'Consultar', 'btn btn-sm btn-outline-primary');
        button.type = 'button';
        button.addEventListener('click', function () {
            singleForm.elements.id_insc.value = String(entry.id_insc);
            singleForm.dispatchEvent(new Event('submit', {cancelable: true}));
        });
        action.appendChild(button);
        if (!canSelect(entry)) {
            tr.title = entry.already_notified === true
                ? 'Avís ja enviat segons el WEB: no repetir'
                : (entry.notice_state === 'REVIEW'
                    ? 'Estat de notificació no reconegut'
                    : 'Falta una adreça de correu electrònic vàlida');
        }
        return tr;
    }
    async function load(more) {
        if (busy || !filter) return;
        busy = true;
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
            status.textContent = tbody.children.length + ' matrícules carregades. '
                + (next.hidden ? 'Llistat complet.' : 'Hi ha més resultats.')
                + ' Selecciona els destinataris per preparar una previsualització; no s’enviarà cap correu.';
        } catch (error) {
            if (current === sequence) {
                status.textContent = error.message || 'No es pot obtenir el llistat.';
                next.hidden = true;
            }
        } finally {
            busy = false;
            button.disabled = false;
            next.disabled = false;
        }
    }
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        sequence++;
        filter = {
            curs: form.elements.curs.value.trim(),
            any: Number(form.elements.any.value),
            mes: form.elements.mes.value.trim()
        };
        reset();
        load(false);
    });
    next.addEventListener('click', function () { load(true); });


    async function loadEditions() {
        if (!editions || !editionRefresh) return;
        editionRefresh.disabled = true;
        editions.replaceChildren();
        editions.appendChild(new Option('Carregant cursos pendents…', ''));
        try {
            const response = await fetch('/ajax/avisos-cursos-pendents-llistat.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({action: 'editions'})
            });
            if (!response.ok) throw new Error('No es poden consultar els cursos pendents.');
            const payload = await response.json();
            if (!payload || payload.ok !== true || payload.email_sent !== false
                || !Array.isArray(payload.editions) || payload.editions.length > 60) {
                throw new Error('Llistat d’edicions no verificat.');
            }
            editions.replaceChildren();
            editions.appendChild(new Option(
                payload.editions.length ? 'Selecciona un curs pendent…' : 'No hi ha cursos pendents',
                ''
            ));
            payload.editions.forEach(function (e) {
                if (e && typeof e.curs === 'string' && typeof e.mes === 'string'
                    && typeof e.any === 'string') {
                    const option = new Option(
                        e.curs + ' · ' + (e.title || '') + ' (' + e.mes + '/' + e.any + ')',
                        e.curs + '|' + e.any + '|' + e.mes
                    );
                    option.dataset.curs = e.curs;
                    option.dataset.any = e.any;
                    option.dataset.mes = e.mes;
                    editions.appendChild(option);
                }
            });
        } catch (error) {
            editions.replaceChildren();
            editions.appendChild(new Option('Edicions no disponibles. Utilitza el filtre manual.', ''));
            status.textContent = error.message || 'No es poden consultar els cursos pendents.';
        } finally {
            editionRefresh.disabled = false;
        }
    }
    if (editions) {
        editions.addEventListener('change', function () {
            const option = editions.selectedOptions[0];
            if (!option || !option.dataset.curs) return;
            form.elements.curs.value = option.dataset.curs;
            form.elements.any.value = option.dataset.any;
            form.elements.mes.value = option.dataset.mes;
            form.dispatchEvent(new Event('submit', {cancelable: true}));
        });
        editionRefresh.addEventListener('click', loadEditions);
        loadEditions();
    }

    previews.addEventListener('click', function () {
        draftBox.replaceChildren();
        draftBox.appendChild(child('h4', 'Previsualització per als alumnes seleccionats', 'h6'));
        draftBox.appendChild(child('p',
            'Aquesta és una comprovació preparatòria. No és el text complet del correu original i no s’ha enviat a ningú.',
            'small text-muted'));
        selected.forEach(function (entry) {
            const article = child('article', null, 'intra-notice-draft');
            const person = [entry.nom || '', entry.cognoms || ''].join(' ').trim();
            article.appendChild(child('h5', person + ' · ' + entry.correu, 'h6'));
            article.appendChild(child('p', 'Curs: ' + [entry.curs, entry.mes, entry.any].join(' / ')));
            if (entry.payment_review_required === true || entry.status === 'REVIEW') {
                article.appendChild(child('p',
                    'REVISIÓ ECONÒMICA: l’avís acadèmic és independent del pagament. No afegir instruccions automàtiques; revisar pagador i SIF si és necessari.',
                    'small text-muted'));
            } else if (entry.payment_instructions_allowed === true && typeof entry.amount_due === 'string') {
                article.appendChild(child('p',
                    'APARTAT A AFEGIR · COM PAGAR: consta un import pendent de '
                    + entry.amount_due + ' € segons el WEB. La versió definitiva ha d’incorporar les maneres de pagar de la plantilla habitual i l’enllaç individual validat.'));
                if (entry.staff_payment_link_available === true) {
                    article.appendChild(child('p',
                        'La matrícula té IDPAG individual: cal obtenir l’enllaç segur mitjançant Secretaria abans d’enviar el correu.',
                        'small text-muted'));
                } else {
                    article.appendChild(child('p',
                        'No consta un IDPAG individual vàlid. Cal comprovar el canal de pagament abans de comunicar-lo.',
                        'small text-muted'));
                }
            } else {
                article.appendChild(child('p',
                    'APARTAT DE PAGAMENT: no cal afegir-lo. El WEB registra pagament complet o cap import a pagar.'));
            }
            draftBox.appendChild(article);
        });
        draftBox.hidden = false;
        draftBox.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    });
}());
