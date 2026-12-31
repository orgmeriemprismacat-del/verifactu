'use strict';
// Exercise the real historical payer JS with an isolated DOM and scripted
// responses. No calls to WEB/PAY or real enrollment data.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(process.argv[2]||path.join(__dirname,'../public/js/uc1764-payer-contact.js'),'utf8');
class Element {
    constructor(){this.value='';this.textContent='';this.children=[];this.handlers={};this.disabled=false;}
    addEventListener(event,handler){this.handlers[event]=handler;}
    append(...children){this.children.push(...children);}
    replaceChildren(...children){this.children=children;}
    checkValidity(){return true;}
    fire(event,arg){return this.handlers[event]?.(arg);}
}
const ids={};
const doc={getElementById(id){return ids[id]??=new Element();},querySelector(){return {content:'fixture'};},createElement(){return new Element();}};
const el=id=>doc.getElementById('uc1764-'+id);
const replies=[],requests=[];
const fetch=async (url,options)=>{
    requests.push({url,body:JSON.parse(options.body),headers:options.headers});
    return await replies.shift();
};
const response=(body,ok=true)=>({ok,json:async()=>body});
const data=(id=8,changed=false)=>({id_insc:id,idpag:12,changed,history:[{PAYER_NAME:'Example'}],deliveries:[{STATUS:'SENT'}]});
vm.runInNewContext(source,{document:doc,fetch,confirm:()=>true});
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const empty=()=>{assert.equal(el('result').children.length,0);assert.equal(el('deliveries').children.length,0);};
async function read(body,ok=true){replies.push(response(body,ok));el('history').fire('click');await tick();}
(async()=>{
    el('id').value='8';
    await read({ok:true,data:data()});
    assert.equal(el('result').children.length,1);assert.equal(el('deliveries').children.length,1);
    el('id').value='9';el('id').fire('input');empty();
    await read({ok:true,data:data(9)});assert.equal(el('result').children.length,1);
    assert.equal(el('status').textContent,'Historial consultat.');
    await read({ok:false,message:'503 fixture'},false);empty();assert.equal(el('status').textContent,'503 fixture');
    await read({ok:true,data:data(8)});empty();assert.match(el('status').textContent,/acreditar/);
    await read({ok:true,data:{...data(9),history:null}});empty();
    await read({ok:true,data:{...data(9),history:[],deliveries:[]}});assert.match(el('status').textContent,/No hi ha canvis/);
    let resolve;replies.push(new Promise(r=>resolve=r));el('history').fire('click');
    assert.equal(el('id').disabled,true);empty();
    const count=requests.length;el('history').fire('click');assert.equal(requests.length,count);
    resolve(response({ok:true,data:data(9)}));await tick();assert.equal(el('id').disabled,false);
    el('name').value='Example';el('email').value='example@example.invalid';
    replies.push(response({ok:true,data:data(9,false)}));el('payer-form').fire('submit',{preventDefault(){}});await tick();empty();
    assert.match(el('status').textContent,/acreditar/);
    const beforeRetry=requests.length;el('payer-form').fire('submit',{preventDefault(){}});await tick();
    assert.equal(requests.length,beforeRetry);assert.match(el('status').textContent,/Consulta l’historial/);
    await read({ok:false,message:'503 fixture'},false);
    const beforeFailedRetry=requests.length;el('payer-form').fire('submit',{preventDefault(){}});await tick();
    assert.equal(requests.length,beforeFailedRetry);
    await read({ok:true,data:data(9)});
    replies.push(response({ok:true,data:data(9,true)}));el('payer-form').fire('submit',{preventDefault(){}});await tick();
    assert.match(el('status').textContent,/Canvi registrat/);
    assert.deepEqual(requests[0].body,{action:'READ',id_insc:8});
    assert.equal(requests[0].headers['X-CSRF-Token'],'fixture');
    assert.equal(requests.at(-1).body.reason,'SECRETARIA_PAYER_CONTACT_CHANGE');
    console.log('PASS payer contact history: selection, successful/failed reads, wrong scope, busy lock, uncertain-write recovery and acknowledged writes.');
})().catch(err=>{console.error(err);process.exitCode=1;});
