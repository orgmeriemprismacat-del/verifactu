'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const script=fs.readFileSync(require('node:path').join(__dirname,'../public/js/sif-payment-link-admin.js'),'utf8');
const identity={source:'PACK',idpag:'9007199254740993'};
const version='9007199254740995';
function result(v='0',status='INITIAL',overrides={}) {
  return {...identity,version:v,status,can_rotate:true,can_revoke:status!=='REVOKED',
    url:status==='ROTATED'?'https://pay-dev.prisma.cat/pagaments/gp4.PACK.'+v+'.synthetic_token':null,
    expires_at:status==='ROTATED'?new Date(Date.now()+3600000).toISOString():null,...overrides};
}
function setup() {
  const elements={}, handlers={}, calls=[], responses=[], copied=[];
  const node=id=>elements[id]??=( {value:'',checked:false,disabled:false,hidden:false,textContent:'',dataset:{},
    addEventListener(type,fn){handlers[id+':'+type]=fn;},setAttribute(){},focus(){},select(){}});
  node('payment-link-grouped').dataset={api:'/ajax/test',csrf:'synthetic_csrf'};
  node('grouped-source').value=identity.source;
  node('grouped-idpag').value=identity.idpag;
  const fetch=async (url,options)=>{
    calls.push(JSON.parse(options.body));
    assert.equal(url,'/ajax/test');assert.equal(options.credentials,'same-origin');
    assert.equal(options.headers['X-CSRF-Token'],'synthetic_csrf');
    const item=await responses.shift();
    assert.ok(item,'Unexpected fetch');
    return {ok:item.status===200,status:item.status,json:async()=>({ok:true,result:item.result})};
  };
  vm.runInNewContext(script,{document:{getElementById:id=>id==='payment-link-admin'?null:node(id)},
    window:{addEventListener:(type,fn)=>{handlers['window:'+type]=fn;}},
    navigator:{clipboard:{writeText:async text=>copied.push(text)}},fetch,Date});
  return {node,calls,responses,copied,fire:(id,type)=>handlers[id+':'+type]({preventDefault(){}}),
    read:()=>handlers['grouped-invitation-form:submit']({preventDefault(){}}),
    confirm(){node('grouped-confirm').checked=true;handlers['grouped-confirm:change']();}};
}
test('mutation requires a fresh read and explicit confirmation',async()=>{
  const h=setup();
  await h.fire('grouped-rotate','click');assert.equal(h.calls.length,0);
  h.responses.push({status:200,result:result()});await h.read();
  assert.equal(h.node('grouped-rotate').disabled,true);
  await h.fire('grouped-rotate','click');assert.equal(h.calls.length,1);
});
test('CAS uses exact decimal IDPAG/version, URL is copied only on request',async()=>{
  const h=setup();
  h.responses.push({status:200,result:result(version,'ROTATED')});await h.read();
  assert.equal(h.calls[0].idpag,identity.idpag);assert.equal(h.calls[0].expected_version,undefined);
  assert.equal(h.copied.length,0);await h.fire('grouped-copy','click');assert.equal(h.copied.length,1);
  h.confirm();const next='9007199254740996';
  h.responses.push({status:200,result:result(next,'ROTATED')});await h.fire('grouped-rotate','click');
  assert.equal(h.calls[1].expected_version,version);assert.equal(h.calls[1].confirmed,true);
  assert.match(h.node('grouped-url').value,new RegExp(next));
  assert.equal(h.node('grouped-confirm').checked,false);
});
test('a stale response revokes the browser snapshot, requires another read',async()=>{
  const h=setup();h.responses.push({status:200,result:result(version,'ROTATED')});await h.read();
  h.confirm();h.responses.push({status:409});await h.fire('grouped-revoke','click');
  assert.equal(h.node('grouped-url').value,'');assert.equal(h.node('grouped-rotate').disabled,true);
  await h.fire('grouped-revoke','click');assert.equal(h.calls.length,2);
});
test('changing IDPAG before an in-flight reply ignores that response',async()=>{
  const h=setup();let done;h.responses.push(new Promise(r=>{done=r;}));
  const pending=h.read();h.node('grouped-idpag').value='123';h.fire('grouped-idpag','input');
  done({status:200,result:result(version,'ROTATED')});await pending;
  assert.equal(h.node('grouped-url').value,'');assert.equal(h.node('grouped-rotate').disabled,true);
});
test('off-origin, expired or mismatched capability is rejected',async()=>{
  for (const bad of [{url:'https://example.invalid/pay'},{expires_at:'2000-01-01T00:00:00Z'},{idpag:'123'}]){
    const h=setup();h.responses.push({status:200,result:result(version,'ROTATED',bad)});await h.read();
    assert.equal(h.node('grouped-url').value,'');assert.equal(h.node('grouped-rotate').disabled,true);
  }
});
test('revocation clears the link and cannot be accidentally repeated',async()=>{
  const h=setup();h.responses.push({status:200,result:result(version,'ROTATED')});await h.read();
  h.confirm();h.responses.push({status:200,result:result('9007199254740996','REVOKED')});
  await h.fire('grouped-revoke','click');assert.equal(h.node('grouped-url').value,'');assert.equal(h.node('grouped-revoke').disabled,true);
  await h.fire('grouped-revoke','click');assert.equal(h.calls.length,2);
});
