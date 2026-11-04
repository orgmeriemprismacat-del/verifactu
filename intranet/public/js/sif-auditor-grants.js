(() => {
    'use strict';
    const root = document.getElementById('uc035-grants');
    if (!root) return;
    const el = id => document.getElementById(id);
    const output = el('uc035-grant-result'), status = el('uc035-grant-status'), errorBox = el('uc035-grant-error');
    const secretPanel = el('uc035-grant-secret-panel'), revokePanel = el('uc035-grant-revoke-panel');
    const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const object = x => x !== null && typeof x === 'object' && !Array.isArray(x);
    const decimal = x => typeof x === 'string' && /^[1-9][0-9]{0,18}$/.test(x)
        && (x.length < 19 || x <= '9223372036854775807');
    const text = (x, max) => typeof x === 'string' && x.trim() !== '' && Array.from(x).length <= max && !/\p{Cc}/u.test(x);
    const token = x => typeof x === 'string' && /^[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048]$/.test(x);
    const esc = x => String(x == null ? '—' : x).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const canonical = x => JSON.stringify((function sort(v) {
        if (Array.isArray(v)) return v.map(sort);
        return object(v) ? Object.fromEntries(Object.keys(v).sort().map(k => [k, sort(v[k])])) : v;
    })(x));
    const unavailable = 'No s’ha pogut confirmar la gestió de l’accés temporal.';
    const recovery = 'Si has intentat crear una concessió, consulta la llista i revoca-la si cal abans de tornar-la a emetre; el secret no es pot recuperar.';
    const fail = () => { throw new Error(unavailable); };
    let generation = 0, controller = null, commands = [], revoking = null, creating = false, needsReview = false;
    const limit = () => Number(el('uc035-grant-limit').value || 25);

    function clearSecret() {
        el('uc035-grant-secret').value = ''; el('uc035-grant-created-id').value = ''; secretPanel.hidden = true;
    }
    function createState() { el('uc035-grant-create').disabled = creating || needsReview; }
    function cancel(clear = true) {
        ++generation;
        if (creating) needsReview = true;
        creating = false; createState();
        if (controller) controller.abort(); controller = null;
        root.setAttribute('aria-busy', 'false'); clearSecret();
        errorBox.hidden = true; errorBox.textContent = '';
        revoking = null; revokePanel.hidden = true;
        if (clear) { commands = []; output.innerHTML = ''; output.hidden = true; }
    }
    function validDate(value) {
        if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)) return false;
        const date = new Date(value);
        return !Number.isNaN(date.valueOf()) && date.toISOString() === value.slice(0, -1) + '.000Z';
    }
    function inputDate(value) {
        const date = value.length === 16 ? value + ':00Z' : value + 'Z';
        return validDate(date) ? date : null;
    }
    function assertGrant(grant) {
        const fields = ['grant_id','version','beneficiary_actor_id','granted_by','invoice_uuids','can_export','valid_from',
            'valid_until','status','reason','created_at','revoked_at','revoked_by','revoke_reason'];
        if (!object(grant) || canonical(Object.keys(grant).sort()) !== canonical(fields.sort())
            || !uuid.test(grant.grant_id || '') || !decimal(grant.version)
            || !text(grant.beneficiary_actor_id,120) || !text(grant.granted_by,120) || !text(grant.reason,240)
            || !Array.isArray(grant.invoice_uuids) || grant.invoice_uuids.length < 1 || grant.invoice_uuids.length > 100
            || grant.invoice_uuids.some(x => typeof x !== 'string' || !uuid.test(x) || x !== x.toLowerCase())
            || new Set(grant.invoice_uuids).size !== grant.invoice_uuids.length || typeof grant.can_export !== 'boolean'
            || !validDate(grant.valid_from) || !validDate(grant.valid_until) || grant.valid_from >= grant.valid_until
            || !['ACTIVE','SCHEDULED','EXPIRED','REVOKED'].includes(grant.status) || typeof grant.created_at !== 'string'
            || ['revoked_at','revoked_by','revoke_reason'].some(k => grant[k] !== null && typeof grant[k] !== 'string')) fail();
    }
    function assertEvent(row) {
        const fields = ['event_id','uuid_event','request_id','actor_id','actor_role','action','result','resource_type','resource_id','read_selection','occurred_at'];
        if (!object(row) || canonical(Object.keys(row).sort()) !== canonical(fields.sort()) || !decimal(row.event_id)
            || ['uuid_event','request_id'].some(k => row[k] !== null && (typeof row[k] !== 'string' || !uuid.test(row[k])))
            || ['actor_id','actor_role','action','result','resource_type','resource_id','occurred_at'].some(k => row[k] !== null && typeof row[k] !== 'string')
            || !object(row.read_selection) || !Array.isArray(row.read_selection.record_ids) || !row.read_selection.record_ids.every(decimal)
            || row.read_selection.record_ids.length > 1000 || !Array.isArray(row.read_selection.invoice_uuids)
            || row.read_selection.invoice_uuids.length > 1000 || !row.read_selection.invoice_uuids.every(x => typeof x === 'string' && uuid.test(x))
            || Object.keys(row.read_selection).some(k => !['record_ids','invoice_uuids'].includes(k))) fail();
    }
    function assertResponse(data, query) {
        if (!object(data) || data.contract_version !== 'uc035.grant.v1' || data.operation !== query.action
            || typeof data.audit_event_uuid !== 'string' || !uuid.test(data.audit_event_uuid)) fail();
        const allowed = ['contract_version','operation','audit_event_uuid', ...({create:['grant','token'],revoke:['grant','changed'],
            list:['grants','page'],activity:['grant_id','events','page']}[query.action] || [])];
        if (Object.keys(data).some(k => !allowed.includes(k))) fail();
        if (query.action === 'create' || query.action === 'revoke') {
            assertGrant(data.grant);
            if (query.action === 'create') {
                if (!token(data.token)) fail();
                for (const key of ['beneficiary_actor_id','invoice_uuids','valid_from','valid_until','can_export','reason']) {
                    if (canonical(data.grant[key]) !== canonical(query[key])) fail();
                }
            } else if (data.grant.grant_id !== query.grant_id || typeof data.changed !== 'boolean' || data.grant.status !== 'REVOKED') fail();
            return;
        }
        const page = data.page;
        if (!object(page) || typeof page.has_more !== 'boolean' || page.limit !== query.limit) fail();
        if (query.action === 'list') {
            if (!Array.isArray(data.grants) || data.grants.length > query.limit
                || !Object.hasOwn(page,'next_after_grant_id') || page.has_more !== (page.next_after_grant_id !== null)) fail();
            for (const grant of data.grants) {
                assertGrant(grant);
                if (query.beneficiary_actor_id && grant.beneficiary_actor_id !== query.beneficiary_actor_id) fail();
            }
            if (page.has_more && (!uuid.test(page.next_after_grant_id || '') || data.grants.at(-1)?.grant_id !== page.next_after_grant_id)) fail();
        } else if (query.action === 'activity') {
            if (data.grant_id !== query.grant_id || !Array.isArray(data.events) || data.events.length > query.limit
                || !Object.hasOwn(page,'next_after_event_id') || page.has_more !== (page.next_after_event_id !== null)
                || page.consistency !== 'APPEND_ONLY_LIVE_JOURNAL' || page.timezone !== 'STORED_DATETIME_NO_OFFSET') fail();
            data.events.forEach(assertEvent);
            if (page.has_more && (!decimal(page.next_after_event_id) || data.events.at(-1)?.event_id !== page.next_after_event_id)) fail();
        } else fail();
    }
    const fact = (label,value) => '<dl><dt>' + esc(label) + '</dt><dd><code>' + esc(value) + '</code></dd></dl>';
    function button(label, command) {
        commands.push(command);
        return '<button type="button" class="secondary" data-grant-command="' + (commands.length-1) + '">' + esc(label) + '</button>';
    }
    function grantHtml(grant) {
        let html = '<section class="panel"><h2>Concessió ' + esc(grant.grant_id) + '</h2><div class="facts">'
            + fact('Beneficiari',grant.beneficiary_actor_id) + fact('Concedida per',grant.granted_by)
            + fact('Estat',grant.status) + fact('Versió',grant.version) + fact('Lectura','Factures seleccionades')
            + fact('Exportació',grant.can_export ? 'Autoritzada' : 'No autoritzada') + fact('Inici UTC',grant.valid_from)
            + fact('Final UTC exclusiu',grant.valid_until) + fact('Motiu',grant.reason) + fact('Creació UTC',grant.created_at) + '</div>'
            + '<h3>Factures autoritzades</h3><ul>' + grant.invoice_uuids.map(x => '<li><code>' + esc(x) + '</code></li>').join('') + '</ul>';
        if (grant.status === 'REVOKED') html += '<div class="facts">' + fact('Revocació UTC',grant.revoked_at)
            + fact('Revocada per',grant.revoked_by) + fact('Motiu de revocació',grant.revoke_reason) + '</div>';
        html += '<div class="record-actions">' + button('Activitat d’aquesta concessió',{action:'activity',grant_id:grant.grant_id,limit:limit()});
        if (grant.status !== 'REVOKED') html += button('Preparar revocació',{action:'prepare_revoke',grant_id:grant.grant_id,expected_version:grant.version});
        return html + '</div></section>';
    }
    function render(data, query) {
        commands = [];
        let html = '<p>Event d’aquesta operació: <code>' + esc(data.audit_event_uuid) + '</code>.</p>';
        if (data.grant) return html + grantHtml(data.grant);
        if (query.action === 'list') {
            html += '<h2>Concessions consultades</h2><p>Estat calculat en el moment de la consulta; la vigència i la revocació es tornen a comprovar en cada ús.</p>';
            if (!data.grants.length) html += '<p>No hi ha concessions en aquesta pàgina.</p>';
            html += data.grants.map(grantHtml).join('');
            if (data.page.has_more) html += button('Pàgina següent de concessions',{...query,after_grant_id:data.page.next_after_grant_id});
        } else {
            html += '<h2>Activitat de la concessió ' + esc(data.grant_id) + '</h2><p>Diari viu, paginat per ID. Les dates són les desades, sense offset de fus horari. Una consulta denegada no acredita accés a les dades.</p>';
            if (!data.events.length) html += '<p>No hi ha esdeveniments en aquesta pàgina.</p>';
            for (const row of data.events) html += '<section class="panel"><h3>Event ' + esc(row.event_id) + '</h3><div class="facts">'
                + fact('Actor',row.actor_id) + fact('Rol',row.actor_role) + fact('Acció',row.action) + fact('Resultat',row.result)
                + fact('Recurs',row.resource_type) + fact('ID recurs',row.resource_id) + fact('Data desada',row.occurred_at)
                + fact('UUID event',row.uuid_event) + fact('Petició',row.request_id) + '</div><p>Registres consultats: <code>'
                + esc(row.read_selection.record_ids.join(', ') || '—') + '</code></p><p>Factures consultades: <code>'
                + esc(row.read_selection.invoice_uuids.join(', ') || '—') + '</code></p></section>';
            if (data.page.has_more) html += button('Pàgina següent d’activitat',{...query,after_event_id:data.page.next_after_event_id});
        }
        if (!data.page.has_more) html += '<p>Final d’aquesta selecció.</p>';
        return html;
    }
    function message(code) {
        return ({401:'La sessió ha caducat. Torna a iniciar sessió.',403:'No tens permís per a l’operació o el compte auditor no és vàlid.',
            404:'No s’ha trobat la concessió o alguna factura.',409:'La concessió ja existeix o la versió ha canviat. Consulta la llista actual abans de continuar.',
            422:'Revisa el compte, els UUID, les dates UTC, la durada i el motiu.'})[code] || unavailable;
    }
    async function run(query) {
        if (query.action === 'create' && (creating || needsReview)) return;
        cancel(); const version = generation;
        const active = new AbortController(); controller = active;
        creating = query.action === 'create'; createState();
        root.setAttribute('aria-busy','true'); status.textContent = 'Esperant confirmació de la gestió…';
        const timer = setTimeout(() => active.abort(),30000);
        try {
            const response = await fetch('/intranet-dev/ajax/sif/sifFiscalAuditGrant.php',{method:'POST',credentials:'same-origin',signal:active.signal,
                headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':root.dataset.csrf || ''},body:JSON.stringify(query)});
            if (version !== generation) return;
            if (!response.ok) throw new Error(message(response.status));
            const body = await response.json(); if (version !== generation) return;
            if (!object(body) || body.ok !== true) fail();
            assertResponse(body.data,query);
            output.innerHTML = render(body.data,query); output.hidden = false;
            if (query.action === 'create') {
                el('uc035-grant-created-id').value = body.data.grant.grant_id;
                el('uc035-grant-secret').value = body.data.token; secretPanel.hidden = false;
                status.textContent = 'Concessió creada i auditada. La credencial només es mostra aquesta vegada.';
                el('uc035-grant-secret').focus();
            } else {
                if (query.action === 'list') needsReview = false;
                status.textContent = query.action === 'revoke' ? 'Revocació confirmada. Les consultes posteriors revaliden l’accés.' : 'Consulta d’accessos completada.';
                output.focus();
            }
        } catch (error) {
            if (version !== generation) return;
            clearSecret(); output.hidden = true; output.innerHTML = ''; commands = [];
            if (query.action === 'create') needsReview = true;
            status.textContent = '';
            errorBox.textContent = (error instanceof Error && [unavailable,...[401,403,404,409,422].map(message)].includes(error.message)
                ? error.message : unavailable) + (query.action === 'create' ? ' ' + recovery : '');
            errorBox.hidden = false;
        } finally {
            clearTimeout(timer);
            if (version === generation) { creating = false; controller = null; createState(); root.setAttribute('aria-busy','false'); }
        }
    }
    function invalid(field,message) {
        const prepared = field.id === 'uc035-grant-revoke-reason' ? revoking : null;
        cancel(false);
        if (prepared) { revoking = prepared; revokePanel.hidden = false; }
        status.textContent = ''; errorBox.textContent = message; errorBox.hidden = false;
        field.setAttribute('aria-invalid','true'); field.setAttribute('aria-describedby','uc035-grant-error'); field.focus();
    }
    function resetValidity() {
        for (const id of ['uc035-grant-beneficiary','uc035-grant-invoices','uc035-grant-from','uc035-grant-until','uc035-grant-reason','uc035-grant-filter','uc035-grant-revoke-reason']) {
            el(id).removeAttribute('aria-invalid'); el(id).removeAttribute('aria-describedby');
        }
        for (const id of ['uc035-grant-from','uc035-grant-until']) el(id).setAttribute('aria-describedby','uc035-grant-time-help');
    }
    el('uc035-grant-create-form').addEventListener('submit',event => {
        event.preventDefault(); resetValidity(); if (creating || needsReview) return;
        const actor = el('uc035-grant-beneficiary').value.trim(), reason = el('uc035-grant-reason').value.trim();
        const invoices = el('uc035-grant-invoices').value.trim().split(/\s+/).filter(Boolean).map(x => x.toLowerCase()).sort();
        const from = inputDate(el('uc035-grant-from').value), until = inputDate(el('uc035-grant-until').value);
        if (!text(actor,120)) return invalid(el('uc035-grant-beneficiary'),'Introdueix l’usuari exacte del compte auditor.');
        if (invoices.length < 1 || invoices.length > 100 || invoices.some(x => !uuid.test(x)) || new Set(invoices).size !== invoices.length)
            return invalid(el('uc035-grant-invoices'),'Indica entre 1 i 100 UUID vàlids, sense duplicats.');
        if (!from) return invalid(el('uc035-grant-from'),'Introdueix la data i hora inicials en UTC.');
        if (!until || until <= from) return invalid(el('uc035-grant-until'),'El final UTC ha de ser posterior a l’inici.');
        if (!text(reason,240)) return invalid(el('uc035-grant-reason'),'Indica un motiu d’entre 1 i 240 caràcters.');
        void run({action:'create',beneficiary_actor_id:actor,invoice_uuids:invoices,valid_from:from,valid_until:until,
            can_export:el('uc035-grant-export').checked,reason});
    });
    el('uc035-grant-list-form').addEventListener('submit',event => {
        event.preventDefault(); resetValidity(); const actor = el('uc035-grant-filter').value.trim();
        if (actor && !text(actor,120)) return invalid(el('uc035-grant-filter'),'Revisa el compte beneficiari.');
        void run({action:'list',...(actor ? {beneficiary_actor_id:actor} : {}),limit:limit()});
    });
    el('uc035-grant-revoke-form').addEventListener('submit',event => {
        event.preventDefault(); resetValidity(); if (!revoking) return;
        const reason = el('uc035-grant-revoke-reason').value.trim();
        if (!text(reason,240)) return invalid(el('uc035-grant-revoke-reason'),'Indica un motiu de revocació d’entre 1 i 240 caràcters.');
        void run({action:'revoke',grant_id:revoking.grant_id,expected_version:revoking.expected_version,reason});
    });
    output.addEventListener('click',event => {
        const button = event.target.closest('button[data-grant-command]');
        if (!button || !output.contains(button)) return;
        const command = commands[Number(button.dataset.grantCommand)]; if (!command) return;
        if (command.action === 'prepare_revoke') {
            cancel(false); revoking = {...command}; revokePanel.hidden = false;
            el('uc035-grant-revoke-description').textContent = 'Concessió ' + command.grant_id + ', versió ' + command.expected_version + '. La revocació retira l’accés en totes les sessions.';
            el('uc035-grant-revoke-reason').value = ''; el('uc035-grant-revoke-reason').focus();
        } else void run({...command});
    });
    el('uc035-grant-secret-close').addEventListener('click',() => { clearSecret(); status.textContent = 'Credencial esborrada de la pàgina; no es pot recuperar.'; });
    el('uc035-grant-close').addEventListener('click',() => { cancel(); status.textContent = 'Vista tancada.' + (needsReview ? ' ' + recovery : ''); });
    window.addEventListener('pagehide',() => cancel());
})();
