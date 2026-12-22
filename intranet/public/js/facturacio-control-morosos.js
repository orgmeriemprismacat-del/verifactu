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
    const batchApi=window.Uc012DefaulterBatch;
    const batches=new Map(sections.map(s=>[s,{selected:new Map(),verified:[],prepared:[]}]));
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
    function batchControls(section) {
        const panel=section.querySelector('.morosos-batch');
        if (!panel) return;
        const state=batches.get(section);
        const checked=section.querySelectorAll('input.morosos-batch-row');
        for (const input of checked) input.disabled=busy||!batchApi;
        panel.querySelector('.morosos-batch-select').disabled=busy||!batchApi||!checked.length;
        panel.querySelector('.morosos-batch-clear').disabled=busy||!state.selected.size;
        panel.querySelector('.morosos-batch-verify').disabled=busy||!batchApi||!state.selected.size;
        panel.querySelector('.morosos-batch-prepare').disabled=busy||!state.verified.some(row=>row.reason==='ELIGIBLE');
        const delivery=panel.querySelector('.morosos-batch-deliver');
        if (delivery) delivery.disabled=busy||!state.prepared.some(row=>['QUEUED','EXISTING_PENDING'].includes(row.reason));
    }
    function clearBatch(section) {
        const state=batches.get(section);
        state.selected.clear(); state.verified=[]; state.prepared=[];
        batchControls(section);
    }
    function invalidateBatch(section) {
        const state=batches.get(section);
        state.verified=[]; state.prepared=[];
        const summary=section.querySelector('.morosos-batch-summary');
        if (summary) summary.textContent=state.selected.size+' seleccionades · cal verificar la selecció.';
        batchControls(section);
    }
    function mark(section,row,input) {
        if (busy) return;
        const state=batches.get(section);
        if (input.checked) state.selected.set(String(row.id),{id:String(row.id),category:row.category});
        else state.selected.delete(String(row.id));
        invalidateBatch(section);
    }
    function appendBatchResult(section,phase,item,snap) {
        const li=document.createElement('li');
        const label=phase==='Verificació'?(item.reason==='ELIGIBLE'?'Elegible':item.reason==='EXISTING_PENDING'?'Cua existent; es revalida abans del lliurament':explanations[item.reason]||item.reason)
            :phase==='Preparació'?(item.reason==='QUEUED'?'A la cua SIF (no enviada)':item.reason==='NOT_QUEUED'?'No consta una nova cua':item.reason)
            :noticeStatus(item.reason);
        li.textContent='ID '+item.id+' · '+phase+': '+label+
            (item.uuid?' · Notificació '+item.uuid:'')+(item.copy_status?' · '+noticeStatus(item.copy_status):'')+
            (item.state==='ambiguous'?' · Resultat no confirmat; revisió necessària.':'');
        section.querySelector('.morosos-batch-results').append(li);
        section.querySelector('.morosos-batch-summary').textContent=phase+': '+snap.settled+'/'+snap.total+
            ' · Confirmades '+snap.confirmed.length+' · No elegibles/rebutjades '+snap.rejected.length+' · A revisar '+snap.ambiguous.length;
    }
    function syncBusy() {
        for (const section of sections) batchControls(section);
    }
    async function batchAction(section,phase) {
        if (busy||!batchApi||root.dataset.write!=='1') return;
        const state=batches.get(section);
        if (phase==='Verificació'&&!state.selected.size) return;
        if (phase==='Preparació'&&(!state.verified.some(row=>row.reason==='ELIGIBLE')||
            !window.confirm('Prepara només les reclamacions verificades, sense enviar correu?'))) return;
        if (phase==='Lliurament QA'&&(!state.prepared.some(row=>['QUEUED','EXISTING_PENDING'].includes(row.reason))||
            !window.confirm('Lliura exclusivament a QA les reclamacions preparades?'))) return;
        closeDetail(); busy=true; syncBusy();
        const report=(item,snap)=>appendBatchResult(section,phase,item,snap);
        const summary=section.querySelector('.morosos-batch-summary');
        try {
            if (phase==='Verificació') {
                state.verified=[]; state.prepared=[];
                section.querySelector('.morosos-batch-results').replaceChildren();
                state.verified=(await batchApi.verify([...state.selected.values()],request,report)).results;
                state.prepared=state.verified.filter(row=>row.reason==='EXISTING_PENDING');
            } else if (phase==='Preparació') {
                const verified=state.verified,existing=state.prepared; state.verified=[];
                state.prepared=[...existing,...(await batchApi.prepare(verified,request,report)).results];
            } else {
                const prepared=state.prepared; state.prepared=[];
                await batchApi.deliver(prepared,request,report);
            }
        } catch(e) { summary.textContent=e.message+' Revisa els resultats per inscripció; no repeteixis automàticament.'; }
        finally { busy=false; syncBusy(); }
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
            if (section.querySelector('.morosos-batch')) {
                const pick=cell(tr,''); pick.textContent='';
                const input=document.createElement('input'); input.type='checkbox'; input.className='morosos-batch-row';
                input.setAttribute('aria-label','Selecciona reclamació de la inscripció '+row.id);
                input.addEventListener('change',()=>mark(section,row,input)); pick.append(input);
            }
            tbody.append(tr);
        }
        section.querySelector('.morosos-count').textContent = data.rows.length ? 'Pàgina '+pages.get(section.dataset.category)+' · '+data.rows.length+' registres' : 'No hi ha resultats.';
        section.querySelector('.morosos-prev').disabled = pages.get(section.dataset.category) === 1;
        section.querySelector('.morosos-next').disabled = !data.has_more;
        batchControls(section);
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
        clearBatch(section);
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
            if (noticeId) {
                summary.textContent+=' · Notificació '+noticeId+' ('+noticeStatus(data.notification.status)+')';
                const recovery=get('morosos-notice-ref'); if(recovery) recovery.value=noticeId;
            }
            notice.hidden=root.dataset.write!=='1'||data.notification?.status!=='PENDING'||!noticeId;
            prepare.disabled=root.dataset.write!=='1'||!batchApi||data.can_prepare!==true;
            form.hidden=root.dataset.write!=='1'||data.can_register!==true;
        } catch(e) {
            if (token===selection) summary.textContent=e.message+' El saldo WEB no acredita el saldo fiscal.';
        }
    }
    async function mutate(action,extra={}) {
        if (busy||!active||(action==='prepare'&&!batchApi)) return;
        const snapshot=active; busy=true; syncBusy(); prepare.disabled=true;
        form.querySelector('button').disabled=true;
        outcome.textContent='Pendent de confirmació SIF…';
        try {
            const result=await request({action,...snapshot,confirmed:true,...extra});
            if (action==='prepare') {
                outcome.textContent=batchApi?.queued(result,{id:String(snapshot.id),category:snapshot.category})
                    ? 'Reclamació preparada a la cua SIF (no enviada). Notificació: '+result.notification.uuid_notification
                    : 'No consta una nova reclamació preparada. Revisa l’expedient: '+(result.reason||'REVIEW_REQUIRED');
            } else {
                outcome.textContent=result.status==='REGISTERED' && result.payment_id
                    ? 'Cobrament confirmat: '+result.payment_id+' · WEB: '+result.projection+(result.case_closed?' · Expedient tancat':'')
                    : 'Resultat no confirmat; cal conciliació.';
            }
        } catch(e) { outcome.textContent=e.message; }
        finally {
            busy=false; syncBusy(); active=null; form.reset(); form.hidden=true; form.querySelector('button').disabled=false;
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
        PENDING:'Avís a la cua SIF (no enviat).',
        FAILED:'Avís fallit. Comprova que tots els intents han fallat abans de SMTP.',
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
        busy=true; syncBusy();
        try {
            const result=await request({action:'deliver',uuid_notification:uuid,mode,confirmed:true});
            if (result.uuid_notification!==uuid) throw Error('Notificació no confirmada; cal revisió.');
            target.textContent=noticeStatus(result.status)+(result.copy_status?' · '+noticeStatus(result.copy_status):'');
            if (mode!=='dry_run') notice.hidden=true;
        } catch(e) { target.textContent=e.message; }
        finally { busy=false; syncBusy(); }
    }
    get('morosos-dry-run').addEventListener('click',()=>deliver('dry_run',noticeId,outcome));
    get('morosos-send-qa')?.addEventListener('click',()=>deliver('send_qa',noticeId,outcome));
    get('morosos-notice-reconcile')?.addEventListener('submit',e=>{
        e.preventDefault(); deliver('reconcile',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result'));
    });
    get('morosos-retry-pre-send')?.addEventListener('click',()=>deliver('retry_pre_send',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result')));
    get('morosos-copy-check')?.addEventListener('click',()=>deliver('copy_dry_run',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result')));
    get('morosos-copy-send')?.addEventListener('click',()=>deliver('copy_send_qa',get('morosos-notice-ref').value.trim(),get('morosos-reconcile-result')));
    get('morosos-reconcile')?.addEventListener('submit',async e=>{
        e.preventDefault();
        if (busy || !window.confirm('Confirma que el cobrament ja existeix i vols recuperar-lo, sense cap moviment nou.')) return;
        busy=true; syncBusy();
        const result=get('morosos-reconcile-result');
        try {
            const data=await request({action:'reconcile_receipt',confirmed:true,id:Number(get('morosos-reconcile-id').value),
                scope:get('morosos-reconcile-scope').value,receipt:get('morosos-reconcile-ref').value.trim(),amount:get('morosos-reconcile-amount').value.replace(',','.')});
            result.textContent='Conciliació confirmada: '+data.payment_id;
        } catch(err) { result.textContent=err.message; }
        finally { busy=false; syncBusy(); }
    });
    get('morosos-filters').addEventListener('submit',e=>{e.preventDefault(); if(busy)return; sections.forEach(s=>pages.set(s.dataset.category,1)); refresh();});
    for (const s of sections) for (const [selector,delta] of [['.morosos-prev',-1],['.morosos-next',1]]) {
        s.querySelector(selector).addEventListener('click',()=>{if(busy)return;pages.set(s.dataset.category,Math.max(1,pages.get(s.dataset.category)+delta));refresh();});
    }
    for (const section of sections) {
        const panel=section.querySelector('.morosos-batch');
        if (!panel) continue;
        const changeAll=checked=>{
            if(busy)return;
            for (const input of section.querySelectorAll('input.morosos-batch-row')) {
                input.checked=checked; input.dispatchEvent(new Event('change'));
            }
        };
        panel.querySelector('.morosos-batch-select').addEventListener('click',()=>changeAll(true));
        panel.querySelector('.morosos-batch-clear').addEventListener('click',()=>changeAll(false));
        panel.querySelector('.morosos-batch-verify').addEventListener('click',()=>batchAction(section,'Verificació'));
        panel.querySelector('.morosos-batch-prepare').addEventListener('click',()=>batchAction(section,'Preparació'));
        panel.querySelector('.morosos-batch-deliver')?.addEventListener('click',()=>batchAction(section,'Lliurament QA'));
    }
    prepare.addEventListener('click',()=>{if (!prepare.disabled && window.confirm('Preparar la reclamació a la cua SIF, sense enviar correu?')) mutate('prepare');});
    form.addEventListener('submit',e=>{e.preventDefault(); if(form.hidden||!form.reportValidity()||!get('morosos-confirm').checked)return;
        mutate('register',{amount:get('morosos-amount').value.replace(',','.'),receipt:get('morosos-reference').value.trim(),movement_date:get('morosos-movement').value});
    });
    refresh();
})();
