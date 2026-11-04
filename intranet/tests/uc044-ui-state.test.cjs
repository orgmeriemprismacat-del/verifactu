const fs=require('node:fs');
const vm=require('node:vm');
const assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../public/js/facturacio-relacions.js'),'utf8');
class Element {
  constructor(tag='div'){this.tag=tag;this.children=[];this.events={};this.dataset={};this.hidden=false;this.disabled=false;this.checked=false;this.value='';this.textContent='';}
  append(...nodes){this.children.push(...nodes);}
  replaceChildren(...nodes){this.children=nodes;}
  addEventListener(name,fn){(this.events[name]??=[]).push(fn);}
  querySelectorAll(){return this.inputs??[];}
  async fire(name){for(const fn of this.events[name]??[])await fn({preventDefault(){}});}
}
function boot(storage=new Map(),storageMode={}){
  const ids=['uc044','message','fields','lookup','invoice','planning','link','operation','target','reason','preview','ack','confirm','difference','evidence','maintenance','history','invoiceInfo','sources','links','historyRows','older'];
  const nodes=Object.fromEntries(ids.map(id=>[id,new Element()]));
  nodes.uc044.dataset={actor:'fixture-actor-hash',csrf:'synthetic-csrf',write:'1'};
  nodes.lookup.inputs=[nodes.invoice,new Element('button')];
  nodes.link.value='1';nodes.operation.value='REPAIR_GROUP';nodes.target.value='700';nodes.reason.value='MAPPING_MISMATCH';
  const queue=[],calls=[];let serial=0;
  const context={document:{getElementById:id=>nodes[id],createElement:tag=>new Element(tag)},
    sessionStorage:{
      getItem:key=>storageMode.readAsMissing?null:storage.get(key)??null,
      setItem:(key,value)=>{if(storageMode.rejectWrites)throw new Error('SecurityError');if(!storageMode.dropWrites)storage.set(key,value);},
      removeItem:key=>storage.delete(key)
    },
    crypto:{randomUUID:()=>`00000000-0000-4000-8000-${String(++serial).padStart(12,'0')}`},
    setTimeout,clearTimeout,AbortController,fetch:async(url,options)=>{
      calls.push({url,payload:JSON.parse(options.body),options});const next=queue.shift();
      if(next instanceof Error)throw next;
      if(!next)throw new Error('Unexpected request');
      return {status:next.status??200,json:async()=>next.data};
    }};
  vm.runInNewContext(source,context,{filename:'facturacio-relacions.js'});
  return {nodes,queue,calls,storage};
}
const uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
const snapshot={invoice:{TIPUS_FACTURA:'F1',ESTAT_FACTURA:'ISSUED'},relations:[{SOURCE_TYPE:'INSCRIPCIO',SOURCE_ID:'<img src=x onerror=alert(1)>',FACTURA_RELACIONADA:700,ID_FACTURA_LINIA:9,RELATION_RESOLUTION:'DIRECT'}],
  links:[{ID:1,FACTURA_RELACIONADA:999,TIPUS_DOCUMENT:'INVOICE',SYNC_STATE:'REVIEW_REQUIRED'}]};
const before={FACTURA_RELACIONADA:999,SYNC_STATE:'REVIEW_REQUIRED',SIF_UUID_FACTURA:uuid};
const after={...before,FACTURA_RELACIONADA:700,SYNC_STATE:'VERIFIED'};
async function lookup(b){b.nodes.invoice.value=uuid;b.queue.push({data:{ok:true,snapshot}},{data:{ok:true,history:[],next_cursor:null}});await b.nodes.lookup.fire('submit');}
async function preview(b){b.queue.push({data:{ok:true,preview:{before,after,fingerprint:'f'.repeat(64)}}});await b.nodes.planning.fire('submit');}
const tests=[];
tests.push(['preview_requires_human_acknowledgement',async()=>{
  const b=boot();await lookup(b);await preview(b);assert.equal(b.nodes.confirm.disabled,true);
  b.nodes.ack.checked=true;await b.nodes.ack.fire('change');assert.equal(b.nodes.confirm.disabled,false);
}]);
tests.push(['untrusted_source_is_text_not_html',async()=>{
  const b=boot();await lookup(b);const all=[];function walk(n){all.push(n);n.children.forEach(walk);}walk(b.nodes.sources);
  assert.ok(all.some(n=>n.textContent==='<img src=x onerror=alert(1)>'));
  assert.ok(all.every(n=>n.tag!=='img'));
}]);
tests.push(['editing_a_preview_invalidates_confirmation',async()=>{
  const b=boot();await lookup(b);await preview(b);await b.nodes.planning.fire('input');
  assert.equal(b.nodes.preview.hidden,true);assert.equal(b.nodes.confirm.disabled,true);
}]);
tests.push(['lost_response_preserves_exact_command_and_locks_new_work',async()=>{
  const b=boot();await lookup(b);await preview(b);b.nodes.ack.checked=true;b.queue.push(new Error('lost response'));
  await b.nodes.confirm.fire('click');assert.equal(b.storage.size,1);assert.equal(b.nodes.fields.disabled,true);
  const sent=b.calls.at(-1).payload;b.queue.push({data:{ok:true,status:'APPLIED',uuid_item:'receipt'}});
  await b.nodes.confirm.fire('click');assert.deepEqual(b.calls.at(-1).payload,sent);
  assert.equal(b.storage.size,0);assert.equal(b.nodes.fields.disabled,false);
}]);
tests.push(['reload_restores_the_same_pending_command',async()=>{
  const b=boot();await lookup(b);await preview(b);b.nodes.ack.checked=true;b.queue.push(new Error('timeout'));await b.nodes.confirm.fire('click');
  const sent=b.calls.at(-1).payload;const reloaded=boot(b.storage);
  assert.equal(reloaded.nodes.fields.disabled,true);assert.equal(reloaded.nodes.confirm.disabled,false);
  reloaded.queue.push({data:{ok:true,status:'APPLIED',uuid_item:'receipt'}});await reloaded.nodes.confirm.fire('click');
  assert.deepEqual(reloaded.calls[0].payload,sent);assert.equal(b.storage.size,0);
}]);
tests.push(['recorded_conflict_requires_a_new_preview',async()=>{
  const b=boot();await lookup(b);await preview(b);b.nodes.ack.checked=true;
  b.queue.push({status:409,data:{ok:false,status:'REVIEW_REQUIRED',uuid_item:'receipt'}});await b.nodes.confirm.fire('click');
  assert.equal(b.storage.size,0);assert.equal(b.nodes.confirm.disabled,true);assert.equal(b.nodes.preview.hidden,true);
}]);
tests.push(['storage_exception_blocks_confirm_before_network',async()=>{
  const b=boot(new Map(),{rejectWrites:true});await lookup(b);await preview(b);b.nodes.ack.checked=true;
  const before=b.calls.length;await b.nodes.confirm.fire('click');
  assert.equal(b.calls.length,before);
  assert.equal(b.storage.size,0);
  assert.equal(b.nodes.fields.disabled,false);
  assert.equal(b.nodes.preview.hidden,false);
  assert.match(b.nodes.message.textContent,/No es pot desar/);
}]);
tests.push(['storage_silent_drop_blocks_confirm_before_network',async()=>{
  const b=boot(new Map(),{dropWrites:true});await lookup(b);await preview(b);b.nodes.ack.checked=true;
  const before=b.calls.length;await b.nodes.confirm.fire('click');
  assert.equal(b.calls.length,before);
  assert.equal(b.storage.size,0);
  assert.equal(b.nodes.fields.disabled,false);
}]);
tests.push(['operator_page_denies_clickjacking_and_cross_origin_resources',async()=>{
  const page=fs.readFileSync(require('node:path').join(__dirname,'../facturacio-relacions.php'),'utf8');
  assert.match(page,/header\('X-Frame-Options: SAMEORIGIN'\)/);
  assert.match(page,/frame-ancestors 'self'/);
  assert.match(page,/script-src 'self'/);
  assert.match(page,/connect-src 'self'/);
}]);
tests.push(['server_outage_never_claims_success',async()=>{
  const b=boot();await lookup(b);await preview(b);b.nodes.ack.checked=true;
  b.queue.push({status:503,data:{ok:false,retry_same_command:true}});await b.nodes.confirm.fire('click');
  assert.equal(b.storage.size,1);assert.match(b.nodes.message.textContent,/no està confirmat/);
}]);
(async()=>{let failed=0;for(const [name,run]of tests){try{await run();process.stdout.write('[PASS] '+name+'\n');}catch(e){failed++;process.stdout.write('[FAIL] '+name+': '+e.message+'\n');}}
process.stdout.write(JSON.stringify({suite:'UC044_UI_V8_DOM_DOUBLE',passed:tests.length-failed,failed,browser_executed:false})+'\n');process.exitCode=failed?1:0;})();
