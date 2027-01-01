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
    const refresh=()=>{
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
        const data=await response.json(); if (!response.ok||data.ok!==true) throw new Error(data.error||'Operació no confirmada.');return data;
    }
    function showStatus(data,context) {
        if (data.resolution==='NOT_FOUND' && data.execution===null && data.request_id===value('usoc-cancel-request') && context===identity()) {
            completed=null;resolved=false;uncertain=false;
            message.textContent='No consta cap resolució guardada. Pots corregir i reenviar amb aquesta mateixa referència; això no acredita cap resultat bancari.';
            return;
        }
        const execution=data.execution;
        if (!execution || execution.OPERATION!=='CANCELLATION' || String(execution.ID_INSC)!==value('usoc-id-insc') || String(execution.IDPAG)!==value('usoc-idpag') || execution.REQUEST_ID!==value('usoc-cancel-request') || context!==identity()) throw new Error('L’estat no correspon a la selecció.');
        completed=execution.STATE==='COMPLETED'?context:null;resolved=false;uncertain=true;
        message.textContent='Resolució SIF: '+execution.STATE+'.'+(completed?' Pots confirmar el tram acadèmic.':' Cal revisar l’operació; no la repeteixis amb una referència nova.');
    }
    get('usoc-cancel-new').addEventListener('click',()=>{
        if(busy||!resolved)return; completed=null;uncertain=false;resolved=false;
        get('usoc-cancel-request').value='';get('usoc-cancel-confirm').checked=false;
        for(const role of ['student','entity']) for(const field of ['fiscal','economic','fiscal_reason','economic_reason','approval','rectification_amount','rectification_reason','refund_amount','refund_reference','refund_movement_date']) get('usoc-cancel-'+role+'-'+field).value='';
        try{if(storageKey())sessionStorage.removeItem(storageKey());}catch(_){}
        message.textContent='Revisa la matrícula i prepara una nova resolució.';refresh();
    });
    get('usoc-cancel-status').addEventListener('click',async()=>{
        if(busy)return;busy=true;refresh();const context=identity();completed=null;resolved=false;uncertain=true;
        try {showStatus(await request({action:'cancellation_execution_status',request_id:value('usoc-cancel-request')}),context);}catch(error){message.textContent=error.message;}finally{busy=false;refresh();}
    });
    get('usoc-cancel-form').addEventListener('input',event=>{if(event.target?.id!=='usoc-cancel-confirm')get('usoc-cancel-confirm').checked=false;});
    get('usoc-cancel-form').addEventListener('submit',async event=>{
        event.preventDefault();if(busy||uncertain||!storageKey()||!get('usoc-cancel-confirm').checked)return;
        const input={reason_code:value('usoc-cancel-code'),effective_at:value('usoc-cancel-date').replace('T',' ')};
        if(input.effective_at.length===16)input.effective_at+=':00';
        for(const role of ['student','entity']) {
            const fiscal=field(role,'fiscal'),economic=field(role,'economic');
            if(!['RECTIFY','NO_FISCAL_EFFECT','DEFER_FISCAL'].includes(fiscal)||!['REFUND','NO_REFUND','DEFER_REFUND'].includes(economic)){message.textContent='Selecciona expressament les dues decisions de cada pagador.';return;}
            input[role]={fiscal_action:fiscal,economic_action:economic,fiscal_reason:field(role,'fiscal_reason'),economic_reason:field(role,'economic_reason')};
            if(fiscal==='RECTIFY')Object.assign(input[role],{rectification_mode:'DIFERENCIES',rectification_amount:field(role,'rectification_amount'),rectification_reason:field(role,'rectification_reason'),uc74_decision_event_uuid:field(role,'approval')});
            if(economic==='REFUND')Object.assign(input[role],{refund_amount:field(role,'refund_amount'),refund_reference:field(role,'refund_reference'),refund_movement_date:field(role,'refund_movement_date')});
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
    get('usoc-cancel-academic').addEventListener('click',async()=>{
        if(busy||completed!==identity())return;const reference=value('usoc-cancel-request'),reason=value('usoc-cancel-reason');if(!reason){message.textContent='Indica el motiu acadèmic de baixa.';return;}const selected=identity();
        busy=true;refresh();
        try {const data=await request({action:'complete_cancellation_academic',request_id:reference,reason});if(data.academic_completed!==true || data.request_id!==reference)throw new Error('Baixa acadèmica no confirmada.');if(identity()!==selected)throw new Error('La selecció ha canviat; consulta la baixa '+reference);completed=null;resolved=true;message.textContent='Baixa acadèmica i Moodle confirmades. Els pendents fiscals o econòmics s’han de resoldre separadament.';}catch(error){message.textContent=error.message+' Conserva la mateixa referència per recuperar la baixa.';}finally{busy=false;refresh();}
    });
    function restoreReference(){
        const key=storageKey();
        completed=null;resolved=false;uncertain=false;
        get('usoc-cancel-confirm').checked=false;
        get('usoc-cancel-form').reset?.();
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
        completed=null;resolved=false;uncertain=true;get('usoc-cancel-confirm').checked=false;
        message.textContent='Comprova la referència de baixa abans de continuar.';
        refresh();
    });
    restoreReference();
})();
