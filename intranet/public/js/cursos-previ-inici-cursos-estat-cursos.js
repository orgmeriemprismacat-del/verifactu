(() => {
    'use strict';
    const root = document.getElementById('course-status-content');
    if (!root) return;
    const route = '/cursos/previ-inici-cursos/estat-cursos/';
    let active = null;
    let order = 'codi', asc = '1';
    // Selected changes are sent to the real authorized endpoint only on Save.
    const labels = {'1':'ACTIU','P':'PENDENT','0':'ANUL·LAT','T':'TANCAT'};
    const colors = {'1':'lightGreen','P':'lightOrange','0':'lightRed','T':'lightPurple'};
    const cycle = ['1','P','0'];
    const proposals = new Map();
    let rows = new Map();
    let edition = null;
    let impactRequest = null;
    const impacts = new Map(); // fingerprint per selected cancellation, never shared across editions
    let saving = false;
    let reading = false;
    const uncertain = new Map(); // No automatic repeat after ambiguous results.
    const saveButton = () => root.querySelector('#guardar-canvis-envia');
    const canConfirm = () => saveButton()?.dataset.courseStatusConfirmReady === '1';
    const canCancel = () => canConfirm() && saveButton()?.dataset.courseStatusCancellationReady === '1';
    const canRecover = () => canCancel() && saveButton()?.dataset.courseStatusRecoveryReady === '1';
    const canDiagnose = () => canConfirm() && saveButton()?.dataset.courseStatusRecoveryReady === '1';
    const hasPreview = () => /^[a-f0-9]{64}$/.test(root.querySelector('#course-status-preview-csrf')?.value ?? '');
    // The key only excludes repeated browser commands; the real stored
    // spelling is resolved and verified independently by the WEB/PAY owners.
    const courseCodeKey = code => String(code).toUpperCase();
    const operationKey = code => edition + ':' + courseCodeKey(code);
    const referenceKey = original => JSON.stringify([original.edition.any,original.edition.mes])+':'+courseCodeKey(original.edition.curs);
    const sameEdition = (id,original) => {
        if(typeof id!=='string') return false;
        const parts=id.split(':');
        return parts.length===3 && parts[0]===original.edition.any && parts[1]===original.edition.mes &&
            /^[A-Za-z0-9_-]{1,50}$/.test(parts[2]) && courseCodeKey(parts[2])===courseCodeKey(original.edition.curs);
    };
    const pendingReferences = new Map();
    const recoveryNamespace = () => {
        const scope=root.querySelector('#course-status-preview-csrf')?.dataset.courseRecoveryScope;
        return /^[a-f0-9]{64}$/.test(scope??'')?'cur010-pending:'+scope:null;
    };
    // Persist only operation identifiers and non-personal course scope in
    // this browser tab/session. Never persist CSRF, mail, money or responses.
    // The local record prevents an accidental repeat; the server alone owns
    // the root and decides whether its original request can be recovered.
    const normalizeReference = value => {
        const e=value?.edition;
        if (!e || !/^20[0-9]{2}$/.test(e.any??'') || !/^(0[1-9]|1[0-2])$/.test(e.mes??'') ||
            !/^[A-Za-z0-9_-]{1,50}$/.test(e.curs??'') || !/^[a-f0-9]{32}$/.test(value.request_id??'') ||
            !['ACTIU','PENDENT','ANUL·LAT'].includes(value.from) || !['ACTIU','PENDENT','ANUL·LAT'].includes(value.to) ||
            value.from===value.to || !['UNCERTAIN','QA_STAGED'].includes(value.state) ||
            (value.state==='QA_STAGED' && value.to!=='ANUL·LAT')) return null;
        return {action:'confirm',edition:{any:String(e.any),mes:String(e.mes),curs:String(e.curs)},
            from:value.from,to:value.to,reason:'',request_id:value.request_id,fingerprint:null,confirmed:true,state:value.state};
    };
    const persistReferences = () => {
        try {
            const key=recoveryNamespace();
            if (key) sessionStorage.setItem(key,JSON.stringify([...pendingReferences.values()]));
        } catch { /* the original in-memory reference remains visible */ }
    };
    const rememberReference = (key, original, state='UNCERTAIN') => {
        const record=normalizeReference({...original,state});
        if (!record || referenceKey(record)!==key) throw new Error('Invalid original reference');
        uncertain.set(key,record.request_id);
        pendingReferences.set(key,record);
        persistReferences();
    };
    const forgetReference = key => {
        uncertain.delete(key); pendingReferences.delete(key); persistReferences();
    };
    const readReferences = () => {
        try {
            const key=recoveryNamespace(), data=key?JSON.parse(sessionStorage.getItem(key)??'[]'):[];
            if (!Array.isArray(data)) return;
            for (const raw of data) {
                const r=normalizeReference(raw);
                if (!r) continue;
                const id=referenceKey(r);
                if (pendingReferences.has(id)) continue;
                uncertain.set(id,r.request_id); pendingReferences.set(id,r);
            }
        } catch { /* unavailable session storage cannot grant any write */ }
    };
    const markCancellationBlocked = result => {
        if (!['CUR010_ADMISSION_UNQUALIFIED','CUR010_ADMISSION_SCHEMA_REQUIRED','CUR010_ADMISSION_TABLE_REQUIRED'].includes(result?.status)) return;
        const button=saveButton();
        if (button) delete button.dataset.courseStatusCancellationReady;
        const warning=root.querySelector('#course-status-cancellation-message');
        if (warning) warning.hidden=false;
        for (const control of root.querySelectorAll('#course-status-recover button, button[data-course-recover]')) control.disabled=true;
    };
    const proposalBlocked = () => [...proposals].some(([code,change])=>
        uncertain.has(operationKey(code)) || (change.to==='0' && !canCancel()));
    const updateSaveButton = () => {
        const button = saveButton();
        if (button) button.disabled = !canConfirm() || saving || reading || proposals.size === 0 || !edition || proposalBlocked();
    };
    const count = v => Number.isSafeInteger(v) && v >= 0;
    const validSummary = (summary, original) => {
        if (!original || original.to!=='ANUL·LAT' || !summary || summary.version!==1 ||
            summary.request_id!==original.request_id ||
            !sameEdition(summary.edition_id,original)) return false;
        const a=summary.academic, m=summary.money, c=summary.communications;
        if (!a || !m || !c || !['COMMITTED','NOT_STARTED','UNKNOWN'].includes(a.edition_commit) ||
            !count(a.enrollments_total) || !count(a.enrollments_withdrawn) || a.enrollments_withdrawn>a.enrollments_total ||
            !count(m.reserved_enrollments) || m.reserved_enrollments>a.enrollments_withdrawn ||
            !count(m.children_to_review) || m.children_to_review>a.enrollments_total ||
            (m.linked_cases!==null && (!count(m.linked_cases) || m.linked_cases>a.enrollments_withdrawn*100)) ||
            (m.initial_reserved_cents!==null && !count(m.initial_reserved_cents)) ||
            (m.pending_decision_cases!=null && (!count(m.pending_decision_cases) || (m.linked_cases!==null && m.pending_decision_cases>m.linked_cases))) ||
            !['ACKNOWLEDGED','STAGED','NOT_STARTED','UNKNOWN'].includes(c.state)) return false;
        for (const [part,keys] of [[a.web_states,['withdrawn','active','unverified']],
            [a.moodle,['revoked','not_enrolled','not_applicable','unverified']]]) {
            if (part!=null && (!keys.every(k=>count(part[k])) || keys.reduce((n,k)=>n+part[k],0)!==a.enrollments_total)) return false;
        }
        if (c.groups===null) return true;
        if (c.groups?.tutors?.optional_omitted!=null && !count(c.groups.tutors.optional_omitted)) return false;
        return !!c.groups && ['students','tutors','archives','internal',...(c.groups.payers?['payers']:[])].every(g=>
            c.groups[g] && ['accepted','qa','pending','review'].every(k=>count(c.groups[g][k]))) &&
            ['accepted','qa','pending','review'].reduce((n,k)=>n+c.groups.students[k],0)===a.enrollments_total;
    };
    const element = (tag, cls, value) => {
        const node=document.createElement(tag);
        if(cls) node.className=cls;
        if(value!==undefined) node.textContent=value;
        return node;
    };
    const summaryLine = (label, value, tone='neutral') => {
        const row=element('div','course-summary-line');
        row.append(element('span','',label),element('span','course-summary-badge '+tone,value));
        return row;
    };
    const summaryMetric = (value,label) => {
        const card=element('div','course-summary-metric');
        card.append(element('strong','',value),element('span','',label));
        return card;
    };
    const noticeLine = (label, counts, state) => {
        if (!counts) return summaryLine(label,state==='NOT_STARTED'?'No preparat':state==='ACKNOWLEDGED'?'Detall no disponible':'En revisió');
        const total=counts.accepted+counts.qa+counts.pending+counts.review;
        if (!total) return summaryLine(label,'No correspon');
        const details=[counts.accepted+' acceptats',counts.qa+' a test',counts.pending+' en cua',counts.review+' en revisió'];
        return summaryLine(label+' · '+details.join(' · '),counts.accepted===total?'Acceptats':
            counts.qa===total?'Enviats a test':counts.review?'En revisió':'Pendents',counts.accepted===total?'good':counts.review?'warn':'neutral');
    };
    const cancellationSummary = (code, summary, original, status, retry, pending) => {
        const {academic:a,money:m,communications:c}=summary;
        const done=a.edition_commit==='COMMITTED';
        const groups=c.groups?Object.values(c.groups):[];
        const testDelivered=groups.length>0 && groups.some(g=>g.qa>0) && groups.every(g=>g.pending===0 && g.review===0 && g.accepted===0);
        const card=element('article','course-cancellation-summary');
        card.append(element('h3','course-summary-banner '+(done?'good':'warn'),
            done?(c.state==='ACKNOWLEDGED'?'✓ Curs anul·lat correctament':testDelivered?'✓ Curs anul·lat · avisos enviats a test':'✓ Curs anul·lat · comunicacions pendents'):a.edition_commit==='UNKNOWN'?'Anul·lació en revisió':'Anul·lació pendent de completar'));
        const body=element('div','course-summary-body');
        const current=edition===JSON.stringify([original.edition.any,original.edition.mes])?rows.get(code):null;
        body.append(element('h4','course-summary-title',current?.title||'Curs '+code));
        const month=new Intl.DateTimeFormat('ca-ES',{month:'long',year:'numeric',timeZone:'UTC'})
            .format(new Date(Date.UTC(Number(original.edition.any),Number(original.edition.mes)-1,1)));
        body.append(element('p','course-summary-subtitle','Edició '+month+' · Referència '+original.request_id));
        const metrics=element('div','course-summary-metrics');
        metrics.append(summaryMetric(a.enrollments_withdrawn+'/'+a.enrollments_total,'Baixes acreditades'),
            summaryMetric(m.linked_cases===null?'—':String(m.linked_cases),'Expedients vinculats'),
            summaryMetric(c.groups?(testDelivered?c.groups.students.qa:c.groups.students.accepted)+'/'+a.enrollments_total:'—',testDelivered?'Avisos d’alumnes enviats a test':'Alumnes amb avís acceptat'));
        body.append(metrics,element('h4','course-summary-heading','Gestió del curs'),
            summaryLine('Estat de l’edició'+(done?': ANUL·LAT':''),done?'Desat':a.edition_commit==='UNKNOWN'?'En revisió':'Pendent',done?'good':'warn'),
            summaryLine('Tutor desassignat · aula actualitzada',done?'Completat':'Pendent',done?'good':'neutral'),
            summaryLine(a.enrollments_withdrawn+' de '+a.enrollments_total+' baixes acreditades',a.enrollments_withdrawn===a.enrollments_total?'Completat':'Pendent',a.enrollments_withdrawn===a.enrollments_total?'good':'warn'));
        if (a.web_states) {
            const w=a.web_states;
            body.append(summaryLine('Baixes a WEB (estat X)',w.withdrawn+'/'+a.enrollments_total,
                w.withdrawn===a.enrollments_total?'good':'warn'));
            if (w.unverified) body.append(summaryLine('Matrícules WEB no verificades',String(w.unverified),'warn'));
            if (w.withdrawn>a.enrollments_withdrawn) body.append(element('p','course-summary-subtitle','L’estat X per si sol no acredita la baixa completa.'));
        }
        if (a.moodle) {
            const u=a.moodle;
            const label='Moodle · '+u.revoked+' revocats · '+u.not_enrolled+' no inscrits · '+u.not_applicable+' no aplicables';
            body.append(summaryLine(label,u.unverified?(done?'Detall no disponible':u.unverified+' per verificar'):'Completat',u.unverified?'neutral':'good'));
        }
        body.append(element('h4','course-summary-heading','Gestió dels diners'));
        const amount=element('div','course-summary-money');
        const amountValue=m.initial_reserved_cents===null?'Import no acreditat':
            new Intl.NumberFormat('ca-ES',{style:'currency',currency:'EUR'}).format(m.initial_reserved_cents/100);
        amount.append(element('strong','',amountValue),element('span','',m.initial_reserved_cents===null?'Consulta els expedients per verificar el total.':
            'Reserva inicial acreditada de '+m.reserved_enrollments+' matrícules. No és una devolució executada.'));
        body.append(amount);
        if (m.pending_decision_cases==null) {
            body.append(summaryLine('Estat actual de la decisió econòmica','No acreditat','warn'));
        } else if (m.pending_decision_cases>0) {
            body.append(summaryLine(m.pending_decision_cases+' expedients per decidir','Pendent de decidir','neutral'));
        } else {
            body.append(summaryLine('Cap expedient pendent de decidir','Sense decisions pendents','neutral'));
        }
        if(m.children_to_review>0) body.append(summaryLine(m.children_to_review+' matrícules amb evidència econòmica pendent','En revisió','warn'));
        if(m.linked_cases===null || m.linked_cases>0 || m.children_to_review>0) {
            const link=element('a','course-summary-action','Veure els expedients de devolucions');
            link.href='/gestio/devolucions/';link.target='_blank';link.rel='noopener noreferrer';
            body.append(link);
        }
        body.append(element('h4','course-summary-heading','Comunicacions'),
            noticeLine('Avisos a alumnes',c.groups?.students,c.state),noticeLine('Avisos a tutors',c.groups?.tutors,c.state),
            noticeLine('Resguards de Secretaria',c.groups?.archives,c.state),noticeLine('Altres avisos interns',c.groups?.internal,c.state));
        if (c.groups?.tutors?.optional_omitted>0) body.append(summaryLine('Correus personals de tutors no vàlids: '+c.groups.tutors.optional_omitted,'Omesos (opcionals)','warn'));
        if (c.groups?.payers) body.append(noticeLine('Avisos a responsables del pagament',c.groups.payers,c.state));
        if (status==='SPECIALIST_REVIEW_REQUIRED') {
            const names={PACK:'PACK',GRUP:'GRUP',USOC:'USOC',REGAL:'REGAL',
                AMBIGUOUS_COMMERCIAL_OWNER:'titularitat ambigua',SHARED_RECEIPT_REVIEW:'rebut compartit',
                CERTIFICATE_REVIEW:'certificat',UNVERIFIED_COMMERCIAL_OWNER:'titularitat no acreditada'};
            const owners=[...new Set((Array.isArray(pending)?pending:[])
                .filter(p=>p?.action==='SPECIALIST_REVIEW_REQUIRED' && Object.hasOwn(names,p.owner))
                .map(p=>names[p.owner]))];
            body.append(element('p','course-summary-warning','Baixes especialitzades pendents'+
                (owners.length?': '+owners.join(', '):'')+'. No s’ha acreditat la baixa ni la decisió econòmica d’aquests casos.'));
        }
        if (testDelivered) body.append(element('p','course-summary-warning','Correus enviats a l’adreça de test; no equivalen a l’acceptació dels destinataris reals. Conserva la referència de l’operació; el test no allibera el circuit d’ACK real.'));
        if (status==='OWNER_RESULT_UNKNOWN') body.append(element('p','course-summary-warning','El darrer pas té un resultat incert; conserva la referència original. El resum mostra els darrers rebuts verificats.'));
        const actions=element('div','course-summary-actions');
        if (retry && canRecover()) {
            const button=element('button','course-status-button','Recuperar anul·lació original');
            button.type='button';button.dataset.courseRecover='1';button.addEventListener('click',()=>retry(button));actions.append(button);
        }
        if (retry && !canRecover()) body.append(element('p','course-summary-warning','Conserva la referència original i comunica-la a Developer.'));
        const close=element('button','course-summary-action','Tancar resum');
        close.type='button';close.addEventListener('click',()=>{
            const li=card.closest('li');
            if (li) li.remove();
            const list=root.querySelector('#course-status-operation-rows');
            if (!list?.children.length) root.querySelector('#course-status-operation-results').hidden=true;
        });
        actions.append(close);body.append(actions);card.append(body);
        return card;
    };
    const appendDeveloperDiagnostic = (parent, result) => {
        if(!canDiagnose()) return;
        const seen=new Set();
        for (const d of [result?.developer_diagnostic,...(Array.isArray(result?.developer_diagnostics)?result.developer_diagnostics:[])]) {
            if(!d || seen.has(d.reference) || !/^[a-f0-9]{16}$/.test(d.reference??'') ||
                !/^[A-Z_]{1,64}$/.test(d.stage??'') || !/^[A-Z0-9_]{1,80}$/.test(d.reason??'')) continue;
            seen.add(d.reference);
            const fields=[d.stage,d.reason];
            if(/^[A-Z_]{1,64}$/.test(d.action??'')) fields.push(d.action);
            if(Number.isSafeInteger(d.enrollment_id) && d.enrollment_id>0) fields.push('Matrícula: '+d.enrollment_id);
            if(/^[a-z_]{1,48}$/.test(d.pay_action??'')) fields.push('PAY: '+d.pay_action+(Number.isInteger(d.pay_http)?' (HTTP '+d.pay_http+')':''));
            if(/^[A-Za-z0-9_.-]{1,100}:[0-9]+$/.test(d.source??'')) fields.push(d.source);
            fields.push('Referència del diagnòstic: '+d.reference);
            parent.append(element('p','course-summary-warning','Developer: '+fields.join(' · ')));
        }
    };
    const appendRosterWarning = (parent,result) => {
        const n=result?.roster_extra_count;
        if(!Number.isSafeInteger(n)||n<1) return;
        parent.append(element('p','course-summary-warning','Cens actual: '+n+
            (n===1?' matrícula activa fora del cens original (estat 0). Cal conciliar-la':' matrícules actives fora del cens original (estat 0). Cal conciliar-les')+' abans de tancar l’edició i enviar els avisos. No s’han incorporat al lot original.'));
        if(canDiagnose()&&Array.isArray(result.roster_extra_ids)&&result.roster_extra_ids.length===n&&
            result.roster_extra_ids.every(id=>Number.isSafeInteger(id)&&id>0))
            parent.append(element('p','course-summary-warning','Developer · Matrícules fora del cens: '+result.roster_extra_ids.join(', ')));
    };
    const operationResult = (code, text, retry = null, result = null, original = null) => {
        const panel = root.querySelector('#course-status-operation-results');
        const list = root.querySelector('#course-status-operation-rows');
        if (!panel || !list) return;
        panel.hidden = false;
        const row = document.createElement('li');
        if (validSummary(result?.summary,original)) {
            row.className='course-summary-item';
            row.dataset.operationId=original.request_id;
            const card=cancellationSummary(code,result.summary,original,result.status,retry,result.pending);
            appendRosterWarning(card.querySelector('.course-summary-body')??card,result);
            appendDeveloperDiagnostic(card.querySelector('.course-summary-body')??card,result);
            row.append(card);
            const existing=[...list.children].find(r=>r.dataset.operationId===original.request_id);
            if(existing) {existing.replaceWith(row);return;}
        } else {
            row.className='course-status-operation-card';
            row.append(element('strong','',original?code+' · '+original.edition.mes+'/'+original.edition.any:code),element('p','',text));
            if (original) row.dataset.operationId=original.request_id;
            if (retry && canRecover()) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'course-status-button course-status-button-secondary';
                button.textContent = 'Recuperar anul·lació original';
                button.dataset.courseRecover='1';
                button.addEventListener('click', () => retry(button));
                row.append(' ',button);
            } else if (retry) row.append(element('p','','Conserva la referència original i comunica-la a Developer.'));
            appendRosterWarning(row,result);
            appendDeveloperDiagnostic(row,result);
        }
        const previous=original && [...list.children].find(r=>r.dataset.operationId===original.request_id);
        if (previous) previous.replaceWith(row); else list.append(row);
    };
    const describeResult = (result, change, requestId) => {
        if (result?.status === 'ACADEMIC_APPLIED' && result.changed === true &&
            result.request_id === requestId && result.state === labels[change.to] && change.to !== '0') {
            const c = result.communications;
            const fields = ['accepted','qa','review','not_sent'];
            if (c && Number.isSafeInteger(c.selected) && c.selected >= 0 &&
                fields.every(k => Number.isSafeInteger(c[k]) && c[k] >= 0) &&
                fields.reduce((n,k) => n+c[k],0) === c.selected)
                return {done:true, text:'Canvi d’estat desat correctament. '+ (c.selected === 0
                    ? (change.to === 'P' ? 'No s’ha acreditat cap avís de PENDENT. Els avisos als alumnes es gestionen a Avís cursos pendents.' : 'No hi havia destinataris elegibles per als avisos d’inici.')
                    : 'Lots de comunicació: '+c.accepted+' acceptats, '+c.qa+' enviats al correu de test, '+c.not_sent+' no enviats, '+c.review+' en revisió.' + (change.to === 'P' ? (c.archive_only === true ? ' Avís exclusiu al resguard de Secretaria perquè no hi havia tutor elegible.' : ' Cada lot complet correspon a dos correus: tutor i resguard de Secretaria.') : ''))};
            return {done:false, text:'Acadèmic: canvi confirmat. Comunicacions: resultat incomplet; no repetir.'};
        }
        if (change.to === '0' && result?.status==='ACADEMIC_COMPLETED_TEST_NOTICES' &&
            result.request_id===requestId && result.academic==='COMMITTED' && result.communications==='STAGED' &&
            result.economic==='SEPARATE_DECISIONS' && count(result.children_total) &&
            result.children_verified===result.children_total && result.notice_counts &&
            count(result.notice_counts.qa) && result.notice_counts.qa>0 &&
            ['accepted','pending','review'].every(k=>result.notice_counts[k]===0))
            return {done:true,testOnly:true,text:'Anul·lació desada. Comunicats enviats exclusivament a test; no equival a ACK real.'};
        if (change.to === '0' && result?.status === 'ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE' &&
            result.academic === 'COMMITTED' && result.economic === 'SEPARATE_DECISIONS' &&
            result.communications === 'ACKNOWLEDGED' && result.request_id === requestId)
            return {done:true,text:'Acadèmic: anul·lació confirmada. Economia: decisions separades, no devolució confirmada. Comunicacions: ACK del propietari.'};
        if (change.to === '0' && result?.request_id === requestId && result.status==='OWNER_RESULT_UNKNOWN' &&
            Number.isSafeInteger(result.children_total) && result.children_verified===null)
            return {done:false,text:'No s’han pogut llegir els rebuts de les '+result.children_total+
                ' matrícules del cens original. El nombre real de baixes no està verificat. Conserva la referència original.'};
        if (change.to === '0' && result?.request_id === requestId &&
            Number.isSafeInteger(result.children_total) && Number.isSafeInteger(result.children_verified) &&
            result.children_verified >= 0 && result.children_verified <= result.children_total &&
            result.economic === 'SEPARATE_DECISIONS') {
            const academic = result.academic === 'COMMITTED' ? 'edició anul·lada' :
                result.academic === 'NOT_STARTED' ? 'edició encara no anul·lada' : 'estat de l’edició en revisió';
            const mail = result.communications === 'ACKNOWLEDGED' ? 'acceptades' :
                result.communications === 'STAGED' ? 'preparades, no confirmades' : 'pendents o en revisió';
            const n = result.notice_counts;
            const counts = n && ['accepted','qa','pending','review'].every(k => Number.isSafeInteger(n[k]) && n[k] >= 0) ?
                ' ('+n.accepted+' acceptades, '+n.qa+' enviades a test, '+n.pending+' pendents, '+n.review+' en revisió)' : '';
            return {done:false,text:'Acadèmic: '+academic+'; '+result.children_verified+'/'+result.children_total+
                ' matrícules conciliades. Economia: decisions separades. Comunicacions: '+mail+counts+
                '. Conserva la referència original; no generis una anul·lació nova.'};
        }
        if (result?.status === 'CHILD_OWNER_UNAVAILABLE') {
            const reasons={
                CUR010_OWNER_AMBIGUOUS:'Hi ha una matrícula amb més d’un tipus de propietari comercial.',
                CUR010_OWNER_SHARED_RECEIPT:'Hi ha un rebut compartit que no correspon inequívocament a un propietari especialitzat.',
                CUR010_OWNER_CERTIFICATE:'Hi ha una matrícula amb un certificat ja generat.',
                CUR010_OWNER_UNVERIFIED:'No s’ha pogut identificar el propietari comercial d’una matrícula (tipus, IDPAG o regal).',
                CUR010_OWNER_UC006_DISABLED:'El circuit de baixa UC006 no està disponible a INTRANET DEV.',
                CUR010_OWNER_UC006_PAID_DISABLED:'El circuit de baixa pagada UC006 no està disponible a INTRANET DEV.',
                CUR010_OWNER_INTRA_FAC044_DISABLED:'Gestió de devolucions no està disponible per a escriptura a INTRANET DEV.',
                CUR010_OWNER_INTRA_FAC044_ACL:'No s’ha pogut verificar el permís de lectura i escriptura de Gestió de devolucions.',
                CUR010_OWNER_PAY_FAC044_ACL:'PAY DEV no ha rebut l’autorització de Gestió de devolucions.',
                CUR010_OWNER_PAY_FAC044_DISABLED:'El propietari de devolucions no està disponible a PAY DEV.',
                CUR010_OWNER_PAY_SPECIALIST_SCHEMA:'Falta el registre canònic de l’executor especialitzat a PAY o WEB DEV.',
                CUR010_OWNER_WEB_CHILD_SCHEMA:'Falten taules auxiliars del circuit de baixa o especialitzat a WEB DEV.'
            };
            const reason=reasons[result.owner_reason]||'El circuit de baixa o Gestió de devolucions no està disponible a DEV.';
            const incident=/^[a-f0-9]{16}$/.test(result.reference??'')?' Incidència: '+result.reference+'.':'';
            return {done:false,text:'No s’ha iniciat l’anul·lació. '+reason+' No s’ha modificat cap matrícula.'+incident};
        }
        if (result?.status === 'SPECIALIST_EXECUTOR_UNAVAILABLE')
            return {done:false,text:'No s’ha iniciat l’anul·lació: falta un executor especialitzat o una classificació acreditada. No s’han donat de baixa les matrícules.'};
        if (result?.status === 'STALE_EDITION' || result?.status === 'ALREADY_TARGET')
            return {done:false,text:'Estat obsolet o ja assolit; no acredita l’execució ni l’enviament. Revisa la lectura.'};
        const technical = {
            CUR010_ADMISSION_TABLE_REQUIRED:'Falta la taula auxiliar intra_cur010_edition_admission de WEB DEV. Cal completar la migració d’anul·lacions.',
            CUR010_WEB_SCHEMA_UNAVAILABLE:'Falten elements de l’esquema acadèmic WEB DEV.',
            CUR010_DB_PERMISSION_DENIED:'La connexió no té els permisos necessaris.',
            CUR010_DB_LOCKED:'La base de dades està ocupada.',
            CUR010_RUNTIME_ERROR:'Error intern de PHP.',
            CUR010_PAY_GATE:'PAY DEV no ha acreditat els requisits del circuit.',
            CUR010_PAY_ACL:'PAY DEV no ha acreditat el permís de l’operació.',
            CUR010_PAY_CONNECTION:'PAY DEV no ha acreditat la connexió central.',
            CUR010_ECONOMIC_API_UNAVAILABLE:'L’API econòmica de PAY DEV no està disponible.',
            CUR010_EDITION_BUSY:'Una altra operació està bloquejant aquesta edició.',
            CUR010_DATABASE_ERROR:'Error de base de dades.',
            CUR010_ORIGINAL_RECOVERY_REQUIRED:'Ja existeix una anul·lació original. Conserva la referència i comunica-la a Developer.',
            CUR010_ADMISSION_UNQUALIFIED:'No s’han pogut verificar les condicions tècniques d’admissió de l’anul·lació a WEB/PAY DEV.',
            CUR010_ADMISSION_SCHEMA_REQUIRED:'L’esquema auxiliar d’admissió de WEB DEV no és compatible. Cal revisar les taules i els índexs de la migració PHP.',
            CUR010_PAY_SCHEMA_UNAVAILABLE:'Falten elements de l’esquema econòmic a PAY DEV. Cal comprovar les migracions.',
            CUR010_ADMISSION_BUSY:'Hi ha una anul·lació pendent de conciliació per a aquesta edició.',
            CUR010_ORIGINAL_ROOT_MISSING:'No hi ha una arrel d’anul·lació amb aquesta referència.',
            CUR010_EDITION_IDENTITY_UNVERIFIED:'No s’ha pogut identificar una única edició amb aquest codi.',
            CUR010_ROOT_IDENTITY_UNVERIFIED:'La referència no correspon a aquesta edició o a l’operador original.',
            CUR010_ROOT_PREVIOUS_STATE_MISMATCH:'L’estat original no coincideix amb l’arrel desada. Revisa ACTIU/PENDENT.',
            CUR010_ECONOMIC_SCOPE:'PAY ha rebutjat l’àmbit de l’operació.',
            SESSION_REQUIRED:'La sessió ha caducat. Torna a iniciar sessió.',
            ACCESS_DENIED:'La sessió o el permís d’edició no són vàlids.'
        };
        const detail = technical[result?.status] || 'Resultat no acreditat.';
        const incident = /^[a-f0-9]{16}$/.test(result?.reference??'') ? ' Incidència: '+result.reference+'.' : '';
        return {done:false,text:detail+incident+(result?.not_started===true?' No s’ha iniciat aquest canvi.':result?.status==='CUR010_ORIGINAL_ROOT_MISSING'?' No s’ha recuperat cap anul·lació; comprova l’estat actual abans de crear-ne una de nova.':' Revisa la referència de l’operació abans de repetir.')};
    };
    // Native dialogs trap focus and restore it on close; Escape is a cancellation.
    const askConfirmation = (title, message, lines, action) => {
        const dialog = root.querySelector('#course-status-confirm-dialog');
        if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return Promise.resolve(false);
        dialog.querySelector('#course-status-confirm-title').textContent = title;
        dialog.querySelector('#course-status-confirm-message').textContent = message;
        const list = dialog.querySelector('#course-status-confirm-list');
        list.replaceChildren(...lines.map(line => element('li','',line)));
        const accept = dialog.querySelector('#course-status-confirm-accept');
        accept.textContent = action;
        dialog.returnValue = 'cancel';
        return new Promise(resolve => {
            const onAccept = () => dialog.close('confirm');
            accept.addEventListener('click', onAccept);
            dialog.addEventListener('close', () => {
                accept.removeEventListener('click', onAccept);
                resolve(dialog.returnValue === 'confirm');
            }, {once:true});
            dialog.showModal();
        });
    };
    const recoverCancellation = async (original, change, key, button, manual=false) => {
        if (!canRecover() || saving || reading || (!manual && uncertain.get(key)!==original.request_id)) return;
        if (!await askConfirmation('Recuperar l’anul·lació original','No es crearà cap anul·lació nova.',
            [original.edition.curs+' · Referència '+original.request_id],'Recupera')) return;
        if (!canRecover() || saving || reading || (!manual && uncertain.get(key)!==original.request_id)) return;
        const csrf=root.querySelector('#course-status-preview-csrf')?.value;
        if (!/^[a-f0-9]{64}$/.test(csrf??'')) return;
        // An explicitly entered Developer reference may repair stale browser
        // state. Do not overwrite another reference until the server proves
        // the requested root; a failed/unknown lookup must preserve it.
        const conflicting=uncertain.has(key) && uncertain.get(key)!==original.request_id;
        if(!conflicting) rememberReference(key,original);
        saving=true; button.disabled=true; updateSaveButton();
        const code=courseCodeKey(original.edition.curs);
        try {
            const response=await fetch('/ajax/cursos/desarCanvisEstatEnviarMsg.php',{
                method:'POST',credentials:'same-origin',cache:'no-store',
                headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                body:JSON.stringify({action:'resume_cancellation',edition:original.edition,from:original.from,to:'ANUL·LAT',reason:'',request_id:original.request_id,fingerprint:null,confirmed:true})
            });
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('unverified');
            const result=await response.json();
            markCancellationBlocked(result);
            const description=describeResult(result,change,original.request_id);
            const rootProven=result.request_id===original.request_id && (validSummary(result.summary,original) ||
                ['ACADEMIC_COMPLETED_TEST_NOTICES','ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE'].includes(result.status));
            const missing=response.status===409&&result.status==='CUR010_ORIGINAL_ROOT_MISSING';
            const terminal=(response.ok&&description.done&&!description.testOnly) || missing;
            if(conflicting && rootProven) rememberReference(key,original);
            operationResult(code,description.text+' Referència: '+original.request_id, terminal?null:b=>recoverCancellation(original,change,key,b,manual),result,original);
            if (response.ok&&description.testOnly) {
                rememberReference(key,original,'QA_STAGED');
                if (operationKey(code)===key) proposals.delete(code);
                button.disabled=!canRecover();
            } else if (terminal) {
                if(uncertain.get(key)===original.request_id) forgetReference(key);
                if (operationKey(code)===key && description.done) proposals.delete(code);
                if (manual) button.disabled=!canRecover(); else button.remove();
            } else button.disabled=!canRecover();
        } catch {
            operationResult(code,'Resultat incert. Conserva la referència original: '+original.request_id,b=>recoverCancellation(original,change,key,b,manual),null,original);
            button.disabled=!canRecover();
        } finally {
            saving=false;updateSaveButton();await search();
        }
    };
    const confirmProposals = async () => {
        // Server-rendered readiness is advisory only. Every POST still
        // reauthorizes and checks the private execution bridge.
        if (!canConfirm() || saving || reading || saveButton()?.disabled || !edition || !proposals.size || proposalBlocked()) return;
        const csrf = root.querySelector('#course-status-preview-csrf')?.value;
        const [any,mes] = JSON.parse(edition);
        if (!/^[a-f0-9]{64}$/.test(csrf??'') || !/^20[0-9]{2}$/.test(any) ||
            !/^(0[1-9]|1[0-2])$/.test(mes) || !globalThis.crypto?.getRandomValues) return;
        const batch = [...proposals];
        if (batch.some(([code,change]) => !/^[A-Za-z0-9_-]{1,50}$/.test(code) ||
            rows.get(code)?.from !== change.from || uncertain.has(operationKey(code)))) return;
        const selectedEdition = edition;
        if (!await askConfirmation('Desar canvis i enviar', batch.length === 1 ?
            'Es desarà aquest canvi real a DEV.' : 'Es desaran aquests '+batch.length+' canvis reals a DEV, un per un.',
            batch.map(([code,change])=>code+' · '+labels[change.from]+' → '+labels[change.to]),'Desa canvis i envia')) return;
        if (saving || reading || proposalBlocked() || edition!==selectedEdition || batch.length!==proposals.size ||
            batch.some(([code,change])=>proposals.get(code)!==change || uncertain.has(operationKey(code)))) return;
        saving = true; updateSaveButton();
        const button = saveButton();
        button?.setAttribute('aria-busy','true');
        active?.abort();
        impactRequest?.abort();
        const frozenImpacts = new Map(impacts);
        // Keep unresolved references visible across subsequent independent saves.
        const controls = [...root.querySelectorAll('button,input,select')].filter(el=>el!==button);
        const states = controls.map(el=>el.disabled);
        controls.forEach(el=>{el.disabled=true;});
        let attempted = 0;
        try {
            for (const [code,change] of batch) {
                attempted++;
                const requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
                const key = operationKey(code);
                const frozenImpact = frozenImpacts.get(code);
                const fingerprint = change.to === '0' && frozenImpact?.code===code &&
                    frozenImpact.edition===edition && frozenImpact.from===change.from ? frozenImpact.fingerprint : null;
                const original={action:'confirm',edition:{any,mes,curs:code},from:labels[change.from],
                    to:labels[change.to],reason:'',request_id:requestId,fingerprint,confirmed:true};
                rememberReference(key,original);
                const retry=change.to==='0'?button=>recoverCancellation(original,change,key,button):null;
                try {
                    const response = await fetch('/ajax/cursos/desarCanvisEstatEnviarMsg.php',{
                        method:'POST', credentials:'same-origin',cache:'no-store',
                        headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                        body:JSON.stringify(original)
                    });
                    if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('unverified');
                    const result=await response.json();
                    markCancellationBlocked(result);
                    const description=describeResult(result,change,requestId);
                    const blockedBeforeRoot=response.status===409 && ['SPECIALIST_EXECUTOR_UNAVAILABLE','CHILD_OWNER_UNAVAILABLE'].includes(result.status);
                    const notStarted=result.not_started===true;
                    operationResult(code,description.text+' Referència: '+requestId,notStarted || blockedBeforeRoot || (response.ok && description.done && !description.testOnly)?null:retry,result,original);
                    // No new root or enrollment effects: don't show a false
                    // recovery button. Keep the operation reference for inspection.
                    if (notStarted || blockedBeforeRoot) {forgetReference(key); break;}
                    if (!response.ok || !description.done) {
                        proposals.delete(code); // uncertain reference remains locked, independent selections remain available
                        break;
                    }
                    if (description.testOnly) rememberReference(key,original,'QA_STAGED');
                    else forgetReference(key);
                    proposals.delete(code);
                } catch {
                    operationResult(code,'Resultat incert. No repetir; referència: '+requestId,retry,null,original);
                    proposals.delete(code);
                    break;
                }
            }
        } finally {
            for (const [code] of batch.slice(attempted)) {
                operationResult(code,'No executat: el lot s’ha aturat en el canvi anterior. No s’ha enviat cap ordre per a aquest curs.');
            }
            controls.forEach((el,i)=>{el.disabled=states[i];});
            if (!canRecover()) for (const control of root.querySelectorAll('#course-status-recover button, button[data-course-recover]')) control.disabled=true;
            saving=false; button?.removeAttribute('aria-busy'); updateSaveButton();
            // Always reload authoritative state, never paint proposed results.
            await search();
        }
    };
    const clearImpact = () => {
        impactRequest?.abort(); impactRequest = null;
        const panel = root.querySelector('#course-status-impact');
        const body = root.querySelector('#course-status-impact-body');
        const message = root.querySelector('#course-status-impact-message');
        if (panel?.open) panel.close();
        if (body) body.replaceChildren();
        if (message) message.textContent = '';
    };
    const previewCancellation = async (code) => {
        const change = proposals.get(code);
        const selectedEdition=edition;
        const stillCurrent=()=>edition===selectedEdition && proposals.get(code)===change;
        const csrf = root.querySelector('#course-status-preview-csrf')?.value;
        const panel = root.querySelector('#course-status-impact');
        const message = root.querySelector('#course-status-impact-message');
        const body = root.querySelector('#course-status-impact-body');
        if (!change || change.to !== '0' || !['1','P'].includes(change.from) ||
            !edition || !/^[a-f0-9]{64}$/.test(csrf ?? '') || !panel || typeof panel.showModal!=='function' || !message || !body) return;
        const [any,mes] = JSON.parse(edition);
        // Match the exact intersection of the manager and impact reader identity contracts.
        if (!/^20[0-9]{2}$/.test(any) || !/^(0[1-9]|1[0-2])$/.test(mes) || !/^[A-Za-z0-9_-]{1,50}$/.test(code)) {
            clearImpact(); panel.showModal(); message.textContent = 'Identitat d’edició no compatible amb el lector d’impacte.'; return;
        }
        clearImpact(); impacts.delete(code);
        const controller = new AbortController();
        impactRequest = controller;
        panel.showModal(); message.textContent = 'Consultant l’impacte de ' + code + '…';
        try {
            const response = await fetch('/ajax/cursos/desarCanvisEstatEnviarMsg.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: {'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf},
                body: JSON.stringify({action:'preview_cancellation', edition:{any,mes,curs:code}, from:labels[change.from]})
            });
            if (impactRequest !== controller || !stillCurrent()) return;
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                const detail=await response.json().catch(()=>null);
                const ref=/^[a-f0-9]{16}$/.test(detail?.reference??'')?' Referència: '+detail.reference+'.':'';
                const error = response.status === 401 || response.status === 403 ? 'Sessió, permís d’edició o token no vàlid.'
                    : response.status === 409 ? 'L’edició ha canviat o no és inequívoca. Torna a fer la cerca.'
                    : detail?.status==='CUR010_WEB_SCHEMA_UNAVAILABLE'?'Falten elements de l’esquema acadèmic WEB DEV.'
                    : 'Previsualització no disponible.';
                throw new Error(error+ref);
            }
            const result = await response.json();
            if (impactRequest !== controller || !stillCurrent()) return;
            if (result.status !== 'PREVIEW_ONLY' || result.execution_allowed !== false ||
                !/^[a-f0-9]{64}$/.test(result.fingerprint ?? '') || typeof result.html !== 'string')
                throw new Error('Resposta d’impacte no acreditada.');
            // Server-rendered, escaped fragment from CourseCancellationPreviewView; no user HTML.
            body.innerHTML = result.html;
            // Keep the entire fragment inert even if the owner view changes later.
            for (const control of body.querySelectorAll('button,input,select,textarea,fieldset')) control.disabled = true;
            for (const link of body.querySelectorAll('a[href]')) link.removeAttribute('href');
            impacts.set(code,{code, edition, from:change.from, fingerprint:result.fingerprint});
            message.textContent = 'Curs '+code+' · Consulta d’impacte abans de desar.' + (canCancel() ? '' : ' Desament bloquejat.');
        } catch (error) {
            if (impactRequest !== controller || error.name === 'AbortError') return;
            impacts.delete(code); body.replaceChildren();
            message.textContent = error.message || 'Previsualització no disponible.';
        }
    };
    const notice = message => {
        const node = root.querySelector('#course-status-selection-notice');
        if (node) node.textContent = message;
    };
    const showPreview = () => {
        const selection = root.querySelector('#course-status-selection');
        const preview = root.querySelector('#course-status-preview');
        const tbody = root.querySelector('#course-status-preview-rows');
        const count = root.querySelector('#course-status-preview-count');
        if (!preview || !tbody || !count || !selection) return;
        tbody.replaceChildren();
        for (const [code, change] of proposals) {
            const tr = document.createElement('tr');
            const course = element('td','course-status-change-course');
            course.append(element('strong','',code),element('small','',rows.get(code)?.title || ''));
            tr.append(course);
            for (const state of [change.from,change.to]) {
                const td = document.createElement('td');
                td.append(element('span','course-status-state course-status-preview-pill '+colors[state],labels[state]));
                tr.append(td);
            }
            const action = document.createElement('td');
            if (change.to === '0' && ['1','P'].includes(change.from)) {
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'course-status-button';
                button.dataset.courseImpactCode = code; button.textContent = 'Consultar impacte';
                button.disabled = !hasPreview();
                action.append(button);
                if (!canCancel()) action.append(element('small','course-status-cancel-note','Desament bloquejat'));
            } else {
                action.textContent = change.from === '0'
                    ? 'Reactivació acadèmica'
                    : 'Canvi acadèmic';
            }
            tr.append(action); tbody.append(tr);
        }
        count.textContent = proposals.size === 1 ? '1 canvi pendent de desar' : proposals.size+' canvis pendents de desar';
        const cancellationBlocked=[...proposals.values()].some(p=>p.to==='0'&&!canCancel());
        if (cancellationBlocked) count.append(element('span','course-status-cancel-note',' · Treu les anul·lacions bloquejades per desar els canvis ordinaris.'));
        selection.hidden = proposals.size === 0;
        preview.hidden = proposals.size === 0;
        updateSaveButton();
    };
    const paintStates = () => {
        const enabled = canConfirm();
        const focused=document.activeElement?.dataset?.courseStateCode;
        let restoreFocus=null;
        for (const [code, row] of rows) {
            const change = proposals.get(code);
            const state = change?.to ?? row.from;
            const node = document.createElement(enabled && !uncertain.has(operationKey(code)) && cycle.includes(row.from) ? 'button' : 'span');
            node.className = 'course-status-state ' + colors[state] + (change ? ' course-status-changed' : '');
            node.textContent = labels[state];
            if (node.tagName === 'BUTTON') {
                node.type = 'button'; node.dataset.courseStateCode = code;
                node.setAttribute('aria-label', code + ': ' + labels[state] + (change ? ', abans ' + labels[row.from] + ', canvi pendent de desar' : '') + '. Canviar estat');
            }
            if (change) {
                const tag = document.createElement('small');
                tag.className = 'course-status-original';
                tag.textContent = 'Abans: ' + labels[row.from];
                row.cell.closest('tr')?.classList.add('course-status-row-changed');
                row.cell.replaceChildren(node, tag);
            } else {
                row.cell.closest('tr')?.classList.remove('course-status-row-changed'); row.cell.replaceChildren(node);
                if (uncertain.has(operationKey(code))) row.cell.append(element('small','course-status-original course-status-cancel-note','Operació pendent de revisar'));
            }
            if (focused===code && node.tagName==='BUTTON') restoreFocus=node;
        }
        showPreview();
        restoreFocus?.focus({preventScroll:true});
    };
    const bindRows = result => {
        const next = new Map();
        const duplicates = new Set();
        for (const tr of result.querySelectorAll('tbody tr')) {
            if (tr.cells.length !== 7) continue;
            const code = tr.cells[0].textContent.trim();
            const state = tr.cells[5].textContent.trim();
            const from = Object.keys(labels).find(key => labels[key] === state);
            if (!/^[A-Za-z0-9_-]{1,50}$/.test(code) || !from) continue;
            if (next.has(code)) duplicates.add(code);
            else next.set(code, {from, cell: tr.cells[5],title:tr.cells[1].textContent.trim()});
        }
        for (const code of duplicates) next.delete(code);
        let invalid = 0;
        for (const [code, change] of proposals) {
            if (next.get(code)?.from !== change.from) {
                proposals.delete(code); invalid++;
            }
        }
        rows = next;
        if (invalid) notice('S’han descartat canvis seleccionats perquè el curs o l’estat original ha canviat.');
        paintStates();
    };
    const resetProposals = message => {
        clearImpact(); impacts.clear(); proposals.clear();
        paintStates();
        notice(message);
    };
    const fetchHtml = async (path, params, signal) => {
        const response = await fetch(path + '?' + new URLSearchParams(params), {
            method: 'GET', credentials: 'same-origin', cache: 'no-store', signal,
            headers: {'Accept': 'text/html'}
        });
        if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) {
            const detail = await response.json().catch(() => null);
            const candidate=detail?.reference ?? response.headers.get('X-Course-Status-Reference');
            const ref = typeof candidate === 'string' && /^[a-f0-9]{16}$/.test(candidate) ? candidate : '';
            const error = new Error(response.status === 401 ? 'La sessió ha caducat. Torna a iniciar sessió.' :
                response.status === 403 ? 'No tens autorització per consultar aquesta informació.' :
                response.status === 422 ? 'Revisa l’any i el mes seleccionats.' :
                'No s’han pogut carregar els cursos. Torna a provar la cerca.');
            error.reference = ref;
            error.publicMessage = error.message;
            throw error;
        }
        return response.text();
    };
    const setSearchFeedback = (message, tone = 'neutral') => {
        const status = root.querySelector('#course-status-loading');
        const feedback = root.querySelector('#course-status-feedback');
        if (status) status.textContent = message;
        if (feedback) {
            feedback.hidden = !message;
            feedback.dataset.tone = tone;
        }
    };
    const prepareResults = (any, mes) => {
        const heading = root.querySelector('#course-status-fallback-heading');
        if (heading) {
            heading.hidden = false;
            heading.querySelector('h2').textContent = any && mes ? 'Resultats de la cerca ' + mes + '/' + any : 'Resultats de la cerca';
        }
        const actions = root.querySelector('#course-status-actions');
        if (actions) actions.hidden = !canConfirm() && !root.querySelector('#course-status-operation-rows')?.children.length;
    };
    const search = async () => {
        const form = root.querySelector('#course-status-search');
        const result = root.querySelector('#resultats-cerca');
        const panel = root.querySelector('#course-status-results');
        const status = root.querySelector('#course-status-loading');
        if (saving || !form || !result || !status || !form.reportValidity()) return;
        active?.abort();
        const controller = new AbortController();
        active = controller;
        clearImpact(); impacts.clear();
        const data = new FormData(form);
        const requestedEdition = JSON.stringify([data.get('any'), data.get('mes')]);
        if (edition !== requestedEdition) {
            const previousEdition = edition;
            edition = requestedEdition;
            proposals.clear();
            showPreview();
            notice(previousEdition ? 'Edició nova: no es conserven les propostes de l’edició anterior.' : '');
        }
        rows = new Map();
        result.replaceChildren();
        if (panel) panel.hidden = false;
        prepareResults(data.get('any'), data.get('mes'));
        reading = true; updateSaveButton();
        result.setAttribute('aria-busy','true');
        setSearchFeedback('Carregant cursos…', 'loading');
        try {
            const html = await fetchHtml('/ajax/cursos/buscarCursos.php', {
                any: data.get('any'), mes: data.get('mes'), orderBy: order, asc
            }, controller.signal);
            if (active !== controller) return;
            result.innerHTML = html;
            if (!result.querySelector('.course-status-result-header') || !result.querySelector('table')) throw new Error('La resposta de la consulta no és vàlida. Torna a provar la cerca.');
            // Keep the original sortable headers, make them keyboard accessible.
            for (const header of result.querySelectorAll('th.sorting')) {
                const key = header.id.replace(/^th-/, '');
                if (!['codi','titol','estat'].includes(key)) continue;
                const button = document.createElement('button');
                button.type = 'button'; button.dataset.courseSort = key;
                button.textContent = header.textContent;
                header.replaceChildren(button);
                if (order === key) header.setAttribute('aria-sort', asc === '1' ? 'ascending' : 'descending');
            }
            for (const info of result.querySelectorAll('.infoCurs')) {
                const code=info.closest('tr')?.cells[0]?.textContent.trim();
                const any=String(data.get('any')),mes=String(data.get('mes'));
                if (!/^[A-Za-z0-9_-]{1,50}$/.test(code??'') || !/^[1-9][0-9]{3}$/.test(any) || !/^(0[1-9]|1[0-2])$/.test(mes)) {
                    const unavailable=document.createElement('span');unavailable.textContent='Detall no disponible';info.replaceWith(unavailable);continue;
                }
                const link=document.createElement('a');
                link.href='/curs/mostrar-curs/?'+new URLSearchParams({any,mes,curs:code});
                link.target='_blank';link.rel='noopener noreferrer';
                link.className='course-status-info';
                link.title='Informació del curs '+code;
                link.setAttribute('aria-label','Consultar curs '+code+' (nova pestanya)');
                const icon=document.createElement('i');
                icon.className='material-icons';icon.setAttribute('aria-hidden','true');icon.textContent='info';
                link.append(icon);
                info.replaceWith(link);
            }
            bindRows(result);
            if (panel) panel.hidden = false;
            root.querySelector('#course-status-fallback-heading').hidden = true;
            const actions = root.querySelector('#course-status-actions');
            if (actions) actions.hidden = false;
            setSearchFeedback('');
        } catch (error) {
            if (active !== controller || error.name === 'AbortError') return;
            proposals.clear(); rows = new Map(); showPreview();
            notice('No es poden mantenir propostes sense verificar la lectura actual.');
            result.replaceChildren();
            setSearchFeedback((error.publicMessage || 'No s’han pogut carregar els cursos. Torna a provar la cerca.') + (error.reference ? ' Referència: ' + error.reference : ''), 'error');
        } finally {
            if (active === controller) { result.removeAttribute('aria-busy'); reading = false; updateSaveButton(); }
        }
    };
    root.addEventListener('submit', event => {
        if (event.target.id === 'course-status-recover') {
            event.preventDefault();
            if (!canRecover() || saving || reading || !event.target.reportValidity()) return;
            const data=new FormData(event.target);
            const [any,mes,typedCourse,from,request_id]=['any','mes','curs','from','request_id'].map(k=>String(data.get(k)).trim());
            const matching=edition===JSON.stringify([any,mes])?[...rows.keys()].filter(code=>courseCodeKey(code)===courseCodeKey(typedCourse)):[];
            const curs=matching.length===1?matching[0]:typedCourse;
            if (!/^20[0-9]{2}$/.test(any) || !/^(0[1-9]|1[0-2])$/.test(mes) || !/^[A-Za-z0-9_-]{1,50}$/.test(curs) ||
                !['ACTIU','PENDENT'].includes(from) || !/^[a-f0-9]{32}$/.test(request_id)) return;
            const original={action:'resume_cancellation',edition:{any,mes,curs},from,to:'ANUL·LAT',reason:'',request_id,fingerprint:null,confirmed:true};
            recoverCancellation(original,{from:from==='ACTIU'?'1':'P',to:'0'},referenceKey(original),event.target.querySelector('button'),true);
            return;
        }
        if (event.target.id !== 'course-status-search') return;
        event.preventDefault();
        order = 'codi'; asc = '1'; search();
    });
    root.addEventListener('click', event => {
        const close = event.target.closest('[data-course-close]');
        if (close) { close.closest('dialog')?.close('cancel'); return; }
        if (saving) return;
        if (event.target.closest('#guardar-canvis-envia')) { confirmProposals(); return; }
        const impactButton = event.target.closest('button[data-course-impact-code]');
        if (impactButton) { previewCancellation(impactButton.dataset.courseImpactCode); return; }
        if (event.target.closest('#course-status-reset')) {
            resetProposals('Canvis descartats.');
            return;
        }
        const stateButton = event.target.closest('button[data-course-state-code]');
        if (stateButton && canConfirm()) {
            const code = stateButton.dataset.courseStateCode;
            const row = rows.get(code);
            if (!row || uncertain.has(operationKey(code)) || !cycle.includes(row.from)) return;
            clearImpact(); impacts.delete(code);
            const current = proposals.get(code)?.to ?? row.from;
            const to = cycle[(cycle.indexOf(current) + 1) % cycle.length];
            if (to === row.from) proposals.delete(code);
            else proposals.set(code, {from: row.from, to});
            notice('');
            paintStates();
            return;
        }
        const button = event.target.closest('button[data-course-sort]');
        if (!button) return;
        const next = button.dataset.courseSort;
        if (!['codi','titol','estat'].includes(next)) return;
        asc = next === order && asc === '1' ? '0' : '1'; order = next; search();
    });
    root.addEventListener('change', event => {
        if (saving) return;
        if (!event.target.matches('#course-status-search select')) return;
        active?.abort(); active = null; reading = false;
        clearImpact(); proposals.clear(); rows = new Map(); edition = null; showPreview();
        notice('S’han descartat els canvis en canviar l’edició.');
        const result = root.querySelector('#resultats-cerca');
        result?.replaceChildren(); result?.removeAttribute('aria-busy');
        const panel = root.querySelector('#course-status-results');
        if (panel) panel.hidden = false;
        const form = root.querySelector('#course-status-search');
        prepareResults(form?.elements.any.value, form?.elements.mes.value);
        setSearchFeedback('Prem Cerca per actualitzar els resultats.');
    });
    (async () => {
        try {
            root.innerHTML = await fetchHtml('/ajax/mostrarMain.php', {url: route});
            const form = root.querySelector('#course-status-search');
            if (!form) throw new Error('COURSE_STATUS_INVALID_VIEW');
            // Detect partial FTP releases, stale/intercepted CSS or an absent stylesheet.
            if (getComputedStyle(root).getPropertyValue('--cs-ui-revision').trim() !== '20261228-4') {
                const warning = element('p','course-status-asset-warning','L’estil d’aquest apartat no està actualitzat. Revisa el CSS de la versió desplegada i recarrega la pàgina.');
                warning.setAttribute('role','status'); root.prepend(warning);
            }
            root.querySelector('#course-status-impact')?.addEventListener('close', event => {
                if (!event.target.open) { impactRequest?.abort(); impactRequest=null; }
            });
            readReferences();
            for (const [key,original] of pendingReferences) {
                const change={from:Object.keys(labels).find(k=>labels[k]===original.from),to:Object.keys(labels).find(k=>labels[k]===original.to)};
                operationResult(original.edition.curs,
                    (original.state==='QA_STAGED'?'Anul·lació acadèmica confirmada; ACK natural pendent.':'Resultat pendent de verificar; no repetir.')+' Referència: '+original.request_id,
                    original.to==='ANUL·LAT'?button=>recoverCancellation(original,change,key,button):null,null,original);
            }
            if (pendingReferences.size) root.querySelector('#course-status-actions').hidden=false;
            if (form.elements.any.value && form.elements.mes.value) search();
        } catch (error) {
            root.replaceChildren(element('p','course-status-init-error',(error.publicMessage || 'No s’ha pogut carregar l’apartat. Recarrega la pàgina o comprova els permisos.')+(error.reference?' Referència: '+error.reference+'.':'')));
        } finally {
            root.removeAttribute('aria-busy');
        }
    })();
})();
