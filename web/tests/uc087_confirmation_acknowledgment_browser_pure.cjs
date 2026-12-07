'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Execute exact enrollment-success callbacks and transport-shape helpers with
// in-memory DOM/storage doubles. Shapes do not authenticate a token or prove
// a committed receipt: canonical PAY consumers remain authoritative.
// No PHP, native Node/browser, HTTP, SQL, SMTP or financial flow is executed.
const channels = [
  ['CURS','web/js1619773569/mostrarInscripcions.min.js'],
  ['USOC','web/js1619773569/mostrarInscripcionsAfiliats.min.js'],
  ['TALLER','web/js1619773569/mostrarInscripcioTaller.min.js'],
  ['PACK','web/js1619773569/mostrarInscripcioPack.min.js'],
  ['GRUP','web/js1619773569/mostrarDescompteGrup.min.js']
];
function section(source,name) {
  const start=source.indexOf('function '+name+'(');
  if(start<0)return '';
  const end=source.indexOf('\nfunction ',start+1);
  return source.slice(start,end<0?source.length:end);
}
async function observeAcknowledgment(source,evaluate,channel,response) {
  const request=channel==='GRUP'?'requestDades':'sendInscr';
  const match=new RegExp(request+'\\.done\\(([^]*?)\\);\\s*'+request+'\\.fail\\(').exec(source);
  if(!match)throw new Error('Missing enrollment-success callback for '+channel);
  const state={messages:[],redirects:[],submitted:[],forms:[],texts:[],modals:[],hidden:0,unlocked:false,removed:[],cleared:0,requests:0};
  const storage=new Map([
    ['uc015_pack_request_id_SYNTHETIC_PACK','original-pack-request'],
    ['uc107:request:synthetic','original-individual-capability']
  ]);
  const $=selector=>({
    modal(action){state.modals.push({selector,action});if(selector==='#modalLoading'&&action==='hide')state.hidden++;return this;},
    prop(name,value){if(selector==='#form_enviar_dades'&&name==='disabled'&&value===false)state.unlocked=true;return this;},
    text(value){state.texts.push({selector,value});return this;},
    html(){return 'synthetic price';}
  });
  $.ajax=()=>{state.requests++;throw new Error('Acknowledgment callback must not resubmit enrollment');};
  const document={
    createElement(tag){
      return {tag,children:[],appendChild(child){this.children.push(child);},
        submit(){state.submitted.push({action:this.action,method:this.method,children:this.children});}};
    },
    body:{appendChild(form){state.forms.push(form);}}
  };
  const context={
    $,document,idPack:'SYNTHETIC_PACK',
    sessionStorage:{
      getItem:key=>storage.get(key)??null,
      removeItem(key){state.removed.push(key);storage.delete(key);},
      clear(){state.cleared++;storage.clear();}
    },
    window:{location:{origin:'https://web.example.invalid',replace:url=>state.redirects.push(url)}},
    PrismaPay:{url:path=>'https://pay.example.invalid'+path},
    mostrarModalError:message=>state.messages.push(message),
    uc107Payload:{requestToken:'original-individual-capability',dni:'raw.document/12'},
    uc116Uploader:null,tipusCurs:'S',socRecentTitulat:'no'
  };
  const helpers=['clauRequestIdPack','netejarRequestIdPack','respostaConfirmacioPackValida','respostaConfirmacioGrupValida']
    .map(name=>section(source,name)).filter(Boolean).join('\n');
  const api=evaluate("var inscripcioPackEnviant=true,inscripcioPackRequestId='original-pack-request';\n"+
    helpers+'\n({callback:('+match[1]+'),requestId:()=>inscripcioPackRequestId,pending:()=>inscripcioPackEnviant});',context);
  await api.callback(response);
  return {state,storage:[...storage],requestId:api.requestId(),pending:api.pending(),
    individualCapability:context.uc107Payload.requestToken};
}
module.exports=async function runConfirmationAcknowledgmentContract(read,evaluate) {
  let checks=0;
  const check=(ok,label)=>{if(!ok)throw new Error('UC087 acknowledgment: '+label);checks++;};
  const malformed=['',' ','0','Error: no confirmat','<html>Sign in</html>',
    '<img src=x onerror=malicious()>PRIVATE_DOCUMENT',null,undefined,0,
    'uc107v2.short','v2.short','gp2.invalid'];
  for(const[channel,file]of channels) {
    const source=read(file);
    for(const response of malformed) {
      const result=await observeAcknowledgment(source,evaluate,channel,response),s=result.state;
      const label=channel+' malformed '+String(response);
      check(s.redirects.length===0&&s.submitted.length===0,label+' does not navigate or submit');
      check(s.messages.length===1&&s.messages[0].includes('pestanya')&&/Secretaria/.test(s.messages[0]),label+' gives local recovery instruction');
      check(!s.messages[0].includes('PRIVATE_DOCUMENT')&&!s.messages[0].includes('<img')&&!s.messages[0].includes('<html'),label+' does not reflect response HTML');
      check(s.removed.length===0&&s.cleared===0,label+' preserves stored capabilities');
      check(result.individualCapability==='original-individual-capability',label+' preserves original individual receipt capability');
      check(s.requests===0,label+' does not resubmit enrollment');
      if(channel==='PACK') {
        check(result.requestId==='original-pack-request'&&!result.pending&&s.unlocked,label+' keeps original PACK request and unlocks UI');
        check(result.storage.some(([key,value])=>key==='uc015_pack_request_id_SYNTHETIC_PACK'&&value==='original-pack-request'),label+' retains persisted PACK request ID');
      }
    }
    const valid=channel==='PACK'?['v2.'+'A'.repeat(86),'v2.'+'A'.repeat(107),'v2.'+'A'.repeat(40)+'error'+'B'.repeat(41)]
      :channel==='GRUP'?['A'.repeat(86)+'==','A'.repeat(107)+'=','A'.repeat(30)+'+/error'+'B'.repeat(49)+'==']
      :['uc107v2.'+'A'.repeat(39),'uc107v2.'+'A'.repeat(240),'uc107v2.'+'A'.repeat(20)+'error'+'B'.repeat(14)];
    for(const response of valid) {
      const token=response.trim(),result=await observeAcknowledgment(source,evaluate,channel,' \r\n'+response+'\t '),s=result.state;
      check(s.messages.length===0,channel+' shaped acknowledgment retains success behavior');
      check(s.requests===0,channel+' shaped acknowledgment does not resubmit enrollment');
      if(channel==='PACK') {
        check(s.submitted.length===1&&s.redirects.length===0,'PACK performs one confirmation POST');
        check(s.submitted[0].action==='https://pay.example.invalid/packs/confirmacio/'&&s.submitted[0].method==='POST','PACK preserves destination/method');
        check(s.submitted[0].children.length===1&&s.submitted[0].children[0].name==='confirmationToken'&&s.submitted[0].children[0].value===token,'PACK sends trimmed original token');
        check(s.removed.length===1&&result.requestId===null,'PACK clears original request only after a shaped response');
      } else if(channel==='GRUP') {
        check(s.submitted.length===1&&s.redirects.length===0,'GRUP performs one private confirmation POST');
        check(s.submitted[0].action==='https://pay.example.invalid/descompte-curs-grup/confirmacio/'&&s.submitted[0].method==='POST','GRUP uses PAY in the same environment');
        check(s.submitted[0].children.length===1&&s.submitted[0].children[0].name==='confirmationToken'&&s.submitted[0].children[0].value===token,'GRUP preserves original legacy token bytes in POST');
        check(s.removed.length===0&&s.cleared===0,'GRUP does not clear unrelated capabilities');
      } else {
        const route=channel==='TALLER'?'/tallers/confirmacio/':'/confirmacio/';
        const confirmationUrl = channel==='CURS'
          ? 'https://pay.example.invalid/confirmacio/'+encodeURIComponent(token)
          : 'https://pay.example.invalid'+route+'#'+encodeURIComponent(token);
        check(s.redirects.length===1&&s.redirects[0]===confirmationUrl,
          channel+(channel==='CURS'?' preserves V2 HASH in original URL path':' preserves V2 private fragment'));
        check(s.removed.length===0&&s.cleared===0,channel+' keeps original request capability');
      }
    }
  }
  // UC020b's explicitly gated pending admission is an academic request,
  // independent from the normal UC107 confirmation/payment token protocol.
  const pendingSource=read(channels[0][1]);
  const pendingBase={ok:true,status:'PENDING_SIF',idInsc:71,
    paymentEnabled:false,placeReserved:false,sifCaseCreated:false,notificationSent:false};
  for(const status of ['PENDING_SIF','SIF_OPERATION_STAGED']) {
    const payload={...pendingBase,status,message:'<img src=x>PRIVATE_DOCUMENT'};
    const result=await observeAcknowledgment(pendingSource,evaluate,'CURS',JSON.stringify(payload));
    const s=result.state;
    check(s.messages.length===0&&s.redirects.length===0&&s.submitted.length===0,'pending '+status+' never becomes a confirmation or payment token');
    check(s.requests===0,'pending '+status+' cannot upload evidence or resubmit enrollment');
    check(s.texts.length===2&&s.texts.every(item=>!item.value.includes('PRIVATE_DOCUMENT')&&!item.value.includes('<img')),'pending '+status+' renders fixed inert local status only');
    check(s.modals.filter(item=>item.selector==='#modalSuccess'&&item.action==='show').length===1,'pending '+status+' displays one pending acknowledgment');
    check(s.removed.length===0&&s.cleared===0&&result.individualCapability==='original-individual-capability','pending '+status+' preserves the original request capability');
  }
  const pendingMalformed=['{PRIVATE_DOCUMENT',
    JSON.stringify({...pendingBase,ok:false}),JSON.stringify({...pendingBase,status:'CONFIRMED'}),
    JSON.stringify({...pendingBase,idInsc:'71'}),JSON.stringify({...pendingBase,idInsc:0}),
    ...['paymentEnabled','placeReserved','sifCaseCreated','notificationSent'].map(key=>JSON.stringify({...pendingBase,[key]:true}))];
  for(const body of pendingMalformed) {
    const result=await observeAcknowledgment(pendingSource,evaluate,'CURS',body),s=result.state;
    check(s.messages.length===1&&!s.messages[0].includes('PRIVATE_DOCUMENT')&&!s.messages[0].includes('<img'),'unconfirmed pending JSON exposes only fixed recovery text');
    check(s.redirects.length===0&&s.submitted.length===0&&s.requests===0&&s.texts.length===0,'unconfirmed pending JSON cannot navigate, upload or claim acceptance');
    check(s.removed.length===0&&s.cleared===0&&result.individualCapability==='original-individual-capability','unconfirmed pending JSON retains the same request capability');
  }
  for(const[channel,file,helper]of [
    ['PACK',channels[3][1],'respostaConfirmacioPackValida'],
    ['GRUP',channels[4][1],'respostaConfirmacioGrupValida']
  ]) {
    const validate=evaluate(section(read(file),helper)+'\n'+helper+';',{});
    const invalid=channel==='PACK'?[
      'v2.'+'A'.repeat(85),'v2.'+'A'.repeat(87),'v2.'+'A'.repeat(86)+'=',
      'v2.'+'A'.repeat(85)+'/', 'v2.'+'A'.repeat(2046)
    ]:[
      'A'.repeat(85)+'=','A'.repeat(87)+'=','A'.repeat(86)+'===',
      'A'.repeat(85)+'_==','A'.repeat(2050)+'==','v2.'+'A'.repeat(86)
    ];
    for(const token of invalid)check(!validate(token),channel+' rejects wrong transport alphabet/length/block envelope');
  }
  return {checks,passed:true,execution:'exact JS callbacks/helpers with in-memory DOM/storage; transport shape only, no authentication or PHP/network'};
};
module.exports.observeAcknowledgment=observeAcknowledgment;
if(typeof require!=='undefined'&&require.main===module) {
  const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
  const root=path.resolve(__dirname,'..','..');
  module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'),
    (code,context)=>vm.runInNewContext(code,context))
    .then(result=>console.log(JSON.stringify(result)))
    .catch(error=>{console.error(error);process.exitCode=1;});
}
