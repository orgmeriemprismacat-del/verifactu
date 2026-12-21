// Exercise the actual history action guard (rather than a duplicate policy).
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const item={case_id:'c1',version:3,resolution:'TRANSFER_PROJECTION_PENDING',manage:true,transfer_projection_status:'PENDING'};
const event={action:'transfer_pending',version:3,transfer_projection_status:'PENDING'};
const inbox={dataset:{transferRecovery:'1'}};
const context={editable:true,staleCases:new Set(),document:{getElementById:()=>inbox}};
const guard=source.slice(source.indexOf('    const transferRecovery=h=>'),source.indexOf('    const recovery=h=>'));
assert.ok(guard.length>300);
vm.runInNewContext('const $=id=>document.getElementById(id);globalThis.render=(c,h)=>{'+guard+'return transferRecovery(h)};',context);
assert.match(context.render(item,event),/data-recover="3" data-transfer="1"/);
for(const patch of [{manage:false},{resolution:'TRANSFERRED'},{transfer_projection_status:'ACKNOWLEDGED'},
    {transfer_projection_status:'REVIEW'},{version:4}])assert.equal(context.render({...item,...patch},event),'');
for(const patch of [{action:'COMPLETED'},{version:'3'},{version:2},{transfer_projection_status:'REVIEW'}])
    assert.equal(context.render(item,{...event,...patch}),'');
inbox.dataset.transferRecovery='0';assert.equal(context.render(item,event),'');
inbox.dataset.transferRecovery='1';context.staleCases.add('c1');assert.equal(context.render(item,event),'');
context.staleCases.clear();context.editable=false;assert.equal(context.render(item,event),'');
assert.ok(source.includes("button.dataset.transfer==='1'?'recover_transfer_projection':'recover_projection'"));
console.log('PASS FAC044 reserved transfer recovery history scope, flags and ACL');
