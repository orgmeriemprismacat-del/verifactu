/* FAC-028: no automatic mutation retries, no HTML from AJAX, no direct ledger or SMTP. */
(function () {
    'use strict';
    const root = document.getElementById('uc012-defaulters');
    if (!root) return;
    const get = id => document.getElementById(id);
    const sections = [...root.querySelectorAll('[data-category]')];
    const pages = new Map(sections.map(s => [s.dataset.category, 1]));
    const detail = get('morosos-detail');
    const prepare = get('morosos-prepare');
    const form = get('morosos-receipt');
    const status = get('morosos-status');
    const summary = get('morosos-summary');
    const outcome = get('morosos-action-result');
    const notice = get('morosos-notice');
    let noticeId = null;
    let active = null, busy = false, generation = 0, selection = 0;
    async function request(body) {
        const res = await fetch('/ajax/facturacio/uc012Morosos.php', {
            method:'POST', credentials:'same-origin', cache:'no-store',
            headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':root.dataset.csrf},
            body:JSON.stringify(body)
        });
        if (!(res.headers.get('content-type') || '').toLowerCase().includes('application/json')) throw Error('Resposta no confirmada');
        const json = await res.json();
        if (!json || typeof json !== 'object') throw Error('Resposta no confirmada');
        if (!res.ok || json.ok !== true) {
            const error = Error(json.status === 'RECONCILIATION_REQUIRED'
                ? 'Cobrament a revisar: conciliació pendent. No el tornis a registrar.'
                : 'Operació no confirmada. Revisa l’estat o el permís abans de repetir.');
            throw error;
        }
        return json;
    }
    function cell(tr, value) {
        const td = document.createElement('td');
        td.textContent = value == null || value === '' ? '—' : String(value);
        tr.append(td); return td;
    }
    function money(value) { return value == null ? '—' : String(value) + ' €'; }
    function closeDetail() {
        active = null; noticeId = null; notice.hidden=true; selection++; detail.hidden = true; prepare.disabled = true; form.hidden = true; form.reset();
    }
    function render(section, data) {
        const tbody = section.querySelector('tbody');
        tbody.replaceChildren();
        for (const row of data.rows) {
            const tr = document.createElement('tr');
            cell(tr, [row.year,row.month,row.course,'ID '+row.id].join(' · '));
            cell(tr, [row.name,row.surname,row.dni,row.email].filter(Boolean).join(' · '));
            const contact = row.legacy_contact;
            cell(tr, [row.payer_type,row.entity,contact?.company,contact?.name,contact?.surname,contact?.email,
                row.enrollment_type === 'G' || row.enrollment_type === 'P' ? 'IDPAG '+row.idpag : '',
                row.payer_type !== 'INDIVIDUAL' && !contact ? 'Responsable no acreditat' : ''].filter(Boolean).join(' · '));
            cell(tr,row.certificate == null || row.certificate === '' ? 'Sense certificat' : 'Amb certificat');
            cell(tr,money(row.due)); cell(tr,money(row.paid)); cell(tr,money(row.pending));
            cell(tr,[row.last_notice || 'Sense data', row.next_legacy_notice ? 'A partir de '+row.next_legacy_notice : 'Revisió necessària'].join(' · '));
            cell(tr,[row.claim_notes,row.payment_notes].filter(Boolean).join(' · '));
            const td = cell(tr,''); td.textContent='';
            const btn = document.createElement('button'); btn.type='button'; btn.className='btn btn-outline-primary btn-sm';
            btn.textContent='Verificar al SIF'; btn.addEventListener('click',()=>preview(row)); td.append(btn);
            tbody.append(tr);
        }
        section.querySelector('.morosos-count').textContent = data.rows.length ? 'Pàgina '+pages.get(section.dataset.category)+' · '+data.rows.length+' registres' : 'No hi ha resultats.';
        section.querySelector('.morosos-prev').disabled = pages.get(section.dataset.category) === 1;
        section.querySelector('.morosos-next').disabled = !data.has_more;
        const entities = section.querySelector('.morosos-entities');
        if (entities) {
            entities.replaceChildren();
            for (const entity of data.entities) {
                const tr=document.createElement('tr'); cell(tr,entity.entity); cell(tr,entity.enrollments); cell(tr,money(entity.pending)); entities.append(tr);
            }
        }
    }
    async function list(section, epoch) {
        const category=section.dataset.category;
        section.querySelector('.morosos-count').textContent='Carregant…';
        section.querySelector('tbody').replaceChildren();
        section.querySelector('.morosos-prev').disabled=true; section.querySelector('.morosos-next').disabled=true;
        const entities=section.querySelector('.morosos-entities'); if (entities) entities.replaceChildren();
        try {
            const data=await request({action:'list',category,search:get('morosos-search').value,sort:get('morosos-sort').value,page:pages.get(category)});
            if (generation === epoch) render(section,data);
        } catch(e) { if (generation===epoch) section.querySelector('.morosos-count').textContent=e.message; }
    }
    async function refresh() {
        if (busy) return;
        closeDetail(); const epoch=++generation; status.textContent='Actualitzant llistes…';
        await Promise.all(sections.map(s=>list(s,epoch)));
        if (generation===epoch) status.textContent='Consulta completada. Revisa el resultat de cada llista.';
    }
    const explanations={
        SHARED_SCOPE_REVIEW:'Àmbit compartit no verificat: revisa el pagador, l’enllaç vigent i els saldos al circuit de pagaments compartits.',
        PAYER_CHANGED:'Identitat del reclamant o pagador ha canviat: requereix revisió.',
        EXTENSION_UNVERIFIED:'No es pot descartar una pròrroga o excepció activa.',
        PAYER_REVIEW:'No hi ha prova suficient del pagador actual.',
        NOTICE_PENDING_REVIEW:'Ja hi ha una reclamació pendent de lliurament o conciliació.',
        PREVIOUS_NOTICE_REQUIRED:'No consta una reclamació anterior.',
        REPEAT_WINDOW_NOT_REACHED:'Encara no ha vençut el termini de reiteració.',
        REPEAT_WINDOW_REACHED:'Termini de reiteració assolit.'
    };
    async function preview(row) {
        if (busy) return;
        closeDetail(); const token=++selection;
        detail.hidden=false; get('morosos-detail-title').focus();
        summary.textContent='Verificant inscripció '+row.id+'…'; outcome.textContent='';
        try {
            const data=await request({action:'preview',id:row.id,category:row.category});
            if (token!==selection) return;
            if (data.status!=='PREVIEW'||String(data.id)!==String(row.id)||data.category!==row.category||
                !/^[a-f0-9]{64}$/.test(data.fingerprint)) throw Error('Resposta SIF no verificable');
            active={id:row.id,category:row.category,fingerprint:data.fingerprint};
            summary.textContent='Inscripció '+row.id+' · WEB: '+money(data.pending)+' pendent · SIF factura: '+money(data.fiscal_pending)
                +' · Expedient: '+(data.case_state||'no obert')+' · '+(explanations[data.reason]||data.reason)
                +(data.next_action_at?' · Següent acció: '+data.next_action_at:'');
            get('morosos-shared-route').href=/^[a-f0-9-]{36}$/.test(data.shared_invoice_uuid||'')
                ? '/alumnes-pagaments-compartits.php?uuid_factura='+encodeURIComponent(data.shared_invoice_uuid)
                : '/alumnes-pagaments-compartits.php';
            noticeId=data.notification?.uuid || null;
            notice.hidden=root.dataset.write!=='1'||data.notification?.status!=='PENDING'||!noticeId;
            prepare.disabled=root.dataset.write!=='1'||data.can_prepare!==true;
            form.hidden=root.dataset.write!=='1'||data.can_register!==true;
        } catch(e) {
            if (token===selection) summary.textContent=e.message+' El saldo WEB no acredita el saldo fiscal.';
        }
    }
    async function mutate(action,extra={}) {
        if (busy||!active) return;
        const snapshot=active; busy=true; prepare.disabled=true;
        form.querySelector('button').disabled=true;
        outcome.textContent='Pendent de confirmació SIF…';
        try {
            const result=await request({action,...snapshot,confirmed:true,...extra});
            if (action==='prepare') {
                outcome.textContent=result.status==='QUEUED' && result.event?.result==='REQUESTED' && result.notification?.uuid_notification
                    ? 'Reclamació preparada a la cua SIF (no enviada). Notificació: '+result.notification.uuid_notification
                    : 'No consta una nova reclamació preparada. Revisa l’expedient: '+(result.reason||'REVIEW_REQUIRED');
            } else {
                outcome.textContent=result.status==='REGISTERED' && result.payment_id
                    ? 'Cobrament confirmat: '+result.payment_id+' · WEB: '+result.projection+(result.case_closed?' · Expedient tancat':'')
                    : 'Resultat no confirmat; cal conciliació.';
            }
        } catch(e) { outcome.textContent=e.message; }
        finally {
            busy=false; active=null; form.reset(); form.hidden=true; form.querySelector('button').disabled=false;
            // Do not automatically replay mutations. Refresh visible balances only.
            const epoch=++generation; await Promise.all(sections.map(s=>list(s,epoch)));
        }
    }
    const noticeStatus = value => ({
        READY:'Avís verificat. No s’ha enviat.',
        QA_ACCEPTED_PROJECTED:'Acceptació QA i projecció DEV confirmades. No és enviament a l’alumne.',
        ACCEPTED_UNPROJECTED_REVIEW:'Acceptació QA confirmada; projecció pendent. Concilia la notificació.',
        ACCEPTED_UNRECORDED_REVIEW:'Acceptació confirmada; registre pendent. Concilia la notificació.',
        AMBIGUOUS_REVIEW:'Resultat del lliurament desconegut. No tornis a enviar.',
        FAILED_PRE_SEND:'Error abans de SMTP. Cal revisió abans de reintentar.',
        SENDING:'Lliurament pendent de conciliació; no reenvïis.',
        SENT:'Avís ja acceptat. No s’ha reenviat.',
        COPY_READY:'Còpia de Gestió verificada, no enviada.',
        COPY_SENT:'Còpia independent acceptada a QA.',
        COPY_SENDING:'Còpia en lliurament incert; no reenviïs.',
        COPY_AMBIGUOUS_REVIEW:'Acceptació de la còpia desconeguda; cal conciliació.',
        COPY_FAILED:'Còpia fallida; cal revisió.',
        COPY_CANCELLED:'Còpia cancel·lada; cal revisió.',
        COPY_CONTENT_CHANGED_REVIEW:'No es pot reproduir exactament el missatge original.',
        COPY_MISSING_REVIEW:'Avís anterior sense evidència d’arxiu; cal revisió.',
        COPY_REVIEW_REQUIRED:'Còpia pendent de revisió.'
    })[value] || value;
    async function deliver(mode,uuid,target) {
        if (busy||!uuid||!window.confirm(['send_qa','copy_send_qa'].includes(mode)?'Confirmes el lliurament exclusiu a QA?':'Confirmes aquesta verificació sense enviar?')) return;
        busy=true;
        try {
            const result=await request({action:'deliver',uuid_notification:uuid,mode,confirmed:true});
            target.textContent=noticeStatus(result.status)+(result.copy_status?' · '+noticeStatus(result.copy_status):'');
            if (mode!=='dry_run') notice.hidden=true;
        } catch(e) { target.textContent=e.message; }
        finally { busy=false; }
    }
    get('morosos-dry-run').addEventListener('click',()=>deliver('dry_run',noticeId,outcome));
    get('morosos-send-qa')?.addEventListener('click',()=>deliver('send_qa',noticeId,outcome));
    get('morosos-notice-reconcile')?.addEventListener('submit',e=>{
        e.preventDefault(); deliver('reconcile',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result'));
    });
    get('morosos-copy-check')?.addEventListener('click',()=>deliver('copy_dry_run',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result')));
    get('morosos-copy-send')?.addEventListener('click',()=>deliver('copy_send_qa',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result')));
    get('morosos-reconcile')?.addEventListener('submit',async e=>{
        e.preventDefault();
        if (busy || !window.confirm('Confirma que el cobrament ja existeix i vols recuperar-lo, sense cap moviment nou.')) return;
        busy=true;
        const result=get('morosos-reconcile-result');
        try {
            const data=await request({action:'reconcile_receipt',confirmed:true,id:Number(get('morosos-reconcile-id').value),
                scope:get('morosos-reconcile-scope').value,receipt:get('morosos-reconcile-ref').value.trim(),amount:get('morosos-reconcile-amount').value.replace(',','.')});
            result.textContent='Conciliació confirmada: '+data.payment_id;
        } catch(err) { result.textContent=err.message; }
        finally { busy=false; }
    });
    get('morosos-filters').addEventListener('submit',e=>{e.preventDefault(); sections.forEach(s=>pages.set(s.dataset.category,1)); refresh();});
    for (const s of sections) for (const [selector,delta] of [['.morosos-prev',-1],['.morosos-next',1]]) {
        s.querySelector(selector).addEventListener('click',()=>{if(busy)return;pages.set(s.dataset.category,Math.max(1,pages.get(s.dataset.category)+delta));refresh();});
    }
    prepare.addEventListener('click',()=>{if (!prepare.disabled && window.confirm('Preparar la reclamació a la cua SIF, sense enviar correu?')) mutate('prepare');});
    form.addEventListener('submit',e=>{e.preventDefault(); if(form.hidden||!form.reportValidity()||!get('morosos-confirm').checked)return;
        mutate('register',{amount:get('morosos-amount').value.replace(',','.'),receipt:get('morosos-reference').value.trim(),movement_date:get('morosos-movement').value});
    });
    refresh();
})();
