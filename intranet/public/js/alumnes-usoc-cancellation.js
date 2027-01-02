(() => {
    'use strict';
    const get=id=>document.getElementById(id);
    if (!get('usoc-cancellation')) return;
    const value=id=>get(id).value.trim(), field=(role,key)=>value('usoc-cancel-'+role+'-'+key);
    const identity=()=>JSON.stringify([value('usoc-id-insc'),value('usoc-idpag'),value('usoc-cancel-request')]);
    const storageKey=()=> {
        const ids=[value('usoc-id-insc'),value('usoc-idpag')];
        return ids.every(id=>/^[1-9][0-9]{0,18}$/.test(id)) ? 'uc013-cancellation-reference:'+ids.join(':') : null;
    };
    const openingKey=storageKey(), openingReference=value('usoc-cancel-request');
    const message=get('usoc-cancel-message'); let busy=false, completed=null, uncertain=false, resolved=false;
    const reasonField=get('usoc-cancel-reason');
    const skip=get('usoc-cancel-skip'), retry=get('usoc-cancel-retry');
    let retryFor=null;
    let reviewed=null;
    get('usoc-cancel-confirm').addEventListener('change',()=>{reviewed=identity();});
    function noticeSummary(results) {
        if (!results) return '';
        const values=Object.values(results);
        const pending=values.some(v=>!['sent','duplicate'].includes(v));
        retryFor=pending?identity():null;
        if(values.includes('review')) return ' Hi ha avisos amb resultat incert. Revisa’ls abans de reenviar.';
        return pending?' Hi ha avisos pendents d’enviament.':' Avisos enviats.';
    }
    let frozen=false;
    const refresh=()=>{
        if(skip) skip.disabled=busy||frozen||completed!==identity();
        if(retry) retry.hidden=busy||retryFor!==identity();
        reasonField.readOnly=busy||frozen;
        reasonField.disabled=completed!==identity();
        const selection=get('usoc-cancel-selection');
        if(selection) selection.textContent=storageKey()
            ? 'Inscripció '+value('usoc-id-insc')+' · IDPAG '+value('usoc-idpag')
            : 'Indica la inscripció i l’IDPAG abans de continuar.';
        for(const id of ['usoc-id-insc','usoc-idpag','usoc-cancel-request']) get(id).readOnly=busy;
        get('usoc-cancel-execute').disabled=busy||uncertain||!storageKey();
        get('usoc-cancel-status').disabled=busy||!storageKey()||!value('usoc-cancel-request');
        get('usoc-cancel-new').disabled=busy||!resolved;
        get('usoc-cancel-academic').disabled=busy||completed!==identity();
    };
    async function request(payload) {
        const csrf=document.querySelector('meta[name="csrf-token-alumnes-lifecycle"]')?.content||'';
        const response=await fetch('/ajax/alumnes/sifUsoc.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(payload)});
        if(response.status===401) throw new Error('La sessió ha caducat. Torna a entrar i recupera la baixa amb la mateixa referència.');
        const data=await response.json(); if (!response.ok||data.ok!==true) throw new Error(data.error||'Operació no confirmada.');return data;
    }
    function showStatus(data,context) {
        if (data.resolution==='NOT_FOUND' && data.execution===null && data.request_id===value('usoc-cancel-request') && context===identity()) {
            completed=null;resolved=false;uncertain=false;retryFor=null;
        if(skip) skip.checked=false;
            message.textContent='No consta cap resolució guardada. Pots corregir i reenviar amb aquesta mateixa referència; això no acredita cap resultat bancari.';
            return;
        }
        const execution=data.execution;
        if (!execution || execution.OPERATION!=='CANCELLATION' || String(execution.ID_INSC)!==value('usoc-id-insc') || String(execution.IDPAG)!==value('usoc-idpag') || execution.REQUEST_ID!==value('usoc-cancel-request') || context!==identity()) throw new Error('L’estat no correspon a la selecció.');
        completed=null;resolved=false;uncertain=true;frozen=false;
        if(execution.STATE!=='COMPLETED'){
            message.textContent='Resolució SIF pendent de revisió. Conserva la referència i no repeteixis l’operació.';
            return;
        }
        const lines=['Resolució econòmica registrada al SIF.'];
        const fiscal=new Map([['RECTIFY','Rectificació'],['NO_FISCAL_EFFECT','Sense efecte fiscal'],['DEFER_FISCAL','Decisió fiscal pendent']]);
        const economic=new Map([['REFUND','Retorn registrat al SIF'],['NO_REFUND','Sense retorn'],['DEFER_REFUND','Decisió sobre el retorn pendent']]);
        for(const [role,label] of [['student','Alumne'],['entity','Entitat']]){
            const decision=data.decisions?.[role];
            const tax=fiscal.get(decision?.fiscal_action), refund=economic.get(decision?.economic_action);
            if(tax && refund) lines.push(label+' · '+tax+' · '+refund);
        }
        const academic=data.academic;
        retryFor=null;
        if(skip) skip.checked=academic?.skip_student===true;
        switch(academic?.state){
            case 'COMPLETE':
                if(typeof academic.skip_student==='boolean') retryFor=context;
                resolved=true;
                reasonField.value='';
                lines.push('Baixa acadèmica ja registrada a WEB. No cal repetir cap pas a Moodle.');
                break;
            case 'READY':
                completed=context;
                lines.push('Queda pendent la baixa acadèmica. Indica el motiu i confirma-la.');
                break;
            case 'PENDING':
                completed=context;
                frozen=typeof academic.reason==='string' && !!academic.reason.trim();
                if(frozen) reasonField.value=academic.reason;
                lines.push(frozen?'Motiu original recuperat. Continua la mateixa baixa acadèmica.'
                    :'Baixa acadèmica iniciada. Introdueix el mateix motiu original per reprendre-la.');
                break;
            case 'FORBIDDEN':lines.push('No tens permís per tramitar la baixa acadèmica.');break;
            case 'REVIEW':lines.push('La matrícula o la baixa registrada requereix revisió.');break;
            default:lines.push('No s’ha pogut verificar WEB. Recupera l’estat abans de continuar.');
        }
        message.textContent=lines.join('\n');
    }
    get('usoc-cancel-new').addEventListener('click',()=>{
        if(busy||!resolved)return;
        get('usoc-id-insc').value='';
        get('usoc-idpag').value='';
        restoreReference();
        get('usoc-id-insc').focus?.();
        message.textContent='Selecciona una altra matrícula per preparar la baixa.';
    });
    get('usoc-cancel-status').addEventListener('click',async()=>{
        if(busy)return;busy=true;const context=identity();completed=null;resolved=false;uncertain=true;refresh();
        try {showStatus(await request({action:'cancellation_execution_status',request_id:value('usoc-cancel-request')}),context);}catch(error){message.textContent=error.message;}finally{busy=false;refresh();}
    });
    function decisionInput(){
        const input={reason_code:value('usoc-cancel-code'),effective_at:value('usoc-cancel-date').replace('T',' ')};
        if(input.effective_at.length===16)input.effective_at+=':00';
        for(const role of ['student','entity']) {
            const fiscal=field(role,'fiscal'),economic=field(role,'economic');
            if(!['RECTIFY','NO_FISCAL_EFFECT','DEFER_FISCAL'].includes(fiscal)||!['REFUND','NO_REFUND','DEFER_REFUND'].includes(economic)){message.textContent='Selecciona expressament les dues decisions de cada pagador.';return;}
            input[role]={fiscal_action:fiscal,economic_action:economic,fiscal_reason:field(role,'fiscal_reason'),economic_reason:field(role,'economic_reason')};
            if(fiscal==='RECTIFY')Object.assign(input[role],{rectification_mode:'DIFERENCIES',rectification_amount:field(role,'rectification_amount'),rectification_reason:field(role,'rectification_reason'),uc74_decision_event_uuid:field(role,'approval')});
            if(economic==='REFUND')Object.assign(input[role],{refund_amount:field(role,'refund_amount'),refund_reference:field(role,'refund_reference'),refund_movement_date:field(role,'refund_movement_date')});
        }
        return input;
    }
    const panels=[];
    for(const role of ['student','entity']){
        const node=key=>get('usoc-cancel-'+role+'-'+key);
        if(!node('classification'))continue;
        let fingerprint='', revision=0;
        function invalidate(){
            revision++;
            fingerprint='';
            node('approval').value='';
            node('summary').textContent='';
            node('approve').disabled=true;
            node('classification').hidden=field(role,'fiscal')!=='RECTIFY';
        }
        panels.push(invalidate);
        get('usoc-cancel-form').addEventListener('change',event=>{
            const id=event.target?.id||'';
            if(id==='usoc-cancel-confirm')return;
            if(id.startsWith('usoc-cancel-'+role+'-') && !['type','basis','facts'].some(key=>id===node(key).id)
                || ['usoc-cancel-code','usoc-cancel-date'].includes(id))invalidate();
        });
        for(const key of ['type','basis','facts']) node(key).addEventListener('input',()=>{
            revision++;
            if(node('approval').value)invalidate();
        });
        async function classify(approve){
            if(busy||uncertain||!storageKey()||field(role,'fiscal')!=='RECTIFY')return;
            const input=decisionInput();
            if(!input)return;
            if(!value('usoc-cancel-request'))get('usoc-cancel-request').value='cancel-'+crypto.randomUUID();
            const request_id=value('usoc-cancel-request'), context=identity(), stamp=revision;
            const payload={action:approve?'cancellation_approve_fiscal':'cancellation_approval_status',
                request_id,payer_role:role,id_insc:value('usoc-id-insc'),idpag:value('usoc-idpag'),input};
            if(approve){
                if(!fingerprint||!field(role,'type')||!field(role,'basis')||!field(role,'facts')){
                    message.textContent='Revisa la proposta i completa la classificació fiscal.';return;
                }
                Object.assign(payload,{proposal_fingerprint:fingerprint,invoice_type:field(role,'type'),
                    legal_basis:field(role,'basis'),business_facts:field(role,'facts')});
            }
            busy=true;refresh();get('usoc-cancel-confirm').checked=false;
            node('approve').disabled=true;node('approval').value='';node('summary').textContent='';
            try{
                try{sessionStorage.setItem(storageKey(),request_id);}catch(_){}
                const data=await request(payload);
                if(context!==identity()||revision!==stamp||data.request_id!==request_id||data.payer_role!==role
                    ||!data.invoice_uuid||!/^[a-f0-9]{64}$/.test(data.proposal_fingerprint)
                    ||(approve&&data.proposal_fingerprint!==fingerprint)||data.review_required)
                    throw new Error('Torna a consultar la proposta fiscal.');
                fingerprint=data.proposal_fingerprint;
                const event=data.approval?.decision_event_uuid;
                if(event)node('approval').value=event;
                node('summary').textContent='Factura '+data.invoice_uuid+' · '+data.amount+' € · '+data.reason+
                    (event?' · Classificació aprovada '+data.approval.invoice_type:' · Pendent d’aprovació');
                node('approve').disabled=!!event;
                message.textContent='Revisa les decisions dels dos pagadors abans de confirmar la baixa.';
            }catch(error){invalidate();message.textContent=error.message+' Consulta la proposta abans de repetir l’aprovació.';}
            finally{busy=false;refresh();}
        }
        node('preview').addEventListener('click',()=>classify(false));
        node('approve').addEventListener('click',()=>classify(true));
    }
    get('usoc-cancel-form').addEventListener('input',event=>{if(event.target?.id!=='usoc-cancel-confirm')get('usoc-cancel-confirm').checked=false;});
    get('usoc-cancel-form').addEventListener('submit',async event=>{
        event.preventDefault();if(busy||uncertain||!storageKey()||!get('usoc-cancel-confirm').checked)return;
        if (reviewed!==identity()) {
            get('usoc-cancel-confirm').checked=false;
            message.textContent='Ha canviat la inscripció. Revisa les decisions abans de confirmar.';
            return;
        }
        const input=decisionInput();
        if(!input)return;
        for(const role of ['student','entity']) {
            if(input[role].fiscal_action==='RECTIFY'&&!input[role].uc74_decision_event_uuid){
                message.textContent='Consulta i aprova la rectificació de cada pagador abans de continuar.';
                return;
            }
        }
        if(!value('usoc-cancel-request')) get('usoc-cancel-request').value='cancel-'+crypto.randomUUID();
        const reference=value('usoc-cancel-request'); const selected=identity();
        try {if(storageKey())sessionStorage.setItem(storageKey(),reference);}catch(_){}
        busy=true;uncertain=true;completed=null;refresh();
        try {
            await request({action:'execute_cancellation',request_id:reference,id_insc:value('usoc-id-insc'),idpag:value('usoc-idpag'),input});
            if(identity()!==selected)throw new Error('La selecció ha canviat.');
            showStatus(await request({action:'cancellation_execution_status',request_id:reference}),selected);
        }catch(error){message.textContent=error.message+' Consulta l’estat amb la mateixa referència.';}finally{busy=false;get('usoc-cancel-confirm').checked=false;refresh();}
    });
    retry?.addEventListener('click',async()=>{
        if(busy||retryFor!==identity())return;
        busy=true;refresh();
        try {
            const data=await request({action:'retry_cancellation_notices',request_id:value('usoc-cancel-request')});
            message.textContent='Baixa registrada.'+noticeSummary(data.notices);
        } catch(error) {message.textContent=error.message;} finally {busy=false;refresh();}
    });
    get('usoc-cancel-academic').addEventListener('click',async()=>{
        if(busy||completed!==identity())return;const reference=value('usoc-cancel-request'),reason=value('usoc-cancel-reason');if(!reason){message.textContent='Indica el motiu acadèmic de baixa.';return;}const selected=identity();
        busy=true;completed=null;refresh();
        try {const data=await request({action:'complete_cancellation_academic',request_id:reference,reason,skip_student:skip?.checked===true});if(data.academic_completed!==true || data.request_id!==reference)throw new Error('Baixa acadèmica no confirmada.');if(identity()!==selected)throw new Error('La selecció ha canviat; consulta la baixa '+reference);completed=null;resolved=true;reasonField.value='';message.textContent='Baixa acadèmica i Moodle confirmades. Els pendents fiscals o econòmics s’han de resoldre separadament.'+noticeSummary(data.notices);}catch(error){message.textContent=error.message+' Conserva la mateixa referència per recuperar la baixa.';}finally{busy=false;refresh();}
    });
    function restoreReference(){
        const key=storageKey();frozen=false;
        completed=null;resolved=false;uncertain=false;
        get('usoc-cancel-confirm').checked=false;
        get('usoc-cancel-form').reset?.();
        panels.forEach(reset=>reset());
        get('usoc-cancel-reason').value='';
        let saved='';
        try { saved=key && sessionStorage.getItem(key) || ''; }catch(_){}
        if (key && key===openingKey && openingReference) saved=openingReference;
        get('usoc-cancel-request').value=saved;
        uncertain=!!saved;
        message.textContent=saved?'Consulta l’estat de la baixa pendent abans de continuar.':'';
        refresh();
    }
    for(const id of ['usoc-id-insc','usoc-idpag']) get(id).addEventListener('input',restoreReference);
    get('usoc-cancel-request').addEventListener('input',()=>{
        panels.forEach(reset=>reset());
        frozen=false;reasonField.value='';completed=null;resolved=false;uncertain=true;get('usoc-cancel-confirm').checked=false;
        message.textContent='Comprova la referència de baixa abans de continuar.';
        refresh();
    });
    restoreReference();
})();
