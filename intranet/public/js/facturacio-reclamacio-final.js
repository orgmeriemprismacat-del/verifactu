(() => {
    'use strict';
    const root = document.getElementById('final-claims');
    if (!root) return;
    const endpoint = '/ajax/facturacio/reclamacioFinal.php';
    const editable = root.dataset.editable === '1';
    const token = root.dataset.csrf || '';
    const form = document.getElementById('filters');
    const tbody = document.getElementById('rows');
    const notice = document.getElementById('notice');
    const pageStatus = document.getElementById('page-status');
    const previous = document.getElementById('previous');
    const next = document.getElementById('next');
    const review = document.getElementById('review');
    const selected = document.getElementById('selected');
    const reviews = document.getElementById('reviews');
    const selectPage = document.getElementById('final-select-page');
    const clearSelection = document.getElementById('final-clear-selection');
    const batch = document.getElementById('final-process-batch');
    const batchPanel = document.getElementById('final-batch-panel');
    const batchStatus = document.getElementById('final-batch-status');
    const responsiblePanel = document.getElementById('final-responsible-panel');
    const prepared = new Map();
    const money = n => Number.isSafeInteger(n) ? new Intl.NumberFormat('ca-ES', {style:'currency',currency:'EUR'}).format(n/100) : 'No disponible';
    const labels = {I:'Individual',G:'Grup',P:'Pack',R:'Regal',APPROVED:'Aprovat',NOT_APPROVED:'No aprovat',UNKNOWN:'Pendent de verificar',
        WEB_BALANCE:'Saldo WEB inconsistent',NO_WEB_PENDING:'El saldo WEB ja no és pendent; consulta els rebuts i l’històric',ACADEMIC_UNKNOWN:'Resultat acadèmic no acreditat',PAYER_ATTRIBUTION:'Cal atribuir el pagador i l’obligació a cada inscripció',
        PACK_X_REQUIRES_UC006_SCOPE:'Baixa X d’un curs del PACK: cal acreditar la disposició econòmica del curs dins l’obligació compartida UC006; no aplicar la baixa individual automàticament.',
        SHARED_X_REQUIRES_PAY_SCOPE:'Baixa X amb pagador compartit: el missatge original reclama el deute al responsable. Cal conciliar el circuit PAY de l’abast original; no aplicar la baixa individual ni prometre una reserva.',
        PARTIAL_PAYMENT:'Hi ha pagaments parcials',INSTALLMENTS:'Fraccionament per revisar',CERTIFICATE_GENERATED:'Consta certificat generat: cal preservar-lo i conciliar el seu estat',
        FINAL_JOURNAL_EXISTS:'Ja hi ha traça FINAL a SIF: no repetir',CASE_REVIEW:'Expedient pausat o en revisió',
        SIF_APPLIED_WEB_ACTIVE:'Possible divergència: SIF aplicat i WEB encara actiu',DELIVERY_NOT_CONFIRMED:'Esdeveniment aplicat sense lliurament acreditat',WEB_CLOSED_WITHOUT_FINAL_EVENT:'Traça WEB tancada sense esdeveniment FINAL a la consulta SIF',
        UC012_UNAVAILABLE:'Registre UC012 no disponible',SIF_REVIEW:'Hi ha incidències econòmiques a SIF',SIF_ECONOMICS_UNAVAILABLE:'Consulta econòmica SIF no disponible',
        DEBT_RECONCILIATION_REQUIRED:'Cal conciliar deute exigible WEB/SIF',FINAL_DELIVERY_ACADEMIC_CUTOVER_PENDING:'Pendent de validar el lliurador FINAL i l’efecte acadèmic'};
    const chosen = new Map();
    let renderedRows=[];
    let page = 0, more = false, busy = false, generation = 0;
    let filters = new URLSearchParams(new FormData(form));
    const node = (tag, text) => {const e=document.createElement(tag); if(tag==='button')e.className='final-secondary'; if (text!==undefined) e.textContent=String(text); return e;};
    const batchEntries = () => Array.from(prepared.values()).filter(e=>e.checkbox?.checked&&!e.attempted);
    function controls() {
        previous.disabled=busy||page===0; next.disabled=busy||!more;
        Array.from(form.elements).forEach(e=>e.disabled=busy);
        tbody.querySelectorAll('input').forEach(e=>e.disabled=busy);
        tbody.querySelectorAll('button').forEach(e=>e.disabled=busy);
        if(review) {review.disabled=busy||chosen.size===0; selected.textContent=`${chosen.size} seleccionades`;
            selectPage.disabled=busy||renderedRows.length===0||chosen.size===renderedRows.length; clearSelection.disabled=busy||chosen.size===0; }
        for(const entry of prepared.values()){
            entry.button.disabled=busy||entry.attempted;
            if(entry.checkbox)entry.checkbox.disabled=busy||entry.attempted;
        }
        if(batch){if(batchPanel)batchPanel.hidden=prepared.size===0;const count=batchEntries().length;batch.disabled=busy||count===0;batchStatus.textContent=count?count+' accions preparades seleccionades':'';}
    }
    async function json(url, options) {
        const res=await fetch(url,{credentials:'same-origin',cache:'no-store',...options});
        if(!/^application\/json(?:;|$)/i.test(res.headers.get('Content-Type')||'')) throw new Error('Resposta no verificable');
        const obj=await res.json();
        if(!res.ok||obj.ok!==true) throw new Error(obj.message||'Consulta no disponible');
        return obj;
    }
    function render(rows) {
        tbody.replaceChildren(); renderedRows=rows;
        for(const row of rows) {
            const tr=node('tr');
            if(editable) {
                const td=node('td'); const cb=node('input'); cb.type='checkbox'; cb.setAttribute('aria-label',`Revisar inscripció ${row.id}`);
                cb.addEventListener('change',()=>{if(cb.checked) chosen.set(row.id,row); else chosen.delete(row.id); controls();});
                td.append(cb); tr.append(td);
            }
            const kind=node('td');
            const type=node('span',row.entity?`${labels[row.type]||row.type} · Entitat`:labels[row.type]||row.type);type.className='final-chip';kind.append(type);
            if(responsiblePanel&&(row.entity||['G','P'].includes(row.type))){
                const detail=node('button','Veure responsable');detail.type='button';detail.className='final-detail';
                detail.setAttribute('aria-controls','final-responsible-panel');
                detail.setAttribute('aria-label','Veure responsable de la inscripció '+row.id);
                detail.addEventListener('click',()=>showResponsible(row));
                kind.append(detail);
            }
            tr.append(kind);
            tr.append(node('td',row.year),node('td',row.month));
            const course=node('td');course.className='final-course';course.append(node('strong',row.course));
            const title=node('span',row.title);title.className='final-muted';course.append(title);
            const end=node('span',row.end);end.className='final-muted';course.append(end);
            const surname=node('td',row.surname);const id=node('span','#'+row.id);id.className='final-muted';surname.append(id);
            tr.append(course,node('td',row.name),surname);
            for(const [amount,css] of [[row.total,'final-amount'],[row.paid,'final-amount'],[row.pending,'final-amount final-pending']]){
                const cell=node('td',money(amount));cell.className=css;tr.append(cell);
            }
            const status=node('td');const state=node('span',{'1':'Activa','M':'Deutor','X':'Baixa'}[row.state]||row.state);
            state.className='final-chip '+({'1':'final-chip--active','M':'final-chip--debt','X':'final-chip--cancelled'}[row.state]||'');
            const academic=node('span',labels[row.academic]||row.academic);academic.className='final-muted';status.append(state,academic);tr.append(status);
            tr.append(node('td',row.last_claim),node('td',row.last_claim_date),node('td',row.notes));
            tbody.append(tr);
        }
        if(rows.length===0) {const tr=node('tr');const td=node('td','No hi ha resultats.');td.colSpan=editable?14:13;td.className='final-empty';tr.append(td);tbody.append(tr);}
    }
    async function load(target) {
        const current=++generation; busy=true; chosen.clear(); prepared.clear(); renderedRows=[]; reviews.replaceChildren(); if(responsiblePanel){responsiblePanel.replaceChildren();responsiblePanel.hidden=true;} tbody.replaceChildren(); more=false; controls(); notice.textContent='Carregant…';
        try {
            const query=new URLSearchParams(filters); query.set('page',String(target));
            const data=await json(`${endpoint}?${query}`,{method:'GET'});
            if(current!==generation)return;
            if(!Array.isArray(data.rows)||data.page!==target||typeof data.has_more!=='boolean') throw new Error('Resposta de llistat no vàlida');
            page=data.page; more=data.has_more; render(data.rows); pageStatus.textContent=`Pàgina ${page+1} · ${data.rows.length} registres`;notice.textContent='';
        } catch(e) {if(current===generation){notice.textContent=e.message; pageStatus.textContent='';}}
        finally {if(current===generation){busy=false;controls();}}
    }
    form.addEventListener('submit',e=>{e.preventDefault();if(!busy){filters=new URLSearchParams(new FormData(form));load(0);}});
    previous.addEventListener('click',()=>{if(!busy&&page>0)load(page-1);});
    next.addEventListener('click',()=>{if(!busy&&more)load(page+1);});
    if(selectPage) selectPage.addEventListener('click',()=>{
        if(busy)return;
        for(const row of renderedRows) chosen.set(row.id,row);
        tbody.querySelectorAll('input[type="checkbox"]').forEach(cb=>cb.checked=true);
        controls();
    });
    if(clearSelection) clearSelection.addEventListener('click',()=>{
        if(busy)return;
        chosen.clear();tbody.querySelectorAll('input[type="checkbox"]').forEach(cb=>cb.checked=false);
        controls();
    });
    function renderResponsible(container,r){
        if(!r||!['LEGACY_CONTACT_ONLY','LEGACY_STUDENT_ONLY','AMBIGUOUS','UNVERIFIED','INDIVIDUAL_UNVERIFIED','UNAVAILABLE'].includes(r.status))
            throw new Error('Dades del responsable no verificables');
        container.append(node('h4','Responsable (referència legacy, no autorització de cobrament)'));
        container.append(node('p',r.contact?[r.contact.RAO,r.contact.NOM,r.contact.COGNOMS,r.contact.CORREU].filter(Boolean).join(' · '):'Contacte no acreditat'));
        if(r.status==='LEGACY_STUDENT_ONLY')container.append(node('p','Titular de la inscripció seleccionada; no acredita el mandat de pagament del pack.'));
        if(Array.isArray(r.members)){
            container.append(node('h4','Inscripcions WEB actives o pendents de l’abast'));
            const list=node('ul');
            for(const m of r.members)list.append(node('li',`#${m.ID} ${m.NOM} ${m.COGNOMS} · ${m.CURS} ${m.ANY}/${m.MES} · pagat ${m.PAGAMENT} / ${m.A_PAGAR} €`));
            container.append(list);
            if(!r.members.length)container.append(node('p','No consten membres en els estats consultats.'));
        }
    }
    async function showResponsible(row){
        if(busy||!responsiblePanel||!renderedRows.includes(row))return;
        busy=true;controls();responsiblePanel.hidden=false;responsiblePanel.replaceChildren(node('p','Carregant responsable…'));
        try{
            const query=new URLSearchParams({action:'responsible',id_insc:row.id,fingerprint:row.fingerprint});
            const data=await json(endpoint+'?'+query,{method:'GET'});
            if(data.id!==row.id||data.fingerprint!==row.fingerprint||data.read_only!==true||data.mutation_attempted!==false
                ||data.final_ticket||data.cancellation_ticket||data.can_execute)
                throw new Error('Consulta del responsable no verificable');
            const article=node('article');
            article.append(node('h3',row.name+' '+row.surname+' · #'+row.id));renderResponsible(article,data.responsible);
            responsiblePanel.replaceChildren(article);
        }catch(e){responsiblePanel.replaceChildren(node('p',e.message+' Actualitza el llistat.'));}
        finally{
            const close=node('button','Tanca informació');close.type='button';
            close.addEventListener('click',()=>{responsiblePanel.replaceChildren();responsiblePanel.hidden=true;});
            responsiblePanel.append(close);busy=false;controls();
        }
    }
    function isCancellationReviewUrl(url){
        const path='/alumnes/mostrar-alumne/';
        if(url===path)return true;
        const prefix=path+'#/';
        return typeof url==='string'&&url.startsWith(prefix)&&/^(?:[a-zA-Z0-9._~-]|%[a-fA-F0-9]{2})+$/.test(url.slice(prefix.length));
    }
    function display(row,data) {
        const article=node('article');article.append(node('h3',`${row.name} ${row.surname} · #${row.id}`));
        if(data.id!==row.id||!['REVIEW_REQUIRED','READY','RESUME'].includes(data.status)||typeof data.can_execute!=='boolean'||data.mutation_attempted!==false) throw new Error('Resposta de conciliació no verificable');
        const p=data.candidate;if(p.id!==row.id||p.fingerprint!==row.fingerprint)throw new Error('Inscripció modificada: actualitza el llistat');article.append(node('p',`Pendent WEB: ${money(p.pending)}. Resultat acadèmic: ${labels[p.academic]||p.academic}. Certificat generat (WEB): ${p.certificate||'no acreditat'}.`));
        const plan=p.legacy_plan;const target=plan.target==='X'?'Baixa per no aprovat i no pagat':plan.target==='M'?'Deutor amb curs aprovat':'Sense resultat acadèmic acreditat';
        article.append(node('p',`Conseqüència original: ${target}. ${plan.withdraw_campus?'Retirada del campus':'Sense retirada automàtica del campus (pagador compartit)'}. Destinatari previst: ${plan.recipient==='STUDENT_AND_TUTOR'?'alumne i tutor':plan.recipient==='GROUP_RESPONSIBLE'?'responsable del grup':'responsable de l’entitat'}.`));
        if(plan.paid_notice_variant==='RESERVATION')article.append(node('p',p.type==='P'?'El correu original preveu reserva de l’import, però aquest curs pertany a un PACK. Cal resoldre la disposició econòmica compartida amb UC006 abans de confirmar-la.':'El correu original reserva l’import per a una futura edició. A Consulta alumne, conserva el pagament (KEEP), documenta l’acord o les condicions aplicables sota el text UC012 i obtén l’aprovació econòmica/fiscal de Gestió. Fins aleshores no s’ha confirmat cap reserva.'));
        const ul=node('ul');for(const code of data.reasons)ul.append(node('li',labels[code]||code)); article.append(ul);
        article.append(node('h4','Registre UC012')); if(data.journal===null)article.append(node('p','No disponible; no es pot afirmar que no hi hagi reclamacions.'));
        else if(data.journal.length===0)article.append(node('p','Sense registres a la consulta SIF. Això no acredita absència de deute ni habilita un enviament.'));
        else for(const event of data.journal){article.append(node('p',`${event.UUID_CASE} · ${event.STATE} · ${event.CURRENT_STAGE} · FINAL ${event.EVENT_RESULT||'sense esdeveniment'} · comunicació ${event.DELIVERY_STATUS||'no acreditada'}`));
            if(event.UUID_EVENT){
                article.append(node('p',`Resguard: ${event.ARCHIVE_STATUS||'no acreditat'}. Tutoria: ${String(event.TUTOR_REQUIRED)==='0'?'no correspon':event.TUTOR_STATUS||'no acreditada'}. Resguard tutoria: ${String(event.TUTOR_REQUIRED)==='0'?'no correspon':event.TUTOR_ARCHIVE_STATUS||'no acreditat'}.`));
            }
        }
        if(Array.isArray(data.delivery_actions)&&data.delivery_actions.length){
            article.append(node('h4','Comunicacions pendents de verificació'));
            const destinations={PRIMARY:'Principal',RESGUARD:'Resguard',TUTOR:'Tutor',RESGUARD_TUTOR:'Resguard tutor'};
            for(const task of data.delivery_actions){
                if(!task||!['check_delivery','reconcile_delivery','send_qa_delivery'].includes(task.action)
                    ||!Object.hasOwn(destinations,task.destination)
                    ||!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(task.uuid_notification)) throw new Error('Registre de comunicacions no verificable');
                const reconcile=task.action==='reconcile_delivery', qa=task.action==='send_qa_delivery';
                const button=node('button',reconcile?'Conciliar rebuts registrats':qa?`Lliurar ${destinations[task.destination]} a QA`:`Verificar ${destinations[task.destination]} (sense enviar)`);
                button.type='button';
                button.addEventListener('click',async()=>{
                    if(busy||button.disabled)return;
                    if(reconcile&&!window.confirm('Concilia únicament els rebuts ja acreditats. No es contactarà cap servidor de correu ni es repetirà cap enviament.'))return;
                    if(qa&&!window.confirm('Confirma el lliurament exclusiu a la bústia de proves QA. No s’enviarà cap missatge a l’alumne, responsable, tutor o resguard real.'))return;
                    busy=true;controls();button.disabled=true;
                    try{
                        const request=new URLSearchParams({action:task.action,id_insc:row.id,fingerprint:row.fingerprint,uuid_notification:task.uuid_notification});
                        if(qa)request.set('confirmed','1');
                        const reply=await json(endpoint,{method:'POST',headers:{'X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},body:request});
                        const statuses=reconcile?['APPLIED','COMMUNICATION_PENDING']:qa?['APPLIED','COMMUNICATION_PENDING','PENDING','SENDING','SENT','FAILED','CANCELLED','AMBIGUOUS_REVIEW','ACCEPTED_UNRECORDED_REVIEW']:['READY_DRY_RUN','PENDING','SENDING','SENT','FAILED','CANCELLED'];
                        if(reply.id!==row.id||reply.uuid_notification!==task.uuid_notification||reply.destination!==task.destination||reply.mutation_attempted!==(reconcile||qa)
                            ||!statuses.includes(reply.status)||reply.qa_delivery_confirmed!==(qa&&['APPLIED','COMMUNICATION_PENDING'].includes(reply.status)))throw new Error('Resultat de comunicació no verificable');
                        if(qa&&reply.qa_delivery_confirmed){
                            article.append(node('p',reply.status==='APPLIED'?'Lliurament a QA acreditat; tots els rebuts del lot FINAL conciliats.':'Lliurament a QA acreditat per a aquesta destinació; resten altres comunicacions del lot.'));
                        }else if(qa&&['AMBIGUOUS_REVIEW','ACCEPTED_UNRECORDED_REVIEW','SENDING'].includes(reply.status)){
                            article.append(node('p','Resultat QA incert. No repeteixis el lliurament: concilia’l amb el registre de comunicacions.'));
                        }else{
                            article.append(node('p',reply.status==='READY_DRY_RUN'?'Comunicació verificada sense enviament.':reply.status==='APPLIED'?'Rebuts acreditats: reclamació final conciliada.':`Estat de comunicació: ${reply.status}. Actualitza l’històric abans de repetir.`));
                        }
                    }catch(e){article.append(node('p',`${e.message} No es repetirà cap enviament. Actualitza l’històric.`));}
                    finally{busy=false;controls();}
                });
                article.append(button);
            }
        }
        if(data.economic) article.append(node('p',`Fons disponibles SIF: ${money(data.economic.available_funds)} (no equivalen al pagat ni al deute exigible).`));
        if(data.responsible) renderResponsible(article,data.responsible);
        if(data.shared_cancellation_review){
            const s=data.shared_cancellation_review;
            if(plan.target!=='X'||!Number.isSafeInteger(s.current_pending)||s.current_pending<=0||s.current_pending!==p.pending
                ||!['GROUP','PACK','ENTITY'].includes(s.payer_type)
                ||typeof s.policy_context_allowed!=='boolean'||data.can_execute||data.cancellation_ticket)
                throw new Error('Revisió econòmica compartida no verificable');
            article.append(node('h4','Obligació compartida abans de la baixa'));
            article.append(node('p',`Pendent original acreditat per SIF: ${money(s.current_pending)}. Pagador: ${{GROUP:'responsable del grup',PACK:'alumne del pack',ENTITY:'responsable de l’entitat'}[s.payer_type]}.`));
            article.append(node('p',`Finestra FINAL original: ${s.policy_context_allowed?'assolida':'no acreditada'}.`));
            article.append(node('p','Només és el saldo de l’obligació actual. La quantitat exigible després de X, la disposició dels imports, el nou abast de PAY i el lliurament al responsable requereixen la decisió UC006 corresponent. No es pot confirmar aquí.'));
        }
        if(isCancellationReviewUrl(data.cancellation_review_url)) {
            const sharedX=plan.target==='X'&&(p.type==='G'||p.type==='P'||p.entity);
            const a=node('a',sharedX?'Obrir Consulta alumne (revisar imports i expedient)':'Obrir Consulta alumne (revisar circuit de baixa UC006)');a.href=data.cancellation_review_url;article.append(a);
            article.append(node('p',sharedX?(data.cancellation_ticket?'Prepara la baixa PACK amb l’amo UC006 especialitzat; la confirmació verifica que no hi ha cap cobrament ni document fiscal.':'Consulta l’expedient i concilia l’obligació amb el propietari UC006. Aquesta consulta no autoritza una baixa ordinària, ni reemet l’enllaç ni tanca el registre FINAL.'):'No equival a autoritzar una baixa ni a aplicar una reserva o devolució.'));
        }
        if(Array.isArray(data.mail_preview)&&data.mail_preview.length) {
            const details=node('details');details.append(node('summary','Previsualització de les comunicacions originals (no enviables)'));
            for(const draft of data.mail_preview) {
                if(draft.sendable!==false)continue;
                details.append(node('h4',`${draft.recipient} · ${draft.subject}`),node('pre',draft.text));
            }
            details.append(node('p','Els camps pendents, l’enllaç autoritzat i el resguard independent es verificaran al circuit de comunicacions UC012.'));
            article.append(details);
        }
        // Validate the entire action before exposing any executable control.
        if(data.cancellation_ticket && (data.can_execute||plan.target!=='X'||!/^[a-f0-9]{64}$/.test(data.cancellation_ticket)))
            throw new Error('Preparació UC006 no verificable');
        if(data.can_execute && (plan.target!=='M'||!/^[a-f0-9]{64}$/.test(data.final_ticket)||!['READY','RESUME'].includes(data.final_action)||data.status!==data.final_action))
            throw new Error('Preparació no verificable');
        if(data.cancellation_ticket) registerPrepared(row,article,'prepare_cancellation',data.cancellation_ticket,false);
        else if(data.can_execute) registerPrepared(row,article,'execute',data.final_ticket,data.final_action==='RESUME');
        else article.append(node('p','No s’ha executat cap baixa, reclamació, cobrament o enviament.'));
        reviews.append(article);
    }
    function registerPrepared(row,article,action,ticket,resume){
        const cancellation=action==='prepare_cancellation';
        const button=node('button',cancellation?'Preparar baixa UC006':resume?'Recuperar reclamació final':'Confirmar pas a deutor');
        button.type='button';button.className='final-primary';
        const entry={row,article,action,ticket,button,checkbox:null,attempted:false};
        // Recovery must be reviewed individually. Only new prepared actions
        // are selectable for the legacy multi-inscription operation.
        if(!resume&&batch){
            const label=node('label');
            const checkbox=node('input');checkbox.type='checkbox';checkbox.checked=true;
            checkbox.setAttribute('aria-label','Incloure inscripció '+row.id+' en el lot preparat');
            checkbox.addEventListener('change',controls);
            entry.checkbox=checkbox;
            label.append(checkbox,node('span',' Incloure en el lot preparat'));
            article.append(label);
        }
        prepared.set(row.id,entry);
        button.addEventListener('click',async()=>{
            if(busy||entry.attempted||prepared.get(row.id)!==entry)return;
            const prompt=cancellation?'Prepara la baixa en el circuit UC006. No confirma la baixa ni envia cap correu.':
                'Confirma el pas a deutor. En el cas individual sense entitat es retirarà l’accés acadèmic; el deute original es conserva i la comunicació quedarà pendent del circuit autoritzat.';
            if(!window.confirm(prompt))return;
            busy=true;controls();
            try{await runPrepared(entry);}finally{busy=false;controls();}
        });
        article.append(button);
    }
    async function runPrepared(entry){
        const {row,article,action,ticket}=entry;
        entry.attempted=true;controls();
        try{
            const reply=await json(endpoint,{method:'POST',headers:{'X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action,id_insc:row.id,fingerprint:row.fingerprint,ticket})});
            if(reply.id!==row.id||reply.mutation_attempted!==true)throw new Error('Confirmació no verificable');
            if(action==='prepare_cancellation'){
                if(reply.status!=='UC006_PREPARED'||!['READY','REVIEW','SPECIALIST_READY'].includes(reply.phase))throw new Error('Preparació no confirmada');
                article.append(node('p','Baixa UC006 preparada ('+reply.phase+'). Recupera-la des de Consulta alumne; no s’ha confirmat la decisió ni enviat cap comunicació FINAL.'));
            }else{
                if(!['COMMUNICATION_PENDING','APPLIED'].includes(reply.status)||!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(reply.uuid_event))
                    throw new Error('Confirmació no verificable');
                article.append(node('p',(reply.status==='APPLIED'?'Reclamació FINAL conciliada amb tots els lliuraments acreditats. Referència UC012: ':'Estat acadèmic confirmat. Comunicació pendent de lliurament autoritzat. Referència UC012: ')+reply.uuid_event+'.'));
            }
            return true;
        }catch(e){
            article.append(node('p',e.message+' '+(action==='prepare_cancellation'?'Revisa la baixa a Consulta alumne.':'Consulta Candidats o Històric abans d’intentar recuperar la mateixa operació.')+' No es repetirà automàticament.'));
            return false;
        }
    }
    if(batch) batch.addEventListener('click',async()=>{
        if(busy)return;
        const entries=batchEntries();
        if(!entries.length)return;
        const cancellations=entries.filter(e=>e.action==='prepare_cancellation').length;
        if(!window.confirm('Tramita '+entries.length+' inscripcions seleccionades: '+(entries.length-cancellations)+' passos a deutor i '+cancellations+' preparacions UC006 (no baixes confirmades). En individuals sense entitat el pas a deutor retira l’accés acadèmic. No s’envia cap correu. Si una inscripció ha canviat, requerirà una nova revisió.'))return;
        busy=true;controls();
        let complete=0,failed=0;
        try{
            // The original selection is frozen. Every row uses its existing
            // ticket; the server revalidates it independently under locks.
            // Never refresh a stale approval or retry an uncertain mutation.
            for(const entry of entries){
                if(await runPrepared(entry))complete++;else failed++;
                notice.textContent='Tramitades '+(complete+failed)+' de '+entries.length+'…';
            }
        }finally{
            busy=false;controls();
            notice.textContent=complete+' accions acreditades, '+failed+' no verificables. Consulta el resultat de cada inscripció; no s’ha enviat cap correu.';
        }
    });
    if(review) review.addEventListener('click',async()=>{
        if(busy||!chosen.size)return;
        const rows=Array.from(chosen.values());busy=true;prepared.clear();controls();reviews.replaceChildren();let complete=0,failed=0;
        try {
            // Sequential batch and independent result per selected inscription; no retry or legacy fallback.
            for(const row of rows) {
                try {
                    const data=await json(endpoint,{method:'POST',headers:{'X-CSRF-Token':token,'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'review',id_insc:row.id,fingerprint:row.fingerprint})});
                    display(row,data);complete++;
                } catch(e) { const article=node('article',`Inscripció #${row.id}: ${e.message}. Cal actualitzar i revisar.`);reviews.append(article);failed++; }
                notice.textContent=`Revisades ${complete+failed} de ${rows.length}…`;
            }
        } finally {busy=false;chosen.clear();tbody.querySelectorAll('input').forEach(e=>e.checked=false);controls();notice.textContent=`${complete} consultes de revisió, ${failed} no verificables. Revisa cada resultat abans de confirmar.`;}
    });
    load(0);
})();
