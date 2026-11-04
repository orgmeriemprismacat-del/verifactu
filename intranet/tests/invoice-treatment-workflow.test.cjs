'use strict';
const assert = require('node:assert/strict');
const api = require('../public/js/invoice-treatment-workflow.js');
class Element {
 constructor(doc,tag){this.ownerDocument=doc;this.tag=tag;this.children=[];this.events={};this.disabled=false;this.value='';this._text='';}
 append(...nodes){nodes.forEach(n=>this.appendChild(n));}
 appendChild(n){this.children.push(n);return n;}
 setAttribute(){}
 addEventListener(type,fn){(this.events[type]||=[]).push(fn);}
 click(){if(!this.disabled)(this.events.click||[]).forEach(f=>f());}
 input(){(this.events.input||[]).forEach(f=>f());}
 set textContent(v){this._text=String(v);this.children=[];}
 get textContent(){return this._text+this.children.map(n=>n.textContent).join('');}
 set innerHTML(v){throw Error('Unsafe HTML rendering');}
}
const settle=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 const uuid='11111111-1111-4111-8111-111111111111',calls=[];
 let confirm=true,lost=false,pendingRelease=null,checks=0;
 const ok=(condition,label)=>{assert.ok(condition,label);checks++;};
 const doc={defaultView:{confirm:()=>confirm},createElement(tag){return new Element(this,tag);},getElementById(id){return id==='treatment-facts'?facts:null;}};
 const facts=new Element(doc,'textarea');facts.value='Fets documentats de correcció de destinatari';
 const panel=new Element(doc,'section');
 const fetch=async(url,options)=>{
  assert.equal(url,'/intranet-dev/ajax/alumnes/sifTractamentFacturaAccio.php');assert.equal(options.method,'POST');assert.equal(options.credentials,'same-origin');assert.equal(options.cache,'no-store');
  const body=JSON.parse(options.body);calls.push({body,headers:options.headers});
  let state;
  switch(body.action){
   case 'context':state='NONE';break;
   case 'load_approved':state='APPROVED';break;
   case 'propose':state='PROPOSED';break;
   case 'approve':state='APPROVED';break;
   case 'preview':state='PREVIEWED';break;
   case 'confirm':if(lost)throw Error('Synthetic lost response');state='COMMITTED';break;
   case 'status':state='COMMITTED';break;
   default:throw Error('Unknown browser action');
  }
  if(pendingRelease)await new Promise(resolve=>{pendingRelease=resolve;});
  return {ok:true,json:async()=>({ok:true,state,csrf:'a'.repeat(64),view_token:'b'.repeat(64),can_execute:true,
   classification:{decision:'RECTIFICATION',invoice_type:'R4',rectification_mode:'SUBSTITUCIO'},
   billing:{name:'<img src=x onerror=alert(1)>',nif:'12345678Z'},totals:{total:'120.00'},
   preview:state==='PREVIEWED'?{totals:{total:'120.00'},fiscal_effect:{amount:'0.00'}}:null,
   execution:state==='COMMITTED'?{num_visible:'R2026/1'}:null})};
 };
 const dirtyEvents=[];
 const ui=api.mount(panel,{uuid,fetch,confirm:()=>confirm,dirty:v=>dirtyEvents.push(v),billing:{name:'Original',nif:'12345678Z'}});
 await settle();ok(calls.length===1&&calls[0].body.action==='context','initial load is read/recovery only');
 ok(ui.canLeave(),'read-only initial state may enter the canonical UC076 circuit');
 ok(ui.buttons.propose.disabled===false&&ui.buttons.confirm.disabled===true,'execution requires an approved preview');
 ui.buttons.propose.click();await settle();
 ok(!('amount'in calls.at(-1).body)&&!('classification'in calls.at(-1).body),'browser sends facts, not a fiscal decision');
 ok(calls.at(-1).headers['X-CSRF-Token']==='a'.repeat(64),'CSRF accompanies action');
 ok(ui.summary.textContent.includes('<img src=x'),'server text is rendered literally without HTML');
 confirm=false;const before=calls.length;ui.buttons.approve.click();await settle();ok(calls.length===before,'cancelled human confirmation sends nothing');
 confirm=true;ui.buttons.approve.click();await settle();
 ok(calls.at(-1).body.confirmed===true&&!('proposal_uuid'in calls.at(-1).body),'approval selects server-held proposal');
 ok(ui.buttons.preview.disabled===false&&ui.buttons.confirm.disabled===true,'approval does not auto-preview or auto-issue');
 ui.buttons.preview.click();await settle();ok(ui.buttons.confirm.disabled===false,'canonical preview enables explicit confirm');
 lost=true;ui.buttons.confirm.click();await settle();
 ok(calls.at(-1).body.action==='confirm'&&!('expected_fingerprint'in calls.at(-1).body)&&!('correction'in calls.at(-1).body),'confirm does not accept a browser snapshot/fingerprint');
 ok(ui.buttons.confirm.disabled&&ui.buttons.preview.disabled&&!ui.buttons.status.disabled,'lost response requires status');
 ok(!ui.canLeave(),'uncertain UC005 result cannot be abandoned by the UC076 handoff');
 ui.fields.address.input();ok(!ui.canLeave(),'editing a local field cannot erase uncertainty for navigation');
 ui.discard();ok(!ui.canLeave(),'discarding a draft cannot erase uncertainty for navigation');
 const confirms=calls.filter(c=>c.body.action==='confirm').length;
 ui.buttons.status.click();await settle();ok(ui.summary.textContent.includes('R2026/1'),'status displays correlated result');
 ok(ui.canLeave(),'known recovered result allows navigation');
 ok(calls.filter(c=>c.body.action==='confirm').length===confirms,'recovery never resends confirm');
 ok(ui.buttons.confirm.disabled,'known success cannot be confirmed again');
 ui.fields.address.value='New address';ui.fields.address.input();ok(ui.buttons.approve.disabled&&ui.buttons.confirm.disabled,'edited facts invalidate local proposal controls');
 ui.buttons.load_approved.click();await settle();ok(calls.at(-1).body.action==='load_approved'&&Object.keys(calls.at(-1).body).length===2,'existing approval is requested without client-selected snapshot or ID');
 ok(ui.buttons.preview.disabled===false&&ui.buttons.confirm.disabled===true,'existing approval still needs a fresh explicit preview');
 ui.fields.address.value='';facts.value='';facts.input();ok(dirtyEvents.at(-1)===false,'clearing facts with unchanged billing clears the unsaved-draft marker');
 pendingRelease=true;const pending=ui.request('status');await settle();panel.isConnected=false;const beforeLate=dirtyEvents.length;pendingRelease();await pending;ok(dirtyEvents.length===beforeLate,'late detached response cannot change the next invoice draft marker');
 const unavailable=api.mount(new Element(doc,'section'),{uuid,confirm:()=>true,fetch:async()=>{throw Error('Synthetic disabled UC005 context');}});
 await settle();ok(unavailable.canLeave(),'unavailable read-only UC005 context does not block independent UC076 entry');
 const dirtyMarkers=[];
 const clean=api.mount(new Element(doc,'section'),{uuid,dirty:v=>dirtyMarkers.push(v),confirm:()=>true,fetch:async()=>{throw Error('Synthetic read-only failure');}});
 await settle();facts.value='';facts.input();ok(dirtyMarkers.at(-1)===false,'clearing facts with unchanged recipient does not leave a false dirty marker');
 clean.fields.address.value='Changed address';clean.fields.address.input();ok(dirtyMarkers.at(-1)===true,'recipient changes still protect unsaved data');
 console.log(`Invoice treatment browser workflow: ${checks} PASS (DOM/fetch fixtures; no real HTTP)`);
})().catch(e=>{console.error(e);process.exit(1);});
