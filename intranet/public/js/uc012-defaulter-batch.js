/* FAC-028: orchestrate the existing per-enrollment AJAX commands. No new writer. */
(function (root,factory) {
    'use strict';
    if (typeof module==='object' && module.exports) module.exports=factory(require('./uc012-claim-batch-result.js'));
    else root.Uc012DefaulterBatch=factory(root.Uc012ClaimBatchResult);
})(typeof window!=='undefined'?window:this,function(tracker) {
    'use strict';
    const categories=['DEFAULTER_ENTITY','DEFAULTER_STUDENT_NO_CERT','DEFAULTER_STUDENT_CERT'];
    const uuid=value=>typeof value==='string' && /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(value);
    function selection(rows) {
        if (!Array.isArray(rows)||!rows.length||rows.length>100) throw Error('Selecciona entre 1 i 100 inscripcions de la pàgina.');
        const category=rows[0].category;
        if (!categories.includes(category)||rows.some(row=>row.category!==category)) throw Error('Casuística no vàlida');
        const ids=tracker.create(rows.map(row=>row.id)).snapshot().pending;
        return Object.freeze(ids.map(id=>Object.freeze({id,category})));
    }
    const identity=(data,row)=>data?.ok===true && data.status==='PREVIEW' && String(data.id)===row.id
        && data.category===row.category && /^[a-f0-9]{64}$/.test(data.fingerprint||'');
    function queued(data,row) {
        return data?.ok===true && data.status==='QUEUED' && data.case?.source_type==='LEGACY_INSCRIPTION'
            && String(data.case.source_id)===row.id && data.case.state==='OPEN'
            && uuid(data.case.uuid_case) && data.event?.uuid_case===data.case.uuid_case
            && data.event.stage==='DEFAULTER' && data.event.result==='REQUESTED' && uuid(data.event.uuid_event)
            && data.notification?.status==='PENDING' && uuid(data.notification.uuid_notification);
    }
    async function run(rows,request,command,onResult) {
        const batch=tracker.create(rows.map(row=>row.id)),results=[];
        for (const row of rows) {
            let item;
            try { item=await command(row,request); }
            catch (error) { item={...row,state:'ambiguous',reason:'UNCONFIRMED',reference:error?.reference}; }
            results.push(Object.freeze(item));
            const state=batch.settle(row.id,item.state);
            onResult?.(item,state);
        }
        return Object.freeze({results:Object.freeze(results),summary:batch.snapshot()});
    }
    async function verify(rows,request,onResult) {
        let unavailable=false;
        return run(selection(rows),request,async(row,send)=>{
            if (unavailable) return {...row,state:'ambiguous',reason:'SERVICE_UNAVAILABLE'};
            let data;
            try { data=await send({action:'preview',id:row.id,category:row.category}); }
            catch (e) {
                if (e?.code!=='SERVICE_UNAVAILABLE') throw e;
                unavailable=true;
                return {...row,state:'ambiguous',reason:'SERVICE_UNAVAILABLE',reference:e.reference};
            }
            if (!identity(data,row)) return {...row,state:'ambiguous',reason:'UNCONFIRMED'};
            if (data.can_prepare!==true) {
                if (data.reason==='NOTICE_PENDING_REVIEW'&&data.case_state==='OPEN'
                    &&data.notification?.status==='PENDING'&&uuid(data.notification.uuid)) {
                    // Resume only the existing outbox UUID; the delivery worker
                    // independently revalidates policy, payer, link and balance.
                    return {...row,state:'confirmed',reason:'EXISTING_PENDING',uuid:data.notification.uuid};
                }
                return {...row,state:'rejected',reason:data.reason||'REVIEW_REQUIRED'};
            }
            return {...row,state:'confirmed',reason:'ELIGIBLE',fingerprint:data.fingerprint};
        },onResult);
    }
    async function prepare(verified,request,onResult) {
        const rows=verified.filter(row=>row.state==='confirmed'&&row.reason==='ELIGIBLE');
        selection(rows);
        if (rows.some(row=>!/^[a-f0-9]{64}$/.test(row.fingerprint||''))) throw Error('Verificació no vàlida');
        return run(rows,request,async(row,send)=>{
            const data=await send({action:'prepare',id:row.id,category:row.category,fingerprint:row.fingerprint,confirmed:true});
            if (queued(data,row)) return {id:row.id,category:row.category,state:'confirmed',reason:'QUEUED',uuid:data.notification.uuid_notification};
            if (data?.ok===true && data.status==='NOT_QUEUED') return {id:row.id,category:row.category,state:'rejected',reason:'NOT_QUEUED'};
            return {id:row.id,category:row.category,state:'ambiguous',reason:'UNCONFIRMED'};
        },onResult);
    }
    async function deliver(prepared,request,onResult) {
        const rows=prepared.filter(row=>row.state==='confirmed'&&['QUEUED','EXISTING_PENDING'].includes(row.reason));
        selection(rows);
        if (rows.some(row=>!uuid(row.uuid))||new Set(rows.map(row=>row.uuid)).size!==rows.length) throw Error('Notificacions no vàlides');
        return run(rows,request,async(row,send)=>{
            const data=await send({action:'deliver',uuid_notification:row.uuid,mode:'send_qa',confirmed:true});
            const reason=data?.ok===true&&data.uuid_notification===row.uuid&&typeof data.status==='string'?data.status:'UNCONFIRMED';
            return {...row,reason,copy_status:data?.ok===true&&data.uuid_notification===row.uuid?data.copy_status:null,
                state:reason==='QA_ACCEPTED_PROJECTED'?'confirmed':
                    ['FAILED_PRE_SEND','CASE_CLOSED','CANCELLED','FAILED'].includes(reason)?'rejected':'ambiguous'};
        },onResult);
    }
    return Object.freeze({selection,verify,prepare,deliver,queued});
});
