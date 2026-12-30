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
    const actionDialog=get('morosos-action-dialog');
    const actionTitle=get('morosos-action-title');
    const actionMessage=get('morosos-action-message');
    const actionCancel=get('morosos-action-cancel');
    const actionConfirm=get('morosos-action-confirm');
    let actionMode=null, actionResolve=null;
    function openActionModal(mode,title,message,button='Confirma') {
        actionMode=mode; actionTitle.textContent=title; actionMessage.textContent=message;
        actionConfirm.hidden=mode!=='confirm'; actionConfirm.textContent=button;
        actionCancel.hidden=mode==='progress'; actionCancel.textContent=mode==='result'?'Tanca':'Cancel·la';
        if(!actionDialog.open) actionDialog.showModal();
        if(mode==='confirm'||mode==='result') actionCancel.focus();
    }
    function confirmAction(title,message,button) {
        if(actionDialog.open) return Promise.resolve(false);
        return new Promise(resolve=>{
            actionResolve=resolve;
            openActionModal('confirm',title,message,button);
        });
    }
    function closeActionModal(confirmed=false) {
        if(actionMode==='progress') return;
        const resolve=actionResolve; actionResolve=null; actionMode=null;
        if(actionDialog.open) actionDialog.close();
        resolve?.(confirmed);
    }
    actionCancel.addEventListener('click',()=>closeActionModal());
    actionConfirm.addEventListener('click',()=>closeActionModal(true));
    actionDialog.addEventListener('cancel',e=>{e.preventDefault();closeActionModal();});
    const batchApi=window.Uc012DefaulterBatch;
    const batches=new Map(sections.map(s=>[s,{selected:new Map(),excluded:new Set(),verified:[],prepared:[]}]));
    let noticeId = null;
    let active = null, detailRow = null, busy = false, loading = false, generation = 0, selection = 0;
    let filters={search:'',sort:get('morosos-sort').value};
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
            const error=Error(json.status==='RECONCILIATION_REQUIRED'
                ? 'Cobrament a revisar: conciliació pendent. No el tornis a registrar.'
                : res.status===403?'No s’ha autoritzat aquesta operació.'
                : res.status===401?'Cal tornar a validar la sessió o l’autenticació.'
                : res.status===503?'Servei de reclamacions temporalment no disponible.'
                : 'Operació no confirmada. Revisa l’estat o el permís abans de repetir.');
            error.code=res.status===503?'SERVICE_UNAVAILABLE':res.status===403?'ACCESS_DENIED':res.status===401?'AUTHENTICATION_REQUIRED':'UNCONFIRMED';
            Object.assign(error,batchApi?.diagnostic({stage:json.stage,http:res.status,reference:json.reference}));
            const diagnostic=batchApi?.diagnosticText(error);
            if(diagnostic) error.message+=' · '+diagnostic;
            throw error;
        }
        return json;
    }
    function cell(tr, value) {
        const td = document.createElement('td');
        td.textContent = value == null || value === '' ? '—' : String(value);
        tr.append(td); return td;
    }
    function money(value) {
        if (value == null || !/^-?\d+(?:\.\d+)?$/.test(String(value))) return '—';
        const [units, fraction='']=String(value).split('.');
        return units.replace(/\B(?=(\d{3})+(?!\d))/g,'.')+','+fraction.padEnd(2,'0')+' €';
    }
    function date(value) {
        const match=/^(\d{4})-(\d{2})-(\d{2})(?:\s|$)/.exec(String(value||''));
        return match && match[1]!=='0000' && match[2]!=='00' && match[3]!=='00' ? match[3]+'/'+match[2]+'/'+match[1] : '—';
    }
    function claimLabel(window) {
        if (window?.state==='DUE') return ['due','Termini complert'];
        if (window?.state==='WAIT') return ['wait','Falten '+window.days+' dies'];
        if (window?.state==='NO_DATE') return ['review','Sense data'];
        return ['review','Cal revisar'];
    }
    function chip(td,kind,label) {
        const span=document.createElement('span'); span.className='morosos-chip morosos-'+kind;
        span.textContent=label; td.append(span); return span;
    }
    function openDetail(row) {
        if (busy||loading) return;
        closeDetail(); detailRow=row;
        const contact=row.legacy_contact;
        const payer=({ENTITY:'Entitat o empresa',GROUP:'Responsable del grup',PACK:'Pack',INDIVIDUAL:'Individual'})[row.payer_type]||'Per revisar';
        const values=[
            ['Alumne',[row.name,row.surname].filter(Boolean).join(' ')],['DNI',row.dni],['Correu',row.email],
            ['Edició',[row.year,row.month,row.course].join(' / ')],['Inscripció',row.id],['IDPAG',row.idpag],
            ['Tipus de pagador',payer],['Empresa / CIF',[contact?.company,row.entity].filter(Boolean).join(' · ')],
            ['Contacte registrat',[contact?.name,contact?.surname,contact?.email].filter(Boolean).join(' · ')],
            ['Certificat',row.certificate ? 'Amb certificat' : 'Sense certificat'],['Import total',money(row.due)],
            ['Import pagat',money(row.paid)],['Pendent',money(row.pending)],['Última reclamació',date(row.last_notice)],
            ['Data orientativa següent',date(row.next_legacy_notice)],['Reclamat',row.claim_notes],['Observacions de pagament',row.payment_notes]
        ];
        const facts=get('morosos-row-detail'); facts.replaceChildren();
        for (const [label,value] of values) {
            const dt=document.createElement('dt'),dd=document.createElement('dd');
            dt.textContent=label; dd.textContent=value==null||value===''?'—':String(value); facts.append(dt,dd);
        }
        summary.textContent=''; outcome.textContent=''; get('morosos-verify-one').disabled=false;
        get('morosos-shared-route').href='/alumnes-pagaments-compartits.php';
        detail.showModal(); get('morosos-detail-title').focus();
    }
    function closeDetail() {
        active = null; detailRow=null; noticeId = null; notice.hidden=true; selection++; if(detail.open) detail.close(); prepare.disabled = true; form.hidden = true; form.reset();
    }
    function batchControls(section) {
        const panel=section.querySelector('.morosos-batch');
        if (!panel) return;
        const state=batches.get(section);
        const toggles=section.querySelectorAll('button.morosos-batch-row');
        for (const toggle of toggles) toggle.disabled=busy||loading||!batchApi;
        panel.querySelector('.morosos-batch-select').disabled=busy||loading||!batchApi||!toggles.length;
        panel.querySelector('.morosos-batch-clear').disabled=busy||loading||!state.selected.size;
        panel.querySelector('.morosos-batch-prepare').disabled=busy||loading||!batchApi||!state.selected.size;
        panel.querySelector('.morosos-batch-selection').textContent=state.selected.size+' seleccionades en aquesta pàgina.';
        const delivery=panel.querySelector('.morosos-batch-deliver');
        if (delivery) delivery.disabled=busy||loading||!state.prepared.some(row=>['QUEUED','EXISTING_PENDING'].includes(row.reason));
    }
    function clearBatch(section) {
        const state=batches.get(section);
        state.selected.clear(); state.verified=[]; state.prepared=[];
        section.querySelector('.morosos-batch-summary')?.replaceChildren();
        section.querySelector('.morosos-batch-results')?.replaceChildren();
        batchControls(section);
    }
    function updateToggle(button,selected) {
        button.setAttribute('aria-pressed',String(selected));
        button.className='morosos-batch-row morosos-chip morosos-'+(selected?'due':'no');
        button.textContent=selected?'Sí':'No';
    }
    function setSelected(state,id,category,selected) {
        if(selected) { state.selected.set(id,{id,category}); state.excluded.delete(id); }
        else { state.selected.delete(id); state.excluded.add(id); }
    }
    function invalidateBatch(section) {
        const state=batches.get(section);
        state.verified=[]; state.prepared=[];
        for(const toggle of section.querySelectorAll('button.morosos-batch-row')) {
            updateToggle(toggle,state.selected.has(toggle.closest('tr').dataset.inscription));
        }
        const summary=section.querySelector('.morosos-batch-summary');
        if (summary) summary.textContent='';
        section.querySelector('.morosos-batch-results')?.replaceChildren();
        batchControls(section);
    }
    function mark(section,row) {
        if (busy||loading||!batchApi||row.claim_window?.state!=='DUE') return;
        const state=batches.get(section);
        const id=String(row.id);
        setSelected(state,id,row.category,!state.selected.has(id));
        invalidateBatch(section);
    }
    function appendBatchResult(section,phase,item,snap) {
        const li=document.createElement('li');
        const label=phase==='Verificació'?(item.reason==='ELIGIBLE'?'Es pot preparar':item.reason==='EXISTING_PENDING'?'Cua existent; es revalida abans del lliurament':explanations[item.reason]||'Cal revisar el resultat')
            :phase==='Preparació'?(item.reason==='QUEUED'?'A la cua SIF (no enviada)':item.reason==='NOT_QUEUED'?'No consta una nova cua':'Cal revisar el resultat')
            :noticeStatus(item.reason);
        li.textContent='ID '+item.id+' · '+phase+': '+label+
            (batchApi.diagnosticText(item)?' · '+batchApi.diagnosticText(item):'')+(item.uuid?' · Notificació '+item.uuid:'')+(item.copy_status?' · '+noticeStatus(item.copy_status):'')+
            (item.state==='ambiguous'?' · Resultat no confirmat; revisió necessària.':'');
        section.querySelector('.morosos-batch-results').append(li);
        const row=[...section.querySelectorAll('tr[data-inscription]')].find(tr=>tr.dataset.inscription===String(item.id));
        const flag=row?.querySelector('.morosos-claim-control .morosos-chip');
        if(flag) {
            const queued=['QUEUED','EXISTING_PENDING'].includes(item.reason);
            const qa=item.reason==='QA_ACCEPTED_PROJECTED';
            const good=phase==='Verificació'&&item.reason==='ELIGIBLE';
            const kind=queued||qa?'info':good?'due':'review';
            flag.className='morosos-batch-row morosos-chip morosos-'+kind;
            flag.textContent=queued?'Preparada (no enviada)':qa?'Acceptada a QA':good?'Verificada':'Cal revisar resultat';
        }
        section.querySelector('.morosos-batch-summary').textContent=phase+': '+snap.settled+'/'+snap.total+
            ' · Confirmades '+snap.confirmed.length+' · No elegibles/rebutjades '+snap.rejected.length+' · A revisar '+snap.ambiguous.length;
    }
    function syncBusy() {
        for (const section of sections) batchControls(section);
    }
    async function batchAction(section,phase) {
        if (busy||loading||!batchApi||root.dataset.write!=='1') return;
        const state=batches.get(section);
        const isQa=phase==='Lliurament QA';
        if (!isQa&&(!state.selected.size||
            !await confirmAction('Reclama deutes','Vols tramitar les '+state.selected.size+' reclamacions seleccionades?\nEn aquest entorn de proves no s’enviarà cap correu real.','Reclama'))) return;
        if (isQa&&(!state.prepared.some(row=>['QUEUED','EXISTING_PENDING'].includes(row.reason))||
            !await confirmAction('Enviament de proves','Vols enviar els avisos a la bústia de proves interna? No s’enviaran als destinataris reals.','Envia a proves'))) return;
        closeDetail(); busy=true; syncBusy();
        const summary=section.querySelector('.morosos-batch-summary');
        openActionModal('progress',isQa?'Enviament de proves':'Reclamacions','S’estan tramitant les reclamacions…');
        const report=(stage)=>(item,snap)=>{
            appendBatchResult(section,stage,item,snap);
            actionMessage.textContent=summary.textContent;
        };
        try {
            if (isQa) {
                const prepared=state.prepared; state.prepared=[];
                await batchApi.deliver(prepared,request,report('Lliurament QA'));
            } else {
                const chosen=[...state.selected.values()];
                state.verified=[]; state.prepared=[];
                section.querySelector('.morosos-batch-results').replaceChildren();
                summary.textContent='Comprovant les reclamacions seleccionades…';
                const verification=await batchApi.verify(chosen,request,report('Verificació'));
                state.verified=verification.results;
                state.prepared=state.verified.filter(row=>row.reason==='EXISTING_PENDING');
                const eligible=state.verified.filter(row=>row.reason==='ELIGIBLE');
                if (eligible.length) {
                    const preparation=await batchApi.prepare(eligible,request,report('Preparació'));
                    state.prepared=[...state.prepared,...preparation.results];
                }
                state.verified=[];
                const queued=state.prepared.filter(row=>['QUEUED','EXISTING_PENDING'].includes(row.reason)).length;
                summary.textContent=queued+' de '+chosen.length+' reclamacions registrades o pendents d’enviament; '+(chosen.length-queued)+' no tramitades. No s’ha enviat cap correu.'+
                    (state.prepared.length===0&&verification.results.some(row=>row.reason==='SERVICE_UNAVAILABLE')?' El servei de reclamacions no està disponible.':queued===0?' Revisa els resultats abans de repetir.':'');
            }
        } catch(e) { summary.textContent=e.message+' Revisa els resultats per inscripció; no repeteixis automàticament.'; }
        finally {
            busy=false; syncBusy();
            openActionModal('result',isQa?'Resultat de l’enviament de proves':'Resultat de les reclamacions',summary.textContent);
        }
    }
    function render(section, data) {
        const tbody = section.querySelector('tbody');
        tbody.replaceChildren();
        pages.set(section.dataset.category,data.page);
        const state=batches.get(section);
        const canSelect=!!section.querySelector('.morosos-batch');
        for (const row of data.rows) {
            const tr = document.createElement('tr');
            cell(tr,row.year); cell(tr,row.month); cell(tr,row.course);
            const name=cell(tr,''); name.textContent='';
            const btn=document.createElement('button'); btn.type='button'; btn.className='morosos-person';
            btn.textContent=row.name||'—'; btn.title='Veure detall de la inscripció';
            btn.addEventListener('click',()=>openDetail(row)); name.append(btn);
            cell(tr,row.surname);
            const pending=cell(tr,''); pending.textContent=''; chip(pending,'pending',money(row.pending));
            cell(tr,row.claim_notes).className='morosos-note';
            cell(tr,date(row.last_notice)).className='morosos-date';
            cell(tr,row.payment_notes).className='morosos-note';
            const pick=cell(tr,''); pick.textContent='';
            const [kind,label]=claimLabel(row.claim_window);
            const control=document.createElement('div'); control.className='morosos-claim-control';
            const selectable=canSelect&&row.claim_window?.state==='DUE';
            if (selectable) {
                const toggle=document.createElement('button'); toggle.type='button';
                const id=String(row.id);
                const selected=!state.excluded.has(id);
                if(selected) state.selected.set(id,{id,category:row.category});
                updateToggle(toggle,selected);
                toggle.setAttribute('aria-label','Reclamar inscripció '+row.id);
                toggle.title='Clica per canviar entre Sí i No';
                toggle.addEventListener('click',()=>mark(section,row)); control.append(toggle);
            } else {
                chip(control,kind,label);
            }
            tr.dataset.inscription=String(row.id); pick.append(control);
            tbody.append(tr);
        }
        const count=section.querySelector('.morosos-count'); count.replaceChildren();
        const number=document.createElement('strong'); number.className='morosos-count-badge'; number.textContent=String(data.total);
        count.append(document.createTextNode('S’han trobat '),number,document.createTextNode(' resultats.'));
        section.querySelector('.morosos-total').textContent='Pendent: '+money(data.total_pending);
        section.querySelector('.morosos-page').textContent=data.total ? ((data.page-1)*data.page_size+1)+'–'+((data.page-1)*data.page_size+data.rows.length)+' de '+data.total : '';
        section.querySelector('.morosos-prev').disabled = data.page === 1;
        section.querySelector('.morosos-next').disabled = !data.has_more;
        batchControls(section);
        const entities = section.querySelector('.morosos-entities');
        if (entities) {
            entities.replaceChildren();
            if (!data.entities.length) {
                const tr=document.createElement('tr'); const td=cell(tr,'No hi ha entitats amb deute en aquesta consulta.'); td.colSpan=5; entities.append(tr);
            }
            for (const entity of data.entities) {
                const tr=document.createElement('tr'); cell(tr,entity.entity); cell(tr,entity.company);
                const amount=cell(tr,''); amount.textContent=''; chip(amount,'pending',money(entity.pending));
                const contact=entity.responsible_status==='FOUND';
                cell(tr,contact?entity.responsible_name:entity.responsible_status==='AMBIGUOUS'?'Cal revisar el responsable':'—');
                cell(tr,contact?entity.responsible_email:'—'); entities.append(tr);
            }
        }
    }
    async function list(section, epoch) {
        const category=section.dataset.category;
        section.querySelector('.morosos-count').textContent='Carregant…';
        section.querySelector('.morosos-total').textContent='';
        section.querySelector('.morosos-page').textContent='';
        section.querySelector('tbody').replaceChildren();
        clearBatch(section);
        section.querySelector('.morosos-prev').disabled=true; section.querySelector('.morosos-next').disabled=true;
        const entities=section.querySelector('.morosos-entities'); if (entities) entities.replaceChildren();
        try {
            const data=await request({action:'list',category,...filters,page:pages.get(category)});
            if (generation === epoch) render(section,data);
            return true;
        } catch(e) {
            if (generation===epoch) section.querySelector('.morosos-count').textContent='No s’ha pogut carregar la llista. Torna a provar la cerca.';
            return false;
        }
    }
    async function refresh(target=sections) {
        if (busy||loading) return;
        closeDetail(); const epoch=++generation; loading=true; syncBusy(); status.textContent='Actualitzant llistes…';
        try {
            const results=await Promise.all(target.map(s=>list(s,epoch)));
            if (generation===epoch) status.textContent=results.every(Boolean)?'':'Consulta incompleta. Revisa les llistes amb error.';
        } finally { loading=false; syncBusy(); }
    }
    const explanations={
        ACCESS_DENIED:'No es pot autoritzar la reclamació. Comprova els permisos vigents de Control morosos.',
        AUTHENTICATION_REQUIRED:'No s’ha pogut autenticar la petició de reclamació.',
        SERVICE_UNAVAILABLE:'Servei de reclamacions temporalment no disponible. No s’ha preparat cap avís per aquesta inscripció.',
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
        if (busy||loading||!row||!detail.open) return;
        active=null; noticeId=null; notice.hidden=true; prepare.disabled=true; form.hidden=true; form.reset();
        const token=++selection; get('morosos-verify-one').disabled=true;
        summary.textContent='Verificant inscripció '+row.id+'…'; outcome.textContent='';
        try {
            const data=await request({action:'preview',id:row.id,category:row.category});
            if (token!==selection) return;
            if (data.status!=='PREVIEW'||String(data.id)!==String(row.id)||data.category!==row.category||
                !/^[a-f0-9]{64}$/.test(data.fingerprint)) throw Error('Resposta SIF no verificable');
            active={id:row.id,category:row.category,fingerprint:data.fingerprint};
            summary.textContent='Inscripció '+row.id+' · Deute comercial: '+money(data.pending)+' · Pendent de factura: '+money(data.fiscal_pending)
                +' · Expedient: '+(({OPEN:'Obert',CLOSED:'Tancat',CANCELLED:'Cancel·lat'})[data.case_state]||(data.case_state?'Cal revisar':'No obert'))+' · '+(explanations[data.reason]||'Cal revisar el resultat')
                +(data.last_notice_at?' · Última reclamació verificada: '+date(data.last_notice_at):'')
                +(data.next_action_at?' · Següent acció: '+date(data.next_action_at):'')
                +(data.invoice_uuid?' · Factura vinculada: '+data.invoice_uuid:'');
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
            form.hidden=root.dataset.write!=='1'||root.dataset.payment!=='1'||data.can_register!==true;
        } catch(e) {
            if (token===selection) summary.textContent='No s’ha pogut verificar la reclamació. No es pot preparar cap reclamació. '+e.message;
        } finally { if(token===selection) get('morosos-verify-one').disabled=false; }
    }
    async function mutate(action,extra={}) {
        if (busy||loading||!active||(action==='prepare'&&!batchApi)) return;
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
            const epoch=++generation; loading=true; syncBusy();
            try {const results=await Promise.all(sections.map(s=>list(s,epoch))); status.textContent=results.every(Boolean)?'':'Consulta incompleta. Revisa les llistes amb error.';}
            finally {loading=false; syncBusy();}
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
    })[value] || 'Estat no confirmat; cal revisar.';
    async function deliver(mode,uuid,target) {
        if (busy||loading||!uuid||!await confirmAction('Confirma l’operació',['send_qa','copy_send_qa'].includes(mode)?'Confirmes el lliurament exclusiu a la bústia de proves?':'Confirmes aquesta verificació sense enviar?','Confirma')) return;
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
        if (busy || loading || !await confirmAction('Conciliació de cobrament','Confirma que el cobrament ja existeix i vols recuperar-lo, sense cap moviment nou.','Conciliar')) return;
        busy=true; syncBusy();
        const result=get('morosos-reconcile-result');
        try {
            const data=await request({action:'reconcile_receipt',confirmed:true,id:Number(get('morosos-reconcile-id').value),
                scope:get('morosos-reconcile-scope').value,receipt:get('morosos-reconcile-ref').value.trim(),amount:get('morosos-reconcile-amount').value.replace(',','.')});
            result.textContent='Conciliació confirmada: '+data.payment_id;
        } catch(err) { result.textContent=err.message; }
        finally { busy=false; syncBusy(); }
    });
    get('morosos-close').addEventListener('click',()=>{if(!busy)closeDetail();});
    detail.addEventListener('cancel',e=>{e.preventDefault();if(!busy)closeDetail();});
    get('morosos-verify-one').addEventListener('click',()=>preview(detailRow));
    function applyFilters() {
        if(busy||loading)return;
        filters={search:get('morosos-search').value,sort:get('morosos-sort').value};
        for(const section of sections) {
            pages.set(section.dataset.category,1);
            for(const button of section.querySelectorAll('.morosos-sort-column')) {
                const dir=filters.sort===button.dataset.sort?'ascending':filters.sort===button.dataset.reverse?'descending':'none';
                button.closest('th').setAttribute('aria-sort',dir);
                button.querySelector('span').textContent=dir==='ascending'?'↑':dir==='descending'?'↓':'↕';
            }
        }
        refresh();
    }
    get('morosos-filters').addEventListener('submit',e=>{e.preventDefault();applyFilters();});
    for(const button of root.querySelectorAll('.morosos-sort-column')) button.addEventListener('click',()=>{
        if(busy||loading)return;
        get('morosos-sort').value=filters.sort===button.dataset.sort?button.dataset.reverse:button.dataset.sort;
        applyFilters();
    });
    for (const s of sections) for (const [selector,delta] of [['.morosos-prev',-1],['.morosos-next',1]]) {
        s.querySelector(selector).addEventListener('click',()=>{if(busy||loading)return;pages.set(s.dataset.category,Math.max(1,pages.get(s.dataset.category)+delta));refresh([s]);});
    }
    for (const section of sections) {
        const panel=section.querySelector('.morosos-batch');
        if (!panel) continue;
        const changeAll=checked=>{
            if(busy||loading)return;
            const state=batches.get(section);
            for (const toggle of section.querySelectorAll('button.morosos-batch-row')) {
                const id=toggle.closest('tr').dataset.inscription;
                setSelected(state,id,section.dataset.category,checked);
            }
            invalidateBatch(section);
        };
        panel.querySelector('.morosos-batch-select').addEventListener('click',()=>changeAll(true));
        panel.querySelector('.morosos-batch-clear').addEventListener('click',()=>changeAll(false));
        panel.querySelector('.morosos-batch-prepare').addEventListener('click',()=>batchAction(section,'Preparació'));
        panel.querySelector('.morosos-batch-deliver')?.addEventListener('click',()=>batchAction(section,'Lliurament QA'));
    }
    prepare.addEventListener('click',async()=>{if (!prepare.disabled && await confirmAction('Reclama el deute','Vols tramitar aquesta reclamació? En aquest entorn de proves no s’enviarà cap correu real.','Reclama')) mutate('prepare');});
    form.addEventListener('submit',e=>{e.preventDefault(); if(form.hidden||!form.reportValidity()||!get('morosos-confirm').checked)return;
        mutate('register',{amount:get('morosos-amount').value.replace(',','.'),receipt:get('morosos-reference').value.trim(),movement_date:get('morosos-movement').value});
    });
    refresh();
})();
