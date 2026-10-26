/* UC-130 production controller. Prices, membership eligibility and fiscal state
 * always come from the authenticated server. This file never computes tariffs. */
(() => {
    'use strict';
    const configNode = document.getElementById('uc130-config');
    const app = document.getElementById('uc130-app');
    if (!configNode || !app) return;
    const config = JSON.parse(configNode.textContent);
    const view = document.getElementById('uc130-view');
    const nav = document.getElementById('uc130-nav');
    const notice = document.getElementById('uc130-notice');
    const dialog = document.getElementById('uc130-confirm-dialog');
    const labels = ['Cerca', 'Crear agrupació', 'Fitxa', 'Membres', 'Preus i proposta', 'Pagament', 'Historial'];
    const state = {page: 0, detail: null, groups: [], query: '', cursor: null, next: null,
        cursors: [], companies: [], company: null, enrollments: [], selected: [],
        history: [], historyNext: null, payment: null, associations: null, associationError: '',
        handoffs: null, handoffError: '', checkout: null, checkoutError: '', consent: null,
        paymentSelection: [], busy: false, pending: null, retryCommand: null};
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const cents = value => Number.isSafeInteger(value) && value >= 0 ? value : null;
    const money = value => {
        if (!Number.isSafeInteger(value)) return 'No disponible';
        const sign = value < 0 ? '−' : '';
        const absolute = Math.abs(value);
        return `${sign}${Math.floor(absolute / 100).toLocaleString('ca-ES')},${String(absolute % 100).padStart(2, '0')} €`;
    };
    function positiveEuroCents(value) {
        if (!/^\d{1,9}(?:[,.]\d{1,2})?$/.test(value)) throw new Error('Introdueix un import positiu en euros amb un màxim de dos decimals.');
        const [whole, fraction = ''] = value.replace(',', '.').split('.');
        const amount = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
        if (!Number.isSafeInteger(amount) || amount <= 0) throw new Error('L’import sol·licitat ha de ser positiu i dins del rang permès.');
        return amount;
    }
    const id = line => Number(line.id_insc ?? line.enrollment_id);
    const name = line => line.display_name ?? line.name ?? `Matrícula ${id(line)}`;
    const group = () => state.detail?.group ?? {};
    const draft = () => state.detail?.draft ?? null;
    const members = () => group().members ?? [];
    const draftLines = () => draft()?.lines ?? members();
    const enrollmentIds = () => draft()?.enrollment_ids ?? draftLines().map(id);
    const canEdit = () => state.detail?.editor?.can_edit === true && !state.pending && !state.retryCommand;
    const uuid = () => {
        if (crypto.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
        const hex = [...bytes].map(value => value.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
    };
    const safeUrl = raw => {
        if (typeof raw !== 'string' || !raw) return null;
        try { const parsed = new URL(raw, location.href); return ['https:', 'http:'].includes(parsed.protocol) ? parsed.href : null; }
        catch (_) { return null; }
    };
    function message(text, error = false) {
        notice.hidden = !text; notice.className = error ? 'error' : ''; notice.textContent = text;
        if (text) notice.focus({preventScroll: true});
    }
    function button(text, action, disabled = false, primary = false, extra = '') {
        return `<button type="button" data-action="${esc(action)}" ${disabled ? 'disabled' : ''} class="${primary ? 'primary' : ''}" ${extra}>${esc(text)}</button>`;
    }
    function link(text, raw) {
        const url = safeUrl(raw);
        return url ? `<a class="payment-link" href="${esc(url)}" rel="noopener">${esc(text)}</a>` : '';
    }
    function busy(value) {
        state.busy = value; app.setAttribute('aria-busy', String(value));
        app.querySelectorAll('button,input,select,textarea').forEach(node => {
            if (value) { node.dataset.wasDisabled = String(node.disabled); node.disabled = true; }
            else if (node.dataset.wasDisabled !== undefined) { node.disabled = node.dataset.wasDisabled === 'true'; delete node.dataset.wasDisabled; }
        });
    }
    async function request(action, fields = {}, method = 'GET') {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 25000);
        try {
            const url = new URL(config.api_url, location.href);
            if (url.origin !== location.origin || !['https:', 'http:'].includes(url.protocol)) throw new Error('L’adreça del servei no és vàlida per a aquesta intranet.');
            const options = {method, credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: {'Accept': 'application/json'}};
            if (method === 'GET') {
                Object.entries(fields).forEach(([key, value]) => { if (key !== 'action' && value !== null && value !== undefined) url.searchParams.set(key, String(value)); });
                url.searchParams.set('action', action);
            } else {
                options.headers['Content-Type'] = 'application/json';
                options.headers['X-CSRF-Token'] = config.csrf_token;
                options.body = JSON.stringify({...fields, action});
            }
            const response = await fetch(url, options);
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                const error = new Error(typeof body.error?.message === 'string' ? body.error.message :
                    typeof body.error === 'string' ? body.error : 'No s’ha pogut completar l’operació.');
                error.status = response.status; error.code = body.error?.code ?? body.error_code;
                error.details = body.error?.details; throw error;
            }
            return body.data ?? body;
        } catch (error) {
            if (!error.status) { error.status = 0; error.message = 'La resposta del servidor no ha arribat. Cal comprovar l’estat de l’operació abans de repetir-la.'; }
            throw error;
        } finally { clearTimeout(timer); }
    }
    function showError(error) {
        const extra = error.code === 'UC130_HANDOFF_IN_REVIEW' ?
            ' La preparació està en revisió. Consulta els intents originals i concilia la incidència abans d’intentar continuar; no es pot reactivar automàticament.' :
            error.status === 401 ? ' Torna a iniciar sessió.' : error.status === 403 ? ' Revisa els permisos o recarrega la sessió.' :
            error.status === 409 ? ' Recarrega el grup i revisa una proposta nova abans de confirmar.' :
            error.status === 503 ? ' El grup queda pendent de revisió; no s’ha de donar per pagat.' : '';
        message(error.message + extra, true);
    }
    function applyDetail(data) {
        if (data?.group) { state.detail = data; return; }
        throw new Error('El servidor no ha retornat la fitxa actualitzada del grup.');
    }
    function rememberPending(pending) {
        state.pending = pending;
        try { if (pending) sessionStorage.setItem('uc130-pending-command', JSON.stringify(pending)); else sessionStorage.removeItem('uc130-pending-command'); } catch (_) { /* Recovery remains available in this tab. */ }
    }
    async function mutate(action, fields, successText, requestId = uuid()) {
        const command = action === 'create' ? {request_id: requestId, ...fields} : {group_id: group().group_id, group_version: group().commercial_version,
            draft_id: draft()?.draft_id, draft_version: draft()?.draft_version ?? 0,
            request_id: requestId, ...fields};
        busy(true);
        try {
            const data = await request(action, command, 'POST');
            applyDetail(data);
            rememberPending(null); state.retryCommand = null; state.enrollments = []; state.payment = null;
            // An idempotent replay may return an older commercial snapshot.
            // Re-read SIF-backed editor state before displaying any edit control.
            try { applyDetail(await request('detail', {group_id: data.group.group_id})); }
            catch (_) {
                state.detail.editor = {state: 'REVIEW', can_edit: false, reason: 'REFRESH_UNAVAILABLE'};
                message('L’operació consta registrada, però no es pot actualitzar la situació del grup. L’editor queda bloquejat fins a una nova consulta.', true);
                render(); return data;
            }
            message(successText); render();
            return data;
        } catch (error) {
            if (error.status === 0 || error.status >= 500) {
                state.retryCommand = {action, command};
                rememberPending({group_id: command.group_id ?? null, request_id: requestId, action});
            }
            if (error.status >= 400 && error.status < 500) state.retryCommand = null;
            if (error.status === 409 && command.group_id) {
                try { applyDetail(await request('detail', {group_id: command.group_id})); } catch (_) { /* Original error retained. */ }
            }
            showError(error); render(); throw error;
        } finally { busy(false); }
    }
    function editorNotice() {
        const editor = state.detail?.editor ?? {};
        if (state.pending) return `<div class="notice warning"><strong>Resultat pendent de comprovar</strong><p>Una petició no té resposta confirmada. No repeteixis l’operació.</p>${button('Comprovar operació', 'recover')}</div>`;
        if (state.retryCommand) return `<div class="notice warning"><p>El registre no mostra la petició aplicada. Pots reprendre la mateixa petició amb el seu identificador original.</p>${button('Reprendre la mateixa petició', 'retry')}</div>`;
        if (editor.can_edit === true) return '';
        const locked = editor.state === 'LOCKED' || editor.state === 'BLOQUEJAT_PER_COBRAMENT';
        return `<div class="notice ${locked ? 'danger' : 'warning'}"><strong>${locked ? 'Editor bloquejat pel primer cobrament confirmat' : 'Editor pendent de revisió'}</strong><p>${esc(editor.message ?? (locked ? 'Els membres i els preus comercials no es poden modificar. Pots consultar el grup i continuar els cobraments pendents pels circuits econòmics autoritzats.' : 'No es pot garantir l’estat comercial o la cobertura SIF. Cal resoldre la incidència abans de modificar el grup.'))}</p></div>`;
    }
    function groupHeader() {
        return `<section class="card"><div class="card-heading"><div><p class="eyebrow">Grup comercial · versió ${esc(group().commercial_version)}</p><h2>${esc(group().label)}</h2><p>${esc(group().company_label ?? group().company_reference)}</p><p class="muted">${esc(group().responsible_reference ?? '')}</p></div><span class="badge">${esc(group().group_id)}</span></div>${editorNotice()}</section>`;
    }
    function membersTable(lines, remove = false) {
        return `<div class="table-wrap"><table><thead><tr><th>Matrícula</th><th>Curs / edició</th><th>Preu comercial</th><th>Import WEB</th><th>Condició</th>${remove ? '<th></th>' : ''}</tr></thead><tbody>${lines.map(line => `<tr><td>${esc(name(line))}<small>#${esc(id(line))}</small></td><td>${esc(line.course_edition)}</td><td class="money">${money(cents(line.commercial_cents ?? line.current_cents))}</td><td class="money">${money(cents(line.web_pending_cents ?? line.web_amount_cents))}</td><td>${line.price_basis === 'agreed' ? 'Pacte individual' : 'Tarifa del curs'}${line.agreement?.reason ? `<small>${esc(line.agreement.reason)}</small>` : ''}</td>${remove ? `<td>${button('Retirar', `remove:${id(line)}`, !canEdit() || lines.length < 2)}</td>` : ''}</tr>`).join('')}</tbody></table></div>`;
    }
    function previewHtml() {
        const preview = state.detail?.preview;
        if (!preview) return '<p class="empty">Encara no hi ha cap proposta. Els canvis de membres generen una previsualització automàtica.</p>';
        const rows = (preview.changes ?? []).map(change => {
            const sourceLine = draftLines().find(line => id(line) === Number(change.id_insc));
            const suggestion = cents(change.after?.suggested_cents ?? sourceLine?.suggested_cents);
            const candidate = cents(change.after?.candidate_cents ?? change.after?.commercial_cents ?? change.after?.current_cents);
            const isAgreed = (sourceLine?.price_basis ?? change.after?.price_basis) === 'agreed';
            return `<tr><td>${esc(name(sourceLine ?? change.after ?? change.before ?? change))}<small>#${esc(change.id_insc)}</small></td><td>${({ADDED: 'Afegir', REMOVED: 'Retirar', RETAINED: 'Conservar'})[change.membership] ?? esc(change.membership)}</td><td class="money">${change.before ? money(cents(change.before.commercial_cents ?? change.before.current_cents)) : '—'}</td><td class="money">${change.after ? money(candidate) : '—'}${isAgreed ? '<small>Pacte individual conservat en proposta</small>' : ''}</td><td class="money">${change.after && suggestion !== null ? money(suggestion) : '—'}${isAgreed && suggestion !== null ? '<small>Alternativa de tarifa; no aplicada</small>' : ''}</td></tr>`;
        }).join('');
        return `<div class="table-wrap"><table><thead><tr><th>Matrícula</th><th>Composició</th><th>Preu vigent</th><th>Preu proposat</th><th>Alternativa de tarifa</th></tr></thead><tbody>${rows}</tbody></table></div><dl class="stats"><div><dt>Total comercial vigent</dt><dd>${money(preview.before_total_cents)}</dd></div><div><dt>Total proposat</dt><dd>${money(preview.after_total_cents)}</dd></div></dl>${preview.complete === false ? '<p class="notice warning">La proposta és incompleta. Falta alguna tarifa o dada autoritativa; no es pot confirmar.</p>' : ''}<p class="help">La proposta encara no modifica membres ni imports efectius. Una alternativa de tarifa no substitueix un pacte. Per substituir-lo, proposa expressament el nou import i confirma conjuntament. Els totals comercials no són el saldo pendent verificat SIF.</p>`;
    }
    function newEnrollmentLink() {
        return link('Iniciar matrícula nova amb UC-107', config.uc107_url) || '<p class="help">L’alta de matrícula UC-107 no està disponible en aquest entorn. Pots incorporar una inscripció existent.</p>';
    }
    function enrollmentResults(create = false) {
        return `<ul class="result-list">${state.enrollments.map(line => `<li><div class="result-main"><p>${esc(name(line))}</p><small class="muted">#${esc(id(line))} · ${esc(line.course_edition)}</small></div>${button(create ? 'Seleccionar' : 'Afegir', `${create ? 'select' : 'add'}:${id(line)}`, create ? state.selected.some(m => id(m) === id(line)) : !canEdit() || enrollmentIds().includes(id(line)))}</li>`).join('')}</ul>`;
    }
    function renderSearch() {
        return `<section class="card"><div class="card-heading"><div><h2>Cerca i llistat</h2><p class="muted">Consulta els grups comercials als quals tens accés.</p></div>${button('Crear agrupació', 'create-page', false, true)}</div><form id="uc130-search-form" class="form-grid"><label class="grow">Grup, empresa, responsable, matrícula o curs<input name="query" value="${esc(state.query)}" maxlength="120" autocomplete="off"></label><button class="primary">Cercar</button></form><ul class="result-list">${state.groups.map(row => `<li><div class="result-main"><p><strong>${esc(row.label)}</strong></p><p>${esc(row.company_label ?? row.company_reference)}</p><small class="muted">${esc(row.member_count ?? '—')} membres · versió ${esc(row.commercial_version)}</small></div>${button('Consultar', `open:${row.group_id}`)}</li>`).join('')}</ul>${state.groups.length ? '' : '<p class="empty">No s’han trobat grups per a aquesta cerca.</p>'}<div class="pagination">${button('Anterior', 'previous', state.cursors.length === 0)}${button('Següent', 'next', !state.next)}</div></section>`;
    }
    function renderCreate() {
        return `<section class="card"><h2>Crear agrupació comercial</h2><p class="muted">Selecciona l’empresa o entitat i almenys una matrícula. La composició i els preus quedaran en esborrany fins a confirmar-los conjuntament.</p><form id="uc130-company-form" class="form-grid"><label class="grow">Cercar empresa o entitat<input name="query" required minlength="2" maxlength="120" autocomplete="off"></label><button>Cercar empresa</button></form><ul class="result-list">${state.companies.map((company, index) => `<li><div class="result-main">${esc(company.label ?? company.name ?? company.company_reference)}</div>${button('Seleccionar empresa', `company:${index}`)}</li>`).join('')}</ul>${state.company ? `<div class="selected-company"><strong>${esc(state.company.label ?? state.company.name ?? state.company.company_reference)}</strong><small class="muted"> · ${esc(state.company.company_reference ?? state.company.id)}</small></div><form id="uc130-create-form"><div class="form-grid"><label class="grow">Nom del grup<input name="label" required maxlength="160"></label><label class="grow">Referència de la persona responsable<input name="responsible_reference" required maxlength="128"></label></div><h3>Matrícules seleccionades</h3>${state.selected.length ? membersTable(state.selected) : '<p class="help">Selecciona almenys una matrícula amb el cercador inferior.</p>'}<div class="actions">${state.selected.map(line => button(`Retirar #${id(line)}`, `unselect:${id(line)}`)).join('')}<button class="primary" ${!state.selected.length || state.pending ? 'disabled' : ''}>Crear esborrany</button></div></form><h3>Incorporar matrícules existents</h3><form id="uc130-enrollment-form" class="form-grid"><label class="grow">Nom o identificador de matrícula<input name="query" required minlength="2" maxlength="120" autocomplete="off"></label><button>Cercar matrícula</button></form>${enrollmentResults(true)}${newEnrollmentLink()}` : ''}</section>`;
    }
    function renderDetail() {
        const values = members().map(line => cents(line.commercial_cents ?? line.current_cents));
        const total = values.every(value => value !== null) ? values.reduce((a, b) => a + b, 0) : null;
        return `<section class="card"><h2>Fitxa del grup</h2><dl class="stats"><div><dt>Membres efectius</dt><dd>${members().length}</dd></div><div><dt>Total comercial</dt><dd>${money(total)}</dd></div><div><dt>Saldo verificat SIF</dt><dd>${money(cents(state.detail?.fiscal?.pending_cents))}</dd></div><div><dt>Proposta</dt><dd>${draft() ? 'En esborrany' : 'Sense canvis'}</dd></div></dl>${membersTable(members())}<div class="actions">${button('Afegir participant', 'members-page', !canEdit())}${button('Recalcular preus', 'recalculate', !canEdit())}${button('Modificar imports', 'prices-page', !canEdit())}${button('Preparar pagament', 'payment-page')}</div><p class="help">L’import WEB s’informa per separat. Només SIF acredita el saldo fiscal i els cobraments confirmats.</p></section>`;
    }
    function renderMembers() {
        return `<section class="card"><h2>Membres de la proposta</h2>${membersTable(draftLines(), true)}<h3>Afegir inscripció existent</h3><form id="uc130-enrollment-form" class="form-grid"><label class="grow">Nom o identificador de matrícula<input name="query" required minlength="2" maxlength="120" autocomplete="off" ${!canEdit() ? 'disabled' : ''}></label><button ${!canEdit() ? 'disabled' : ''}>Cercar matrícula</button></form>${enrollmentResults()}${canEdit() ? newEnrollmentLink() : ''}${associationPanel()}<h3>Previsualització automàtica</h3>${previewHtml()}<div class="actions">${button('Revisar preus i confirmar', 'prices-page', !canEdit())}</div></section>`;
    }
    function associationPanel() {
        const inDraft = row => (draft()?.enrollment_ids ?? []).includes(Number(row.enrollment_id));
        const status = row => row.effective === true ? 'Adscripció comercial confirmada' : row.state === 'STAGED' && !inDraft(row) ? 'Proposta anterior; adscripció pendent' :
            ({READY: 'Preparada per incorporar', STAGING: 'Resultat pendent de conciliar', STAGED: 'A l’esborrany, encara no efectiva', REVIEW: 'Pendent de revisió'})[row.state] ?? row.state;
        return `<section class="continuation-panel" aria-label="Adscripcions de matrícules UC-107"><h3>Reprendre una matrícula creada amb UC-107</h3><p class="help">Introdueix l’ID original de la matrícula ja creada. Si l’adscripció comercial falla, la matrícula acadèmica es conserva; reprèn l’adscripció sense tornar a tramitar l’alta.</p><form id="uc130-association-form" class="form-grid"><label>Matrícula creada<input name="enrollment_id" inputmode="numeric" pattern="[1-9][0-9]*" required maxlength="10" ${!canEdit() ? 'disabled' : ''}></label><button ${!canEdit() ? 'disabled' : ''}>Registrar matrícula UC-107</button></form>${state.associationError ? `<p class="notice warning">${esc(state.associationError)}</p>` : ''}${state.associations === null ? '<p class="help">Consulta les adscripcions pendents d’aquest grup.</p>' : `<ul class="result-list">${state.associations.map(row => `<li><div class="result-main"><p><strong>Matrícula #${esc(row.enrollment_id)}</strong></p><p>${esc(status(row))}</p>${row.last_error ? `<small class="muted">${esc(row.last_error)}</small>` : ''}</div>${row.effective !== true && (row.state !== 'STAGED' || !inDraft(row)) ? button(row.state === 'STAGING' ? 'Conciliar adscripció' : 'Reprendre adscripció', `association-resume:${row.association_id}`, !canEdit()) : ''}</li>`).join('') || '<li>No hi ha adscripcions registrades.</li>'}</ul>`}<div class="actions">${button('Actualitzar adscripcions', 'load-associations')}</div></section>`;
    }
    // The visible list is advisory (the server caps it to 50 rows); backend
    // checks the complete REVIEW scope under locks before owner-side effects.
    function overlapsReviewedHandoff(ids) {
        if (!Array.isArray(ids) || !Array.isArray(state.handoffs)) return true;
        return state.handoffs.some(row => row.state === 'REVIEW'
            && (!Array.isArray(row.enrollment_ids)
                || ids.some(id => row.enrollment_ids.includes(id))));
    }
    function handoffPanel() {
        const ready = Number.isInteger(group().commercial_version) && group().commercial_version > 0 && !draft();
        const noUncertainCommand = !state.pending && !state.retryCommand;
        const mayPrepare = ready && noUncertainCommand && state.handoffs !== null && !state.handoffError
            && !overlapsReviewedHandoff(state.paymentSelection);
        const handoffs = state.handoffs ?? [];
        // Never offer an incident or stale handoff as a new verification choice.
        // The backend still rechecks state under its commercial lock.
        const verifiable = handoffs.filter(row => ['QUEUED','ACKNOWLEDGED'].includes(row.state)
            && row.stale_commercial_version !== true && row.verification_state !== 'REVIEW'
            && !overlapsReviewedHandoff(row.enrollment_ids));
        const verified = row => row.state === 'ACKNOWLEDGED' && row.owner_snapshot_verified === true && row.stale_commercial_version !== true && row.verification_state !== 'REVIEW';
        const status = row => row.state === 'ACKNOWLEDGED' && !verified(row) ? 'Verificació pendent de revisió' : ({QUEUED: 'Preparació pendent del circuit econòmic', ACKNOWLEDGED: 'Instantània verificada pel circuit econòmic', REVIEW: 'Pendent de revisió'})[row.state] ?? row.state;
        const consume = row => {
            if (row.state !== 'QUEUED') return '';
            const owner = state.checkout?.handoffs?.find(item => item.handoff_id === row.handoff_id);
            if (owner?.state === 'REVIEW' || owner?.launch_review_required === true
                || overlapsReviewedHandoff(row.enrollment_ids))
                return '<p class="notice warning">Cal conciliar els intents i les preparacions en revisió abans de preparar una altra petició.</p>';
            const confirmed = owner?.state === 'OWNER_PREPARED' && owner.owner_intents?.length > 0 && owner.owner_intents.every(intent => intent.status === 'CONFIRMED');
            if (confirmed && row.enrollment_ids?.length > 1) return '<p class="help">Per continuar amb fraccions, selecciona una matrícula amb pendent i prepara’n un pagament específic amb una confirmació fiscal vigent.</p>';
            const disabled = (!!owner && !confirmed) || state.checkout?.enabled !== true || !noUncertainCommand || row.commercial_version !== group().commercial_version;
            return `<form id="uc130-payment-consume-form-${esc(row.handoff_id)}" data-owner-handoff="${esc(row.handoff_id)}"><fieldset ${disabled ? 'disabled' : ''}><legend>${confirmed ? 'Preparar una fracció nova' : 'Crear intents en el circuit econòmic'}</legend><p class="help">Pots indicar una fracció en euros només si el fraccionament ja està habilitat en el circuit econòmic. Deixa l’import en blanc per sol·licitar el pendent complet. Aquesta acció conserva els preus comercials i no habilita el fraccionament.</p><div class="form-grid">${(row.enrollment_ids ?? []).map(value => `<label>Import per a #${esc(value)} (EUR, opcional)<input name="requested_${esc(value)}" inputmode="decimal" maxlength="12" pattern="[0-9]+([,.][0-9]{1,2})?" placeholder="Pendent complet"></label>`).join('')}</div><button ${disabled ? 'disabled' : ''}>${owner && !confirmed ? 'Intents econòmics disponibles' : confirmed ? 'Preparar fracció següent' : 'Crear o recuperar intents econòmics'}</button></fieldset></form>`;
        };
        return `<section class="continuation-panel" aria-label="Preparacions comercials de pagament"><h3>Preparar la versió comercial confirmada</h3><p class="help">La preparació conserva els membres i preus confirmats per a un únic receptor fiscal. No crea una factura, un intent bancari ni un cobrament. El circuit econòmic ha de verificar aquesta mateixa instantània.</p>${!ready ? '<p class="notice warning">Cal una versió comercial confirmada i cap esborrany pendent per preparar-la.</p>' : ''}${consentPanel(ready && noUncertainCommand)}<form id="uc130-payment-prepare-form"><fieldset ${!mayPrepare ? 'disabled' : ''}><legend>Matrícules del pagament</legend>${paymentEnrollmentChecks()}<button class="primary" ${!mayPrepare || !state.paymentSelection.length ? 'disabled' : ''}>Desar preparació comercial</button></fieldset></form>${state.handoffError ? `<p class="notice warning">${esc(state.handoffError)}</p>` : ''}${state.handoffs !== null ? `<ul class="result-list">${handoffs.map(row => `<li><div class="result-main"><p><strong>Versió ${esc(row.commercial_version)} · ${money(cents(row.total_cents))}</strong></p><p>${esc(status(row))}</p><small class="muted">${esc(row.handoff_id)}</small>${row.owner_intent_uuid ? `<small class="muted">Intent del circuit propietari: ${esc(row.owner_intent_uuid)}</small>` : ''}<div class="actions">${consume(row)}</div></div><span class="badge">${verified(row) ? 'Verificada' : row.state === 'ACKNOWLEDGED' ? 'REVIEW' : esc(row.state)}</span></li>`).join('') || '<li>No hi ha preparacions comercials registrades.</li>'}</ul>` : '<p class="help">Les preparacions comercials encara no s’han consultat.</p>'}${checkoutPanel()}${verifiable.length ? `<h3>Verificar una instantània del circuit econòmic</h3><form id="uc130-payment-verify-form" class="form-grid"><label class="grow">Preparació comercial<select name="handoff_id" ${!noUncertainCommand ? 'disabled' : ''}>${verifiable.map(row => `<option value="${esc(row.handoff_id)}">Versió ${esc(row.commercial_version)} · ${esc(row.handoff_id)}</option>`).join('')}</select></label><label class="grow">UUID de l’intent econòmic existent<input name="owner_intent_uuid" required maxlength="64" autocomplete="off" ${!noUncertainCommand ? 'disabled' : ''}></label><button ${!noUncertainCommand ? 'disabled' : ''}>Verificar instantània econòmica</button></form>` : handoffs.length ? '<p class="notice warning">Les preparacions actuals requereixen conciliació o una versió vigent abans de verificar-les.</p>' : ''}<p class="help">Una instantània verificada no acredita pagament ni autoritza un càrrec. Les fraccions pendents continuen subjectes als permisos del circuit econòmic.</p>${button('Actualitzar preparacions comercials', 'load-handoffs')}</section>`;
    }
    function paymentEnrollmentChecks() {
        return members().map(row => `<label class="check-row"><input type="checkbox" name="enrollment_ids" value="${id(row)}" ${state.paymentSelection.includes(id(row)) ? 'checked' : ''}><span>${esc(name(row))} · #${id(row)} · ${money(cents(row.commercial_cents ?? row.current_cents))}</span></label>`).join('');
    }
    function consentPanel(ready) {
        if (state.checkout?.enabled !== true) return `<p class="help">${state.checkoutError ? esc(state.checkoutError) : 'La confirmació fiscal i la creació d’intents econòmics no estan disponibles en aquest entorn.'}</p>`;
        const fields = [['name','Nom o raó social',120],['nif','NIF o document fiscal',80],['address','Adreça fiscal',180],['cp','Codi postal',20],['city','Població',100],['province','Província',100],['country','País (codi de dues lletres)',2],['email','Correu electrònic',190]];
        return `<section aria-label="Confirmació fiscal del pagament"><h3>Confirmar les dades fiscals del receptor</h3><p class="help">Selecciona les matrícules efectives que comparteixen receptor i comprova les dades amb la persona interessada abans de preparar el pagament.</p>${state.consent ? `<p class="notice">Confirmació fiscal registrada per a les matrícules ${state.consent.enrollment_ids.map(value => '#' + esc(value)).join(', ')}. El servidor tornarà a validar-ne la vigència en preparar el pagament.</p>` : ''}<form id="uc130-payment-consent-form" autocomplete="off"><fieldset ${!ready ? 'disabled' : ''}><legend>Matrícules i receptor fiscal</legend>${paymentEnrollmentChecks()}<div class="form-grid">${fields.map(([field,label,max]) => `<label class="grow">${label}<input name="billing_${field}" ${field === 'email' ? 'type="email"' : 'type="text"'} ${field === 'province' ? '' : 'required'} maxlength="${max}" ${field === 'country' ? 'minlength="2" pattern="[A-Za-z]{2}" value="ES"' : ''}></label>`).join('')}<label>Tipus d’identificació (opcional)<input name="billing_id_type" maxlength="2"></label><label>País del document (opcional)<input name="billing_id_country" maxlength="2" pattern="[A-Za-z]{2}"></label><label class="grow">Nom de la persona pagadora<input name="payer_name" required maxlength="150"></label><label class="grow">Document de la persona pagadora<input name="payer_document" required maxlength="30"></label></div><label class="check-row consent-confirmation"><input type="checkbox" name="consent_confirmed" required><span>He comprovat i confirmo expressament aquestes dades fiscals i la persona pagadora per a les matrícules seleccionades.</span></label><button class="primary" ${!ready || !state.paymentSelection.length ? 'disabled' : ''}>Confirmar dades fiscals</button></fieldset></form></section>`;
    }
    function checkoutPanel() {
        const rows = state.checkout?.handoffs ?? [];
        if (!rows.length) return '';
        return `<section aria-label="Intents del circuit econòmic"><h3>Resultat del circuit econòmic</h3>${rows.map(row => `<div class="owner-checkout-result"><p><strong>${row.state === 'OWNER_PREPARED' ? 'Intents econòmics creats o recuperats' : 'Creació econòmica pendent de revisió'}</strong><small class="muted"> · ${esc(row.handoff_id)}</small></p>${row.state === 'OWNER_PREPARED' ? `<div class="table-wrap"><table><thead><tr><th>Matrícula / intent</th><th>Import comercial</th><th>Import sol·licitat</th><th>Estat de l’intent</th></tr></thead><tbody>${(row.owner_intents ?? []).map(intent => `<tr><td>#${esc(intent.id_insc)}<small class="owner-intent">${esc(intent.uuid_intent)}</small></td><td class="money">${money(cents(intent.commercial_cents))}</td><td class="money">${money(cents(intent.requested_cents))}</td><td>${esc(intent.status)}${link('Obrir pagament', intent.launch_url)}</td></tr>`).join('')}</tbody></table></div>${link('Obrir pagament', row.launch_url)}${row.launch_review_required === true ? '<p class="notice warning">L’enllaç de pagament requereix revisió o una nova confirmació fiscal vigent. Actualitza l’estat abans de continuar.</p>' : ''}` : '<p class="notice warning">Cal revisar o conciliar la creació abans de continuar.</p>'}</div>`).join('')}<p class="help">La creació d’un intent econòmic no acredita cap cobrament. L’estat del pagament s’ha de consultar a SIF.</p></section>`;
    }
    function renderPrices() {
        return `<section class="card"><h2>Preus i proposta conjunta</h2>${previewHtml()}<div class="actions">${button('Recalcular preus', 'recalculate', !canEdit())}${button('Descartar esborrany', 'discard', !canEdit() || !draft())}${button('Confirmar membres i preus', 'confirm-dialog', !canEdit() || !draft() || state.detail?.preview?.complete === false, true)}</div><h3>Proposar un preu pactat per matrícula</h3><p class="help">El pacte vigent es conserva fins a la confirmació expressa de la nova proposta. L’autor es registra amb la sessió autenticada.</p><form id="uc130-agreement-form"><div class="form-grid"><label>Matrícula<select name="id_insc" ${!canEdit() ? 'disabled' : ''}>${draftLines().map(line => `<option value="${id(line)}">${esc(name(line))} · #${id(line)}</option>`).join('')}</select></label><label>Import comercial EUR<input name="amount" required inputmode="decimal" placeholder="80,00" pattern="[0-9]+([,.][0-9]{1,2})?" ${!canEdit() ? 'disabled' : ''}></label><label>Vigent des de<input name="valid_from" type="date" required ${!canEdit() ? 'disabled' : ''}></label><label>Vigent fins a<input name="valid_until" type="date" required ${!canEdit() ? 'disabled' : ''}></label><label class="full">Motiu del pacte<textarea name="reason" required maxlength="500" ${!canEdit() ? 'disabled' : ''}></textarea></label></div><div class="actions"><button ${!canEdit() || !draftLines().length ? 'disabled' : ''}>Proposar import pactat</button></div></form></section>`;
    }
    function renderPayment() {
        const payment = state.payment;
        if (!payment) return `<section class="card"><h2>Pagaments i saldo pendent</h2><p>Consulta la situació econòmica i els circuits de cobrament disponibles.</p>${button('Consultar situació econòmica', 'load-payment', false, true)}</section>`;
        const coverage = payment.coverage ?? {};
        const verified = payment.verified === true || coverage.balance_verified === true;
        const balance = payment.pending_cents ?? coverage.authoritative_balance_cents;
        const entries = payment.entries ?? payment.obligations ?? [];
        const invoices = coverage.invoices ?? [];
        const links = payment.links ?? [];
        return `<section class="card"><h2>Pagaments i saldo pendent</h2><p class="notice">El bloqueig de l’editor comercial permet continuar cobrant les fraccions pendents pels circuits econòmics autoritzats. Cada pagament ha de tenir un únic receptor fiscal.</p><dl class="stats"><div><dt>Saldo verificat SIF</dt><dd>${money(verified ? cents(balance) : null)}</dd></div><div><dt>Estat de lectura</dt><dd>${verified ? 'Saldo verificat' : 'Saldo no disponible'}</dd></div></dl>${coverage.state === 'REVIEW' ? '<p class="notice warning">La cobertura econòmica requereix revisió. Els enllaços disponibles remeten al circuit propietari, que torna a validar cada operació.</p>' : ''}${invoices.length ? `<h3>Factures relacionades</h3><div class="table-wrap"><table><thead><tr><th>Factura</th><th>Estat</th><th>Total factura</th><th>Assignació neta</th></tr></thead><tbody>${invoices.map(row => `<tr><td>${esc(row.number ?? row.uuid)}</td><td>${esc(row.status)}</td><td class="money">${money(cents(row.total_cents))}</td><td class="money">${money(row.allocated_net_cents)}</td></tr>`).join('')}</tbody></table></div><p class="help">Els imports es mostren per factura. No se sumen com si fossin un saldo exclusiu del grup.</p>` : ''}${entries.length ? `<div class="table-wrap"><table><thead><tr><th>Matrícula</th><th>Receptor fiscal</th><th>Pendent SIF</th><th>Estat</th></tr></thead><tbody>${entries.map(row => `<tr><td>#${esc(row.id_insc)}</td><td>${esc(row.recipient_label ?? row.recipient_reference ?? 'No disponible')}</td><td class="money">${money(cents(row.pending_cents))}</td><td>${esc(row.state ?? 'REVIEW')}</td></tr>`).join('')}</tbody></table></div>` : ''}<div class="actions">${links.map(item => link(item.label ?? 'Obrir circuit de cobrament', item.url)).join('')}${link('Gestionar transferència / cobrament manual', payment.manual_url)}${link('Gestionar el pendent de cobrament', payment.balance_url)}</div>${!links.length && !payment.manual_url && !payment.balance_url ? '<p class="help">No hi ha accions econòmiques autoritzades disponibles per a aquest grup.</p>' : ''}<p class="help">Consultar aquesta pantalla no crea cap enllaç, factura ni cobrament. Els serveis de destinació revaliden els seus propis permisos i imports.</p>${button('Actualitzar situació econòmica', 'load-payment')}${handoffPanel()}</section>`;
    }
    function renderHistory() {
        return `<section class="card"><h2>Historial del grup</h2><ol class="history">${state.history.map(event => `<li><strong>${esc(event.label ?? event.event_type)}</strong><p>${esc(event.created_at ?? event.occurred_at)} · ${esc(event.actor)}</p>${event.reason ? `<p>${esc(event.reason)}</p>` : ''}${event.commercial_version !== undefined ? `<small class="muted">Versió comercial ${esc(event.commercial_version)}</small>` : ''}</li>`).join('')}</ol>${!state.history.length ? '<p class="empty">No hi ha esdeveniments per mostrar.</p>' : ''}${state.historyNext ? button('Carregar més historial', 'history-more') : ''}</section>`;
    }
    function render() {
        nav.innerHTML = labels.map((label, page) => button(label, `page:${page}`, page > 1 && !state.detail, false, `aria-current="${state.page === page ? 'page' : 'false'}"`)).join('');
        let content;
        if (state.page === 0) content = renderSearch();
        else if (state.page === 1) content = renderCreate();
        else if (!state.detail) content = '<p>Selecciona un grup a la cerca.</p>';
        else content = groupHeader() + [null, null, renderDetail, renderMembers, renderPrices, renderPayment, renderHistory][state.page]();
        view.innerHTML = content;
        if ((state.pending || state.retryCommand) && state.page < 2) view.insertAdjacentHTML('afterbegin', editorNotice());
        // Requests disable controls until the command and refreshed snapshot finish.
        if (state.busy) { state.busy = false; busy(true); }
    }
    async function loadSearch() {
        busy(true);
        try { const data = await request('search', {query: state.query, cursor: state.cursor, limit: 20}); state.groups = data.groups ?? []; state.next = data.next_cursor ?? null; render(); }
        catch (error) { showError(error); } finally { busy(false); }
    }
    async function openGroup(groupId) {
        busy(true);
        try { applyDetail(await request('detail', {group_id: groupId})); state.page = 2; state.enrollments = []; state.payment = null; state.history = []; state.associations = null; state.associationError = ''; state.handoffs = null; state.handoffError = ''; state.checkout = null; state.checkoutError = ''; state.consent = null; state.paymentSelection = members().map(id); message(''); render(); }
        catch (error) { showError(error); } finally { busy(false); }
    }
    async function refreshAssociations() {
        try { const data = await request('associations', {group_id: group().group_id}); state.associations = data.associations ?? []; state.associationError = ''; }
        catch (error) { state.associations = null; state.associationError = error.message; }
    }
    async function refreshHandoffs() {
        try { const data = await request('payment_handoffs', {group_id: group().group_id}); state.handoffs = data.handoffs ?? []; state.handoffError = ''; }
        catch (error) { state.handoffs = null; state.handoffError = error.message; }
    }
    async function refreshCheckout() {
        try {
            const data = await request('payment_checkout', {group_id: group().group_id});
            state.checkout = data && typeof data.enabled === 'boolean' && Array.isArray(data.handoffs) ? data : null;
            state.checkoutError = state.checkout ? '' : 'No s’ha pogut verificar la disponibilitat del circuit econòmic.';
        } catch (error) { state.checkout = null; state.checkoutError = error.message; }
    }
    async function associationPage() {
        state.page = 3; busy(true);
        try { await refreshAssociations(); render(); } finally { busy(false); }
    }
    async function handoffRefresh() {
        busy(true);
        try { await refreshHandoffs(); await refreshCheckout(); render(); } finally { busy(false); }
    }
    async function payment() {
        state.page = 5; busy(true);
        const effectiveIds = members().map(id);
        state.paymentSelection = state.paymentSelection.filter(value => effectiveIds.includes(value));
        try { state.payment = await request('payment', {group_id: group().group_id}); await refreshHandoffs(); await refreshCheckout(); render(); }
        catch (error) { render(); showError(error); } finally { busy(false); }
    }
    async function history(more = false) {
        state.page = 6; busy(true);
        try { const data = await request('history', {group_id: group().group_id, cursor: more ? state.historyNext : null, limit: 30}); state.history = [...(more ? state.history : []), ...(data.events ?? [])]; state.historyNext = data.next_cursor ?? null; render(); }
        catch (error) { showError(error); } finally { busy(false); }
    }
    async function recover() {
        if (!state.pending) return;
        if (state.pending.kind === 'continuation') return await recoverContinuation();
        busy(true);
        try {
            const data = await request('journal', state.pending);
            if (data.state === 'COMMITTED') {
                const groupId = data.result?.group?.group_id ?? data.result?.group_id ?? data.group_id ?? state.pending.group_id;
                rememberPending(null); state.retryCommand = null;
                try {
                    if (groupId) applyDetail(await request('detail', {group_id: groupId}));
                    else throw new Error('Cal identificar el grup confirmat.');
                } catch (_) {
                    if (state.detail) state.detail.editor = {state: 'REVIEW', can_edit: false, reason: 'REFRESH_UNAVAILABLE'};
                    message('L’operació consta confirmada, però no es pot rellegir la situació actual. Torna a consultar el grup; l’editor queda bloquejat.', true);
                    render(); return;
                }
                if (state.detail) state.page = 2;
                message('L’operació consta confirmada al registre. S’ha recuperat la versió efectiva.');
            } else if (data.state === 'NOT_FOUND' || data.state === 'FAILED') {
                rememberPending(null); message(state.retryCommand ? 'El registre no mostra l’operació aplicada. Reprèn la mateixa petició amb el mateix identificador.' : 'El registre no mostra l’operació aplicada. Recarrega el grup i revisa els canvis abans de continuar.');
            } else message('L’operació continua pendent de conciliació. No repeteixis la confirmació.', true);
            render();
        } catch (error) { showError(error); } finally { busy(false); }
    }
    async function refreshAfterContinuation(action, groupId) {
        try { applyDetail(await request('detail', {group_id: groupId})); }
        catch (_) {
            if (state.detail) state.detail.editor = {state: 'REVIEW', can_edit: false, reason: 'REFRESH_UNAVAILABLE'};
            throw new Error('L’operació consta registrada, però no es pot rellegir el grup. L’editor queda bloquejat fins a una nova consulta.');
        }
        if (action.startsWith('association_')) { state.page = 3; await refreshAssociations(); }
        else { state.page = 5; await refreshHandoffs(); await refreshCheckout(); }
    }
    // A COMMITTED journal is historical evidence, not a new payment authorization.
    // Always re-read the current handoff/owner state before displaying success.
    function continuationNeedsReview(action, receipt) {
        if (!['payment_prepare','payment_verify','payment_consume'].includes(action)) return false;
        if (!Array.isArray(state.handoffs) || state.handoffError) return true;
        const handoffId = receipt?.handoff_id ?? receipt?.handoff?.handoff_id;
        if (typeof handoffId !== 'string' || !handoffId) return true;
        const row = state.handoffs.find(item => item.handoff_id === handoffId);
        if (!row || !['QUEUED','ACKNOWLEDGED'].includes(row.state)
            || row.stale_commercial_version === true || row.verification_state === 'REVIEW'
            || overlapsReviewedHandoff(row.enrollment_ids)) return true;
        if (action === 'payment_consume') {
            const owner = state.checkout?.handoffs?.find(item => item.handoff_id === handoffId);
            return !owner || owner.state !== 'OWNER_PREPARED' || owner.launch_review_required === true;
        }
        return false;
    }
    async function continuation(action, fields, successText, requestId = uuid()) {
        const economic = action === 'payment_consent' || action === 'payment_consume';
        const command = {group_id: group().group_id, group_version: group().commercial_version,
            ...(economic ? {} : {draft_id: draft()?.draft_id, draft_version: draft()?.draft_version ?? 0}),
            ...fields, request_id: requestId};
        busy(true);
        try {
            const result = await request(action, command, 'POST');
            if (action === 'payment_consent') state.consent = {enrollment_ids: command.enrollment_ids};
            rememberPending(null); state.retryCommand = null;
            try {
                await refreshAfterContinuation(action, command.group_id);
                const review = continuationNeedsReview(action, result);
                message(review ? 'La petició consta al registre, però la preparació econòmica requereix conciliació. No iniciïs cap pagament nou fins a verificar-ne l’estat actual.' : successText, review);
            }
            catch (error) { message(error.message, true); }
            render(); return result;
        } catch (error) {
            if (error.status === 0 || error.status >= 500) {
                state.retryCommand = {action, command, kind: 'continuation'};
                rememberPending({group_id: command.group_id, request_id: requestId, action, kind: 'continuation'});
            }
            if (error.status >= 400 && error.status < 500) {
                state.retryCommand = null;
                try { await refreshAfterContinuation(action, command.group_id); } catch (_) { /* Keep the operation error. */ }
            }
            showError(error); render(); throw error;
        } finally { busy(false); }
    }
    async function recoverContinuation() {
        const pending = state.pending;
        if (!pending) return;
        busy(true);
        try {
            const result = await request('continuation_journal', {group_id: pending.group_id, request_id: pending.request_id, original_action: pending.action});
            if (result.state === 'COMMITTED') {
                rememberPending(null); state.retryCommand = null;
                try {
                    await refreshAfterContinuation(pending.action, pending.group_id);
                    const review = continuationNeedsReview(pending.action, result.result);
                    message(review ? 'El registre conserva la petició original, però la preparació requereix conciliació. No s’ha autoritzat cap cobrament nou.' : 'L’operació consta registrada i s’ha recuperat el seu estat actual. Aquesta comprovació no acredita cap cobrament.', review);
                }
                catch (error) { message(error.message, true); }
            } else if (result.state === 'NOT_FOUND') {
                rememberPending(null);
                message(state.retryCommand ? 'El registre no mostra la petició aplicada. Reprèn la mateixa petició amb el seu identificador original.' : 'El registre no mostra la petició aplicada. Consulta el grup i les adscripcions o preparacions abans de continuar.');
            } else if (result.state === 'REVIEW' && result.retry_same_request_id === true) {
                const retry = state.retryCommand;
                if (retry?.kind === 'continuation' && retry.action === pending.action && retry.command.request_id === pending.request_id) {
                    rememberPending(null);
                    message('El circuit permet reprendre exactament la mateixa petició amb el seu identificador original. No s’ha enviat cap petició nova.');
                } else message('El circuit permet una represa amb el mateix identificador, però aquesta pestanya ja no conserva les dades originals. Mantén la petició pendent i revisa-la amb el circuit econòmic.', true);
            } else message('L’operació continua pendent de conciliació. No la repeteixis.', true);
            render();
        } catch (error) { showError(error); } finally { busy(false); }
    }
    document.addEventListener('click', async event => {
        const node = event.target.closest('button[data-action]');
        if (!node || node.disabled || state.busy) return;
        const [action, value] = node.dataset.action.split(':');
        try {
            if (action === 'page') {
                const page = Number(value); if (page === 3) return await associationPage(); if (page === 5) return await payment(); if (page === 6) return await history();
                state.page = page; state.enrollments = []; render(); return;
            }
            if (action === 'open') return await openGroup(value);
            if (action === 'create-page') { state.page = 1; state.enrollments = []; render(); return; }
            if (action === 'company') { state.company = state.companies[Number(value)]; state.selected = []; state.enrollments = []; render(); return; }
            if (action === 'select') { const line = state.enrollments.find(row => id(row) === Number(value)); if (line && !state.selected.some(row => id(row) === id(line))) state.selected.push(line); render(); return; }
            if (action === 'unselect') { state.selected = state.selected.filter(row => id(row) !== Number(value)); render(); return; }
            if (action === 'next') { state.cursors.push(state.cursor); state.cursor = state.next; return await loadSearch(); }
            if (action === 'previous') { state.cursor = state.cursors.pop() ?? null; return await loadSearch(); }
            if (action === 'members-page') return await associationPage();
            if (action === 'prices-page') { state.page = 4; render(); return; }
            if (action === 'payment-page' || action === 'load-payment') return await payment();
            if (action === 'load-associations') return await associationPage();
            if (action === 'load-handoffs') return await handoffRefresh();
            if (action === 'history-more') return await history(true);
            if (action === 'recover') return await recover();
            if (action === 'retry' && state.retryCommand) {
                const retry = state.retryCommand;
                return retry.kind === 'continuation'
                    ? await continuation(retry.action, retry.command, 'Operació recuperada amb el seu identificador original.', retry.command.request_id)
                    : await mutate(retry.action, retry.command, 'Operació recuperada amb el seu identificador original.', retry.command.request_id);
            }
            if (action === 'confirm-dialog') {
                if (!canEdit() || !draft()) return;
                document.getElementById('uc130-confirm-summary').innerHTML = previewHtml(); dialog.showModal(); return;
            }
            if (!canEdit()) return;
            if (action === 'association-resume') return await continuation('association_resume', {association_id: value}, 'Adscripció revisada. La matrícula es conserva i els canvis comercials continuen en esborrany fins a confirmar.');
            if (action === 'add' || action === 'remove') {
                const ids = enrollmentIds().filter(row => row !== Number(value)); if (action === 'add') ids.push(Number(value));
                if (!ids.length) throw new Error('El grup ha de conservar almenys una matrícula.');
                await mutate('stage', {enrollment_ids: ids}, 'Esborrany desat. La proposta de membres i preus s’ha actualitzat automàticament.');
            }
            if (action === 'recalculate') { await mutate('recalculate', {}, 'Proposta recalculada amb les fonts vigents. Els valors efectius es conserven.'); state.page = 4; render(); }
            if (action === 'discard') await mutate('discard', {}, 'Esborrany descartat. Els membres i imports efectius es conserven.');
        } catch (error) { if (!error.status) showError(error); }
    });
    dialog.addEventListener('close', async () => {
        if (dialog.returnValue !== 'confirm' || state.busy || !canEdit() || !draft()) return;
        try { await mutate('confirm', {payload_hash: draft().payload_hash, replace_agreement: true}, 'Composició i preus confirmats conjuntament.'); }
        catch (_) { /* mutate shows the typed error and journal recovery action. */ }
    });
    document.addEventListener('change', event => {
        const form = event.target.closest('#uc130-payment-prepare-form, #uc130-payment-consent-form');
        if (!form || event.target.name !== 'enrollment_ids') return;
        const effectiveIds = members().map(id);
        state.paymentSelection = new FormData(form).getAll('enrollment_ids').map(Number).filter(value => effectiveIds.includes(value));
        view.querySelectorAll('#uc130-payment-prepare-form, #uc130-payment-consent-form').forEach(paymentForm => {
            paymentForm.querySelectorAll('input[name="enrollment_ids"]').forEach(input => { input.checked = state.paymentSelection.includes(Number(input.value)); });
            const submit = paymentForm.querySelector('button');
            if (submit) submit.disabled = !state.paymentSelection.length || !!state.pending || !!state.retryCommand || !!draft();
        });
    });
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.id?.startsWith('uc130-') || form.closest('dialog')) return;
        event.preventDefault(); if (state.busy) return;
        const data = new FormData(form);
        try {
            if (form.id === 'uc130-association-form') {
                if (!canEdit()) return;
                const enrollmentId = Number(data.get('enrollment_id'));
                if (!Number.isSafeInteger(enrollmentId) || enrollmentId < 1 || enrollmentId > 2147483647) throw new Error('Introdueix l’ID original d’una matrícula vàlida.');
                return await continuation('association_register', {enrollment_id: enrollmentId}, 'Matrícula UC-107 registrada per reprendre’n l’adscripció comercial. No s’ha creat cap matrícula nova.');
            }
            if (form.id === 'uc130-payment-prepare-form') {
                if (state.pending || state.retryCommand || draft() || !(group().commercial_version > 0)) return;
                const effectiveIds = members().map(id);
                const selected = data.getAll('enrollment_ids').map(Number).filter(value => effectiveIds.includes(value));
                if (!selected.length) throw new Error('Selecciona almenys una matrícula de la versió comercial confirmada.');
                return await continuation('payment_prepare', {enrollment_ids: selected}, 'Preparació comercial registrada. El circuit econòmic encara l’ha de verificar; no s’ha creat cap cobrament.');
            }
            if (form.id === 'uc130-payment-consent-form') {
                if (state.pending || state.retryCommand || draft() || !(group().commercial_version > 0) || state.checkout?.enabled !== true) return;
                const effectiveIds = members().map(id);
                const selected = data.getAll('enrollment_ids').map(Number).filter(value => effectiveIds.includes(value));
                if (!selected.length || data.get('consent_confirmed') !== 'on') throw new Error('Selecciona les matrícules i confirma expressament les dades fiscals.');
                const billing = {};
                ['name','nif','address','cp','city','province','country','email','id_type','id_country'].forEach(field => {
                    const value = String(data.get('billing_' + field) ?? '').trim();
                    if (value) billing[field] = ['country','id_country'].includes(field) ? value.toUpperCase() : value;
                });
                return await continuation('payment_consent', {enrollment_ids: selected, billing,
                    payer: {name: String(data.get('payer_name') ?? '').trim(), document: String(data.get('payer_document') ?? '').trim()},
                    consent_confirmed: true}, 'Confirmació fiscal registrada. Pots preparar el pagament per a aquestes matrícules; encara no s’ha creat cap cobrament.');
            }
            if (form.dataset.ownerHandoff) {
                if (state.pending || state.retryCommand || state.checkout?.enabled !== true) return;
                const row = state.handoffs?.find(item => item.handoff_id === form.dataset.ownerHandoff && item.state === 'QUEUED' && item.commercial_version === group().commercial_version);
                if (!row || overlapsReviewedHandoff(row.enrollment_ids)
                    || state.checkout?.handoffs?.some(item => item.handoff_id === row.handoff_id
                        && (item.state === 'REVIEW' || item.launch_review_required === true))
                    || form.querySelector('fieldset')?.disabled) return;
                const requested = {};
                (row.enrollment_ids ?? []).forEach(value => {
                    const amount = String(data.get('requested_' + value) ?? '').trim();
                    if (amount) requested[String(value)] = positiveEuroCents(amount);
                });
                return await continuation('payment_consume', {handoff_id: row.handoff_id,
                    ...(Object.keys(requested).length ? {requested_cents: requested} : {})},
                    'El circuit econòmic ha creat o recuperat els intents i se n’ha actualitzat l’estat. Això no acredita cap cobrament.');
            }
            if (form.id === 'uc130-payment-verify-form') {
                if (state.pending || state.retryCommand) return;
                const handoffId = String(data.get('handoff_id') ?? ''), ownerIntent = String(data.get('owner_intent_uuid') ?? '').trim();
                if (!handoffId || !ownerIntent || ownerIntent.length > 64) throw new Error('Indica la preparació i l’UUID de l’intent econòmic existent.');
                const candidate = state.handoffs?.find(row => row.handoff_id === handoffId);
                if (!candidate || !['QUEUED','ACKNOWLEDGED'].includes(candidate.state)
                    || candidate.stale_commercial_version === true || candidate.verification_state === 'REVIEW'
                    || overlapsReviewedHandoff(candidate.enrollment_ids)) {
                    throw new Error('Aquesta preparació requereix conciliació. Actualitza la consulta abans de verificar cap intent.');
                }
                return await continuation('payment_verify', {handoff_id: handoffId, owner_intent_uuid: ownerIntent}, 'Comprovació registrada. Una instantània econòmica coincident no acredita cap pagament ni autoritza un càrrec.');
            }
            if (form.id === 'uc130-search-form') { state.query = String(data.get('query')).trim(); state.cursor = null; state.cursors = []; return await loadSearch(); }
            if (form.id === 'uc130-company-form') {
                busy(true); const result = await request('companies', {query: String(data.get('query')).trim(), limit: 20}); state.companies = result.companies ?? []; render();
                if (!state.companies.length) message('No s’ha trobat cap empresa o entitat per a aquesta cerca.'); return;
            }
            if (form.id === 'uc130-enrollment-form') {
                const companyReference = state.page === 1 ? state.company?.company_reference ?? state.company?.id : group().company_reference;
                busy(true); const result = await request('enrollments', {query: String(data.get('query')).trim(), company_reference: companyReference, group_id: state.page === 1 ? null : group().group_id, limit: 30});
                state.enrollments = result.enrollments ?? []; render(); if (!state.enrollments.length) message('No s’han trobat matrícules elegibles.'); return;
            }
            if (form.id === 'uc130-create-form') {
                if (!state.company || !state.selected.length || state.pending) return;
                const response = await mutate('create', {company_reference: state.company.company_reference ?? state.company.id,
                    label: String(data.get('label')).trim(), responsible_reference: String(data.get('responsible_reference')).trim(),
                    enrollment_ids: state.selected.map(id)}, 'Grup creat en esborrany. Revisa la proposta abans de confirmar-la.');
                if (response.group) { state.page = 4; state.selected = []; render(); } return;
            }
            if (form.id === 'uc130-agreement-form') {
                if (!canEdit()) return;
                const amount = String(data.get('amount')).trim();
                if (!/^\d{1,9}(?:[,.]\d{1,2})?$/.test(amount)) throw new Error('Introdueix un import en euros amb un màxim de dos decimals.');
                const [whole, fraction = ''] = amount.replace(',', '.').split('.');
                const amountCents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
                if (!Number.isSafeInteger(amountCents)) throw new Error('L’import és fora del rang permès.');
                const from = String(data.get('valid_from')), until = String(data.get('valid_until'));
                if (!from || !until || until <= from) throw new Error('La data final de vigència ha de ser posterior a la inicial.');
                await mutate('agreement', {id_insc: Number(data.get('id_insc')), cents: amountCents, reason: String(data.get('reason')).trim(),
                    valid_from: from, valid_until: until, replace_agreement: true}, 'Pacte incorporat a la proposta. El pacte vigent no canvia fins a confirmar.');
            }
        } catch (error) { if (error.status !== undefined) showError(error); else message(error.message, true); }
        finally { busy(false); }
    });
    try { const saved = JSON.parse(sessionStorage.getItem('uc130-pending-command') ?? 'null'); if (saved?.request_id && typeof saved.action === 'string') state.pending = saved; } catch (_) { /* Optional persistence only. */ }
    render(); loadSearch();
})();
