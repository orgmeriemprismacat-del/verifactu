'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const read=p=>fs.readFileSync(path.resolve(__dirname,'../..',p),'utf8');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const controller=read('intranet/app/ajax/facturacio/facturaManual.php');
const portion=(first,next)=>js.slice(js.indexOf(first),js.indexOf(next));
const sandbox={};
vm.createContext(sandbox);
vm.runInContext(portion('  function decimalText(', '  function exactHundredths(')+
  portion('  function normalizeCollectionAmount(', '  function transferDraft(')+
  portion('  function collectionMoney(', '  function updateCollectionControls('),sandbox);
for(const [input,canonical,cents] of [['30','30.00',3000],['30,5','30.50',3050],['30.50','30.50',3050],[' 0,01 ','0.01',1],['00030','30.00',3000],['999999999.99','999999999.99',99999999999]]){
  assert.equal(sandbox.normalizeCollectionAmount(input),canonical);
  assert.equal(sandbox.collectionMoney(canonical),cents);
}
for(const input of ['','-1','1e2','1.001','1,000','1.','1,2.3','1000000000','Infinity'])
  assert.equal(sandbox.normalizeCollectionAmount(input),null,input);
assert.equal(sandbox.collectionMoney('30'),null,'server amounts still require two decimals');
assert.equal(sandbox.collectionMoney(null),null);
const collection=portion('  async function collectIndependentTpv(start)', '  async function collectIndependentTransfer(');
assert.match(collection,/const amount=normalizeCollectionAmount\(collectionAmount.value\)/);
assert.match(collection,/collectionMoney\(amount\)>collectionMoney\(selected.outstanding\)/);
assert.match(collection,/\{amount,confirmed:true\}/);
assert.match(portion('  function updateCollectionControls(', '  function clearCollectionSelection('),/collectionMoney\(normalizeCollectionAmount\(collectionAmount.value\)\)/);
class Element {
  constructor(tag,text,cls){this.tag=tag;this.textContent=text;this.className=cls;this.children=[];this.handlers={};}
  append(...children){this.children.push(...children);}
  setAttribute(){}
  addEventListener(type,fn){this.handlers[type]=fn;}
  focus(){this.focused=true;}
  select(){this.selected=true;}
}
const receiptContext={node:(...args)=>new Element(...args),navigator:{clipboard:{writeText:async()=>{throw new Error('clipboard denied');}}}};
vm.createContext(receiptContext);
vm.runInContext(portion('  function appendPaymentLink(', '  // The signed form'),receiptContext);
(async()=>{
  for(const version of ['mi1','mi2']){
    const target=new Element('div');
    const original='https://pay-dev.prisma.cat/factura/#'+version+'.'+'a'.repeat(32)+'.1999999999.'+'b'.repeat(64);
    assert.equal(receiptContext.appendPaymentLink(target,original),true);
    const box=target.children[0],link=box.children[2],button=box.children[3],fallback=box.children[4],field=fallback.children[1];
    assert.equal(link.href,original);assert.equal(fallback.hidden,true);
    await button.handlers.click();
    assert.equal(fallback.hidden,false);assert.equal(field.value,original);assert.equal(field.readOnly,true);assert.equal(field.selected,true);
    let copied;receiptContext.navigator.clipboard.writeText=async url=>{copied=url;};
    await button.handlers.click();
    assert.equal(copied,original);assert.equal(fallback.hidden,true);
    receiptContext.navigator.clipboard.writeText=async()=>{throw new Error('denied');};
  }
  assert.equal(receiptContext.appendPaymentLink(new Element('div'),'https://pay-dev.prisma.cat/factura/?view=abc'),false);
  assert.equal(receiptContext.appendPaymentLink(new Element('div'),'https://example.com/factura/#mi1'),false);
  const rect=portion('  function showManualRectificationResult(', '  function appendManualRectification(');
  assert.match(rect,/callApi\('RECTIFICATION_WORKSPACE_STATUS',\{command_id:data.command_id\}\)/);
  assert.match(rect,/fresh.command_id!==data.command_id[\s\S]*fresh.uuid_factura!==data.uuid_factura/);
  assert.match(rect,/scheduleLinkedResultRefresh\(target,data,'RECTIFICATION_WORKSPACE_STATUS',apply\)/);
  assert.match(rect,/target.contains\(refresh\)/);
  const readBranch=controller.slice(controller.indexOf("if($action==='RECTIFICATION_WORKSPACE_STATUS')"),controller.indexOf("}elseif($action==='RECTIFICATION_WORKSPACE_RECOVER')"));
  assert.match(readBranch,/resultScope\(\$_SESSION,\$rectActor,\$input\['command_id'\]\)/);
  assert.match(readBranch,/\$getContext\(\$scope\['original'\],\$scope\['decision'\]\)/);
  assert.match(readBranch,/committedResult\(\$context,\$scope\['decision'\],\$scope\['issued'\]\)/);
  assert.doesNotMatch(readBranch,/::reserve\(|::prepare\(|::reconcile\(|::rememberResult\(|\$present\(|\$call\(/);
  console.log('PASS partial independent TPV amount normalization, safe original link fallback, rectification exact read-only refresh contract');
})().catch(error=>{console.error(error);process.exitCode=1;});
