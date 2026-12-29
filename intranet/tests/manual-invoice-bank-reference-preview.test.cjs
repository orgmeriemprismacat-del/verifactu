'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const js=fs.readFileSync(path.join(__dirname,'../public/js/facturacio-crear-factura-manual.js'),'utf8');
const php=fs.readFileSync(path.join(__dirname,'../app/ajax/facturacio/facturaManual.php'),'utf8');
const start=js.indexOf('  async function checkManualBankReference('),end=js.indexOf('  async function lookupReceipt(',start);
assert.ok(start>=0&&end>start,'bank guard present');
const factory=new Function('callApi','value','alertMessage','field','next','state',
  'let busy=false,step=2,receiptLookupGeneration=0;'+js.slice(start,end)+
  ';return {confirmBankReferenceBeforeContinue,checkManualBankReference,invalidate(){receiptLookupGeneration++},state(){return {busy,step}}};');
(async()=>{
  for(const [position,expected] of [['NOT_FOUND',true],['FOUND',false],['REVIEW_REQUIRED',false],['INVALID',false]]){
    let message='',calls=0;
    const next={disabled:false};
    const guard=factory(async(action,payload)=>{calls++;assert.equal(action,'CHECK_BANK_REFERENCE');assert.deepEqual(payload,{term:'BANK-QA'});return {status:'BANK_REFERENCE_CHECK',no_fiscal_write:true,position};},key=>key==='receipt_mode'?'BANK_DECLARED':'BANK-QA',text=>message=text,()=>({focus(){}}),next,{});
    assert.equal(await guard.confirmBankReferenceBeforeContinue(),expected,position);
    assert.equal(calls,1);assert.equal(next.disabled,false);assert.equal(guard.state().busy,false);
    if(!expected)assert.ok(message);
  }
  let finish;
  const guard=factory(()=>new Promise(resolve=>finish=resolve),key=>key==='receipt_mode'?'BANK_DECLARED':'BANK-QA',()=>{},()=>({focus(){}}),{disabled:false},{});
  const pending=guard.confirmBankReferenceBeforeContinue();guard.invalidate();
  finish({status:'BANK_REFERENCE_CHECK',no_fiscal_write:true,position:'NOT_FOUND'});
  assert.equal(await pending,false,'late response cannot navigate');
  const failure=factory(async()=>{throw new Error('HTTP 503');},key=>key==='receipt_mode'?'BANK_DECLARED':'BANK-QA',()=>{},()=>({focus(){}}),{disabled:false},{});
  assert.equal(await failure.confirmBankReferenceBeforeContinue(),false);
  assert.match(js,/if\(value\('receipt_mode'\)==='BANK_DECLARED'&&\!\(await confirmBankReferenceBeforeContinue\(\)\)\)return;/);
  assert.equal((js.match(/if\(error\.bankReferenceConflict\)\{showStep\(2\)/g)||[]).length,2,'late 409 returns to receipt step from both PDF and email');
  assert.match(js,/action==='PREVIEW_SIF'&&response\.status===409&&data\.reason_code==='BANK_REFERENCE_REVIEW_REQUIRED'/);
  assert.match(php,/\$previewBankConflict=\(\$local\['receipt'\]\['mode'\]\?\?null\)==='BANK_DECLARED'\s*&&\(int\)\(\$result\['_http_status'\]\?\?0\)===409/);
  assert.match(php,/Bank reference belongs to a different manual invoice command/);
  assert.match(php,/Referència PAY: '.\$previewPayReference/);
  assert.match(php,/\['reason_code'=>'BANK_REFERENCE_REVIEW_REQUIRED'\]/);
  console.log('PASS bank guard, fail-closed/stale response and correlated late PREVIEW 409 contracts');
})().catch(error=>{console.error(error);process.exitCode=1;});
