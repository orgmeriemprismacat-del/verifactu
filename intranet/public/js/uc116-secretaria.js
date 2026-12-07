'use strict';
(()=>{
    const el=id=>document.getElementById(id);
    const csrf=document.querySelector('meta[name="uc116-csrf"]')?.content||'';
    const scope=document.querySelector('meta[name="uc116-actor-scope"]')?.content||'';
    const canWrite=document.body.getAttribute('data-uc116-can-write')==='1';
    const api='/ajax/uc116-justificants.php';
    const validate=v=>/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(v);
    const list=el('uc116-list');
    const display=el('uc116-preview-status');
    const review=el('uc116-review');
    let preview=null, selected=null, next=null, busy=false;
    async function request(action,params={},raw=false){
        const body=new URLSearchParams({action,csrf,...params});
        const response=await fetch(api,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
            headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body});
        if(raw){if(!response.ok)throw new Error('UC116_DOWNLOAD_NOT_CONFIRMED');return response;}
        const data=await response.json().catch(()=>null);
        if(!response.ok||data?.ok!==true)throw new Error('UC116_CASE_REVIEW_REQUIRED');
        return data;
    }
    function reset(id){
        selected=id;preview=null;review.hidden=true;el('uc116-download').disabled=true;
        el('uc116-validation').value=id||'';display.textContent='';
    }
    async function queue(append=false){
        if(busy)return;busy=true;el('uc116-refresh').disabled=true;
        try{
            const data=await request('list',{after:append?(next||''):''});
            if(!append)list.replaceChildren();
            for(const item of data.queue.entries){
                if(!validate(item.uuid_validation))continue;
                const li=document.createElement('li');
                const button=document.createElement('button');button.type='button';
                button.textContent=[item.course_code,item.edition,item.uuid_validation].join(' · ');
                button.addEventListener('click',()=>{reset(item.uuid_validation);open();});
                li.append(button);list.append(li);
            }
            next=data.queue.next_after;
            el('uc116-more').hidden=!data.queue.has_more;
            el('uc116-queue-status').textContent='Expedients amb accés de lectura explícit.';
        }catch(_){el('uc116-queue-status').textContent='No es pot consultar la cua autoritzada.';}
        finally{busy=false;el('uc116-refresh').disabled=false;}
    }
    async function open(){
        if(busy)return;
        const id=el('uc116-validation').value.trim();
        reset(id);
        if(!validate(id)){display.textContent='Identificador no vàlid.';return;}
        busy=true;
        try {
            const data=await request('preview',{uuid_validation:id});
            if(data.preview.uuid_validation!==id||!(/^[a-f0-9]{64}$/.test(data.preview.content_hash)))
                throw new Error('UC116_PREVIEW_INVALID');
            preview=data.preview;
            display.textContent='Document privat de '+data.preview.size_bytes+' bytes; format '+data.preview.mime_type+'.';
            el('uc116-download').disabled=false;
            review.hidden=!canWrite;el('uc116-reviewed').checked=false;
            el('uc116-decision-status').textContent='Obre el document abans de decidir.';
        }catch(_){display.textContent='El cas no està pendent, no té prova única o no tens permís.';}
        finally{busy=false;}
    }
    async function download(){
        if(busy||!preview||preview.uuid_validation!==selected)return;
        busy=true;
        try {
            const res=await request('download',{uuid_validation:selected},true);
            const blob=await res.blob();
            if(blob.size<1||blob.size>2097152||blob.type!==preview.mime_type)throw new Error('UC116_BYTES_CHANGED');
            const url=URL.createObjectURL(blob);
            const anchor=document.createElement('a');anchor.href=url;anchor.download='justificant-privat';
            document.body.append(anchor);anchor.click();anchor.remove();
            setTimeout(()=>URL.revokeObjectURL(url),15000);
        }catch(_){display.textContent='No es pot descarregar aquesta prova. Torna a revisar el cas.';
            preview=null;review.hidden=true;el('uc116-download').disabled=true;}
        finally{busy=false;}
    }
    function requestKey(id){return 'uc116:secretaria:'+scope+':'+id;}
    async function resolve(){
        if(!canWrite||busy||!preview||preview.uuid_validation!==selected||!el('uc116-reviewed').checked)return;
        const decision=el('uc116-decision').value;
        if(!['APPROVED','REJECTED'].includes(decision))return;
        const storageKey=requestKey(selected);
        let saved=null;
        try{saved=JSON.parse(sessionStorage.getItem(storageKey)||'null');}catch(_){ }
        if(saved && (saved.decision!==decision || saved.content_hash!==preview.content_hash)){
            el('uc116-decision-status').textContent='Hi ha un reintent anterior diferent. Cal reconciliar.';return;
        }
        const requestId=saved?.id||crypto?.randomUUID?.();
        if(!requestId){el('uc116-decision-status').textContent='Navegador sense reintents segurs.';return;}
        if(!saved){sessionStorage.setItem(storageKey,JSON.stringify({id:requestId,decision,content_hash:preview.content_hash}));}
        busy=true;
        try{
            const data=await request('resolve',{uuid_validation:selected,request_id:requestId,decision,content_hash:preview.content_hash});
            const projection=data.result.projection_status;
            if(data.result.status!==decision
                ||!['PENDING_PROJECTION','PROJECTED','AWAITING_RECONFIRMATION'].includes(projection)
                ||(projection!=='PENDING_PROJECTION'&&data.result.idempotency_reused!==true)) {
                throw new Error('UC116_NOT_COMMITTED');
            }
            sessionStorage.removeItem(storageKey);
            el('uc116-decision-status').textContent=projection==='PENDING_PROJECTION'
                ? 'Decisió registrada al SIF. La projecció comercial i els avisos encara són pendents.'
                : 'La decisió ja consta registrada i la projecció comercial es troba al seu estat confirmat.';
            preview=null;review.hidden=true;el('uc116-download').disabled=true;
        }catch(_){el('uc116-decision-status').textContent='Confirmació incerta: conserva la pestanya i repeteix el mateix sentit.';}
        finally{busy=false;}
    }
    el('uc116-refresh').addEventListener('click',()=>queue(false));
    el('uc116-more').addEventListener('click',()=>queue(true));
    el('uc116-preview').addEventListener('click',open);
    el('uc116-download').addEventListener('click',download);
    el('uc116-resolve').addEventListener('click',resolve);
    queue();
})();

