'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Execute the actual document-switching function with delegated-event doubles.
// No HTTP/browser, PHP, database or native Node execution in the V8 evidence.
// Native runner prepared only: node web/tests/uc087_document_event_lifecycle.cjs
const channels = [
  ['CURS', 'web/js1619773569/mostrarInscripcions.min.js'],
  ['USOC', 'web/js1619773569/mostrarInscripcionsAfiliats.min.js'],
  ['PACK', 'web/js1619773569/mostrarInscripcioPack.min.js'],
  ['TALLER', 'web/js1619773569/mostrarInscripcioTaller.min.js']
];

function observeDocumentEvents(source, evaluate, channel) {
  const start = source.indexOf('function mostrarDocumentacio(');
  if (start < 0) throw new Error('Missing document switch function');
  const end = source.indexOf('\nfunction ', start + 1);
  const code = source.slice(start, end < 0 ? source.length : end);
  const listeners = [], elements = new Map();
  const state = { nif:0, pass:0, errors:0, prices:0, unrelated:0, raw:'raw.pass/12' };
  function $(selector) {
    if (!elements.has(selector)) {
      elements.set(selector, {
        value:'', readonly:false,
        val(value) { if (value === undefined) return this.value; this.value=value; return this; },
        prop(name,value) { if (name === 'readOnly') this.readonly=value; return this; },
        html() { return this; }, focus() { return this; },
        on(event, child, callback) {
          listeners.push({parent:selector,event,child,callback}); return this;
        },
        off(event, child) {
          for (let index=listeners.length-1;index>=0;index--) {
            const item=listeners[index];
            const matches=event.startsWith('.') ? item.event.endsWith(event) : item.event===event;
            if (item.parent===selector && item.child===child && matches) listeners.splice(index,1);
          }
          return this;
        }
      });
    }
    return elements.get(selector);
  }
  $('.form-dades').on('change.existing', '#nif', ()=>state.unrelated++);
  const api = evaluate('var documentacio="previous";\n'+code+
    '\n({switchType:mostrarDocumentacio,document:()=>documentacio});', {
      $, tipusCurs:'O',
      validarNif:()=>state.nif++, validarPass:()=>state.pass++,
      eliminarError:()=>state.errors++, calcularPreu:()=>state.prices++,
      documentAlumneDeclarat:()=>state.raw
    });
  const observations=[];
  for (const type of ['doc-dni','doc-nie','doc-passaport','doc-estranger','doc-altre','doc-dni','doc-passaport','doc-nie']) {
    api.switchType(type);
    const spanish=type==='doc-dni'||type==='doc-nie';
    observations.push({type,event:'switch',cleared:api.document()==='',
      issuer:$('#pais_emissor_document').value,readonly:$('#pais_emissor_document').readonly,
      listeners:listeners.length,unrelated:listeners.filter(item=>item.event==='change.existing').length});
    for (const event of ['change','blur','focus']) {
      state.nif=state.pass=state.errors=state.prices=state.unrelated=0;
      const child=spanish?'#nif':'#pass';
      for (const item of [...listeners]) {
        if (item.parent==='.form-dades' && item.child===child && item.event.split('.')[0]===event) {
          item.callback();
        }
      }
      observations.push({type,event,nif:state.nif,pass:state.pass,errors:state.errors,
        prices:state.prices,unrelated:state.unrelated,document:api.document()});
    }
  }
  return {channel,observations};
}

function checkHistorySource(source) {
  // PHP exposes both the property and the num_rows() method alias.
  // Guard the decision and statement lifecycle, not a preferred spelling.
  const rowCount = /if\s*\(\s*\$stmt->num_rows(?:\(\))?\s*>\s*0\s*\)/.exec(source);
  if (!rowCount) {
    throw new Error('History must branch on the native mysqli_stmt row count');
  }
  if (!/\}\s*else\s*\{\s*\/\/[^\n]*\n\s*\$connexio->closeStmt\(\);\s*\}\s*\$connexio->desconectarBD\(\);/.test(source)) {
    throw new Error('History miss alone closes the unconsumed statement at the end');
  }
  const hit=source.slice(rowCount.index,source.indexOf('} else {', rowCount.index));
  if ((hit.match(/\$connexio->closeStmt\(\);/g)||[]).length!==2) {
    throw new Error('History hit must close its two distinct statements once each');
  }
  if (!source.includes('SELECT ANY, MES FROM inscripcions WHERE CURS=? AND DNI=? AND GENERAT=1')) {
    throw new Error('Historical eligibility query changed');
  }
}

function observeEnrollmentFailure(source,evaluate,status) {
  const match=/sendInscr\.fail\((function\([^]*?\n[\t ]*\})\);/.exec(source);
  if(!match)throw new Error('Missing enrollment failure callback');
  const state={messages:[],fallback:[],hidden:0,disabled:null,cleared:0,resubmitted:0};
  const $=selector=>({
    modal(action){if(selector==='#modalLoading'&&action==='hide')state.hidden++;return this;},
    prop(name,value){if(selector==='#form_enviar_dades'&&name==='disabled')state.disabled=value;return this;}
  });
  $.ajax=()=>{state.resubmitted++;throw new Error('Must not resubmit on failure');};
  const callback=evaluate('var inscripcioPackEnviant=true;\n('+match[1]+');',{
    $, mostrarModalError:message=>state.messages.push(message),
    errorFunction:(...args)=>state.fallback.push(args),
    netejarRequestIdPack:()=>state.cleared++,
    sessionStorage:{removeItem(){state.cleared++;},clear(){state.cleared++;}},
    enviarInscripcio:()=>state.resubmitted++
  });
  const request={status,responseText:'<img src=x onerror=malicious()>PRIVATE_DOCUMENT'};
  callback(request,'error','synthetic');
  return {state,request};
}

module.exports = function runDocumentEventLifecycle(read,evaluate) {
  let checks=0;
  const check=(condition,label)=>{if(!condition)throw new Error(label);checks++;};
  for (const [channel,file] of channels) {
    const source=read(file),result=observeDocumentEvents(source,evaluate,channel);
    for (const item of result.observations) {
      const spanish=item.type==='doc-dni'||item.type==='doc-nie';
      const label=channel+' '+item.type+' '+item.event;
      if (item.event==='switch') {
        check(item.cleared,label+' clears old presentation value');
        check(item.unrelated===1,label+' retains unrelated delegated handlers');
        check(item.listeners===(spanish?4:7),label+' replaces document handlers rather than accumulating');
        check(item.readonly===spanish && item.issuer===(spanish?'ES':''),label+' preserves issuer behavior');
      } else {
        const validation=item.event==='focus'?0:1;
        check(item.nif===(spanish?validation:0)&&item.pass===(!spanish?validation:0),label+' validates once');
        check(item.errors===(item.event==='focus'?1:0),label+' clears one error on focus');
        check(item.prices===(channel==='CURS'?validation:0),label+' does not duplicate price requests');
        check(item.unrelated===(spanish&&item.event==='change'?1:0),label+' retains unrelated behavior');
        if(validation)check(item.document==='raw.pass/12',label+' retains declared text without normalizing a receipt');
      }
    }
    for(const status of [422,503,409,400,500,0]) {
      const {state,request}=observeEnrollmentFailure(source,evaluate,status);
      const label=channel+' failure '+status,known=[422,503,409].includes(status);
      check(state.hidden===1,label+' hides the pending modal');
      check(state.messages.length===(known?1:0)&&state.fallback.length===(known?0:1),label+' routes known statuses once and preserves fallback');
      check(state.cleared===0&&state.resubmitted===0,label+' preserves original request capability and never resubmits');
      check(!state.messages.some(message=>message.includes('PRIVATE_DOCUMENT')||message.includes('<img')),label+' does not reflect response HTML or personal data');
      if(known)check(state.messages[0].includes('pestanya')&&/secretaria/i.test(state.messages[0]),label+' gives a local recovery instruction');
      else check(state.fallback[0][0]===request&&state.fallback[0][1]==='error'&&state.fallback[0][2]==='synthetic',label+' keeps fallback arguments');
      if(status===422)check(state.messages[0].includes('tipus')&&state.messages[0].includes('número')&&state.messages[0].includes('país emissor'),label+' tells applicant which declared fields to review');
      if(status===503)check(state.messages[0].includes('resultat')&&!state.messages[0].includes('no s’ha registrat'),label+' does not assume a transaction was uncommitted');
      if(channel==='PACK')check(state.disabled===false,label+' retains the original UI unlock');
    }
  }
  const history=read('web/ajax/buscarSiHaRealitzatElCurs.php');
  checkHistorySource(history);checks+=4;
  checkHistorySource(history.replace('$stmt->num_rows > 0','$stmt->num_rows() > 0'));
  check(true,'History source gate accepts the documented mysqli_stmt method alias');
  for (const mutation of [
    history.replace('$stmt->num_rows > 0','true'),
    history.replace('} else {','}\n$connexio->closeStmt();\nif (false) {')
  ]) {
    let rejected=false;try{checkHistorySource(mutation);}catch(error){rejected=true;}
    check(rejected,'History source gate rejects reintroduced row-count/duplicate-close defect');
  }
  return {checks,passed:true,execution:'actual JS function with in-memory delegated events; PHP source-only'};
};
module.exports.observeDocumentEvents=observeDocumentEvents;
module.exports.checkHistorySource=checkHistorySource;
module.exports.observeEnrollmentFailure=observeEnrollmentFailure;

if (typeof require!=='undefined' && require.main===module) {
  const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
  const root=path.resolve(__dirname,'..','..');
  console.log(JSON.stringify(module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'),
    (code,context)=>vm.runInNewContext(code,context))));
}
