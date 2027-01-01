'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
let checks=0;const check=(a,b)=>{assert.deepEqual(a,b);checks++;};
function harness(saved=new Map(),initial=''){
 const ids=['usoc-cancellation','usoc-cancel-request','usoc-cancel-code','usoc-cancel-date','usoc-cancel-confirm','usoc-cancel-status','usoc-cancel-form','usoc-cancel-execute','usoc-cancel-academic','usoc-cancel-new','usoc-cancel-message','usoc-cancel-reason','usoc-id-insc','usoc-idpag'];
 for(const role of ['student','entity'])for(const key of ['fiscal','economic','fiscal_reason','economic_reason','approval','rectification_amount','rectification_reason','refund_amount','refund_reference','refund_movement_date'])ids.push('usoc-cancel-'+role+'-'+key);
 const nodes=Object.fromEntries(ids.map(id=>[id,{value:'',checked:false,disabled:false,textContent:'',events:{},addEventListener(e,fn){this.events[e]=fn;}}]));
 const queue=[],calls=[];
 nodes['usoc-id-insc'].value='88';nodes['usoc-idpag'].value='188';nodes['usoc-cancel-request'].value=initial;
 vm.runInNewContext(fs.readFileSync('intranet/public/js/alumnes-usoc-cancellation.js','utf8'),{document:{getElementById:id=>nodes[id],querySelector:()=>({content:'csrf'})},crypto:{randomUUID:()=> '11111111-1111-4111-8111-111111111111'},sessionStorage:{setItem:(k,v)=>saved.set(k,v),getItem:k=>saved.get(k),removeItem:k=>saved.delete(k)},fetch:async(url,o)=>{calls.push(JSON.parse(o.body));let data=queue.shift();if(data instanceof Error)throw data;if(typeof data==='function')data=data();return {ok:true,json:async()=>data};}});
 nodes['usoc-id-insc'].value='88';nodes['usoc-idpag'].value='188';
 return {nodes,queue,calls,saved,emit:async(id,event='click')=>nodes[id].events[event]({preventDefault(){}})};
}
(async()=>{
 const h=harness();check(h.calls.length,0);check(h.nodes['usoc-cancel-academic'].disabled,true);
 h.nodes['usoc-cancel-confirm'].checked=true;await h.emit('usoc-cancel-form','submit');check(h.calls.length,0);
 for(const role of ['student','entity']){h.nodes['usoc-cancel-'+role+'-fiscal'].value='DEFER_FISCAL';h.nodes['usoc-cancel-'+role+'-economic'].value='DEFER_REFUND';}
 h.nodes['usoc-cancel-code'].value='CANCEL_REQUEST';h.nodes['usoc-cancel-date'].value='2026-10-26T12:00:00';
 const execution={STATE:'COMPLETED',OPERATION:'CANCELLATION',ID_INSC:88,IDPAG:188,REQUEST_ID:'cancel-11111111-1111-4111-8111-111111111111'};
 h.queue.push({ok:true},{ok:true,execution,academic:{state:'READY'}});await h.emit('usoc-cancel-form','submit');
 check(h.calls[0].action,'execute_cancellation');check(h.calls[0].input.student.fiscal_action,'DEFER_FISCAL');check(h.calls[1].action,'cancellation_execution_status');check(h.nodes['usoc-cancel-academic'].disabled,false);
 check(h.nodes['usoc-cancel-new'].disabled,true);
 const reopened=harness(h.saved);
 check(reopened.nodes['usoc-cancel-request'].value,execution.REQUEST_ID);
 check(reopened.nodes['usoc-cancel-execute'].disabled,true);
 reopened.nodes['usoc-id-insc'].value='89';await reopened.emit('usoc-id-insc','input');
 check(reopened.nodes['usoc-cancel-request'].value,'');
 reopened.nodes['usoc-id-insc'].value='88';reopened.nodes['usoc-idpag'].value='189';await reopened.emit('usoc-idpag','input');
 check(reopened.nodes['usoc-cancel-request'].value,'');
 reopened.nodes['usoc-idpag'].value='188';await reopened.emit('usoc-idpag','input');
 check(reopened.nodes['usoc-cancel-request'].value,execution.REQUEST_ID);
 const freshTab=harness(new Map(),execution.REQUEST_ID);
 check(freshTab.nodes['usoc-cancel-academic'].disabled,true);check(freshTab.nodes['usoc-cancel-execute'].disabled,true);
 check(freshTab.calls,[]);
 check([...h.saved.values()],[execution.REQUEST_ID]);h.nodes['usoc-cancel-reason'].value='Calendari';h.queue.push({ok:true,academic_completed:true,request_id:execution.REQUEST_ID});await h.emit('usoc-cancel-academic');check(h.calls[2].action,'complete_cancellation_academic');check(h.nodes['usoc-cancel-academic'].disabled,true);
 await h.emit('usoc-cancel-new');check(h.nodes['usoc-cancel-execute'].disabled,true);check(h.nodes['usoc-id-insc'].value,'');check(h.saved.size,1);
 const f=harness();f.nodes['usoc-cancel-request'].value=execution.REQUEST_ID;f.queue.push({ok:true,execution:{...execution,ID_INSC:999}});await f.emit('usoc-cancel-status');check(f.nodes['usoc-cancel-academic'].disabled,true);
 const lost=harness();lost.nodes['usoc-cancel-request'].value=execution.REQUEST_ID;
 lost.nodes['usoc-cancel-confirm'].checked=true;lost.nodes['usoc-cancel-date'].value='2026-10-26T12:00:00';lost.nodes['usoc-cancel-code'].value='CANCEL_REQUEST';
 for(const role of ['student','entity']){lost.nodes['usoc-cancel-'+role+'-fiscal'].value='DEFER_FISCAL';lost.nodes['usoc-cancel-'+role+'-economic'].value='DEFER_REFUND';}
 lost.queue.push(new Error('Synthetic timeout'));await lost.emit('usoc-cancel-form','submit');check(lost.nodes['usoc-cancel-execute'].disabled,true);
 lost.queue.push({ok:true,resolution:'NOT_FOUND',request_id:'another-reference',execution:null});await lost.emit('usoc-cancel-status');check(lost.nodes['usoc-cancel-execute'].disabled,true);
 lost.queue.push({ok:true,resolution:'NOT_FOUND',request_id:execution.REQUEST_ID,execution:null});await lost.emit('usoc-cancel-status');check(lost.nodes['usoc-cancel-execute'].disabled,false);check(lost.nodes['usoc-cancel-request'].value,execution.REQUEST_ID);check([...lost.saved.values()],[execution.REQUEST_ID]);
 lost.nodes['usoc-cancel-confirm'].checked=true;await lost.emit('usoc-cancel-form','input');check(lost.nodes['usoc-cancel-confirm'].checked,false);
 const wrong=harness();wrong.nodes['usoc-cancel-request'].value=execution.REQUEST_ID;wrong.queue.push({ok:true,execution:{...execution,OPERATION:'COURSE_CHANGE'}});await wrong.emit('usoc-cancel-status');check(wrong.nodes['usoc-cancel-academic'].disabled,true);check(wrong.nodes['usoc-cancel-new'].disabled,true);
 const stale=harness();stale.nodes['usoc-cancel-request'].value=execution.REQUEST_ID;stale.queue.push({ok:true,execution,academic:{state:'READY'}});await stale.emit('usoc-cancel-status');stale.nodes['usoc-cancel-reason'].value='Motiu';
 stale.queue.push(()=>{stale.nodes['usoc-id-insc'].value='999';return {ok:true,academic_completed:true,request_id:execution.REQUEST_ID};});await stale.emit('usoc-cancel-academic');check(stale.nodes['usoc-cancel-message'].textContent.includes('La selecció ha canviat'),true);check(stale.nodes['usoc-cancel-academic'].disabled,true);
 const replay=harness(new Map(),execution.REQUEST_ID);
 for(const state of ['UNAVAILABLE','REVIEW','FORBIDDEN',undefined,'COMPLETE']){
    replay.queue.push({ok:true,execution,academic:{state}});
    await replay.emit('usoc-cancel-status');
    check(replay.nodes['usoc-cancel-academic'].disabled,true);
    check(replay.nodes['usoc-cancel-execute'].disabled,true);
    check(replay.nodes['usoc-cancel-new'].disabled,state!=='COMPLETE');
 }
 const decisions={student:{fiscal_action:'NO_FISCAL_EFFECT',economic_action:'NO_REFUND'},entity:{fiscal_action:'DEFER_FISCAL',economic_action:'DEFER_REFUND'}};
 replay.queue.push({ok:true,execution,decisions,academic:{state:'PENDING',reason:'Petició'}});
 await replay.emit('usoc-cancel-status');
 check(replay.nodes['usoc-cancel-reason'].value,'Petició');
 check(replay.nodes['usoc-cancel-reason'].readOnly,true);
 check(replay.nodes['usoc-cancel-message'].textContent.includes('Entitat · Decisió fiscal pendent'),true);
 check(replay.nodes['usoc-cancel-academic'].disabled,false);
 replay.queue.push(new Error('Lost academic reply'));
 await replay.emit('usoc-cancel-academic');
 check(replay.nodes['usoc-cancel-academic'].disabled,true);
 replay.queue.push({ok:true,execution,academic:{state:'COMPLETE'}});
 await replay.emit('usoc-cancel-status');
 await replay.emit('usoc-cancel-academic');
 check(replay.calls.filter(c=>c.action==='complete_cancellation_academic').length,1);
 check(replay.calls.filter(c=>c.action==='execute_cancellation').length,0);
 console.log('UC013 cancellation UI: '+checks+' assertions PASS');
})();
