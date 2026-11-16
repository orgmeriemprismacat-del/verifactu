#!/usr/bin/env node
'use strict';
// No HTTP/DB/payment/SMTP. Document input simulation + source boundaries.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {sourcePath}=require('./support/source-tree.cjs');
const root=path.resolve(__dirname,'../..');
const read=f=>fs.readFileSync(sourcePath(path.join(root,f)),'utf8');
const js=read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const php=read('web/app/DescompteGrup.php');
const css=read('web/public/css1619773569/descompte-grup.min.css');
const page=read('web/public/pagina_descompte_grup.php');
const endpoint=read('web/public/ajax/mostrar_resum_dades_descompte_grup.php');
const diagnostics=read('web/database/diagnostics/uc118_dol_summary_409_readonly_2026_11_04.sql');
const header=js.indexOf("$('.cntPage').on('change', '#group-student-type'");
const endHeader=js.indexOf("$('.cntPage').on('input change blur', '#group-student-issuer, #nif'",header);
assert.ok(header>0&&endHeader>header);
const onType=js.slice(header,endHeader);
assert.match(onType, /#modalAfegirAlumne #nif/);
assert.match(onType, /eliminarError\('dni_erroni'\)/);
assert.doesNotMatch(onType, /validarDocumentAlumneGrup\(/,
  'switching to a passport must not show an immediate required-number error');
const submit=js.slice(js.indexOf("$('.cntPage').on('click', '#form_afegir_alumne'"),
  js.indexOf("$('.cntPage').on('click', '#form_afegir_alumne'")+1100);
assert.match(submit,/validarDocumentAlumneGrup\(\)/,
  'submission still requires server-matched document validity');

const f=js.indexOf('function validarDocumentAlumneGrup(mostrarObligatori = true) {');
const g=js.indexOf('\nfunction ',f+10);
assert.ok(f>0&&g>f);
const loader=new Function('$','mostrarError','eliminarError','validarDocumentGrup',
  js.slice(f,g)+'return validarDocumentAlumneGrup;');
const state={number:'',type:'PASSAPORT',issuer:'',calls:[]};
const $=sel=>({
  val:()=>sel==='#modalAfegirAlumne #nif'?state.number:
           sel==='#group-student-type'?state.type:state.issuer,
  attr:()=> 'ES FR DE'
});
const validate=loader($,(id,msg)=>state.calls.push('ERROR:'+msg),
  id=>state.calls.push('CLEAR:'+id),
  (number,type,issuer)=>{
    if(!number)return 'Número de document incorrecte';
    if(!issuer)return 'Indica el país emissor del document';
    return '';
  });
assert.equal(validate(false),'','empty input must not error on type selection');
assert.deepEqual(state.calls,['CLEAR:dni_erroni']);
state.calls=[];
assert.equal(validate(true),'Número de document incorrecte',
  'explicit add-student submission must reject the empty document');
assert.deepEqual(state.calls,['ERROR:Número de document incorrecte']);
state.number='AB12345';state.issuer='FR';state.calls=[];
assert.equal(validate(true),'');
assert.deepEqual(state.calls,['CLEAR:dni_erroni']);

const a=php.indexOf('private function __modalAfegirAlumne() {');
const b=php.indexOf('private function __modalError()',a);
const modal=php.slice(a,b);
assert.match(modal, /id='dni_erroni' class='uc118-student-document-error'/);
assert.doesNotMatch(modal, /id='dni_erroni'[^>]*position-absolute/,
  'document error element must not float over the input');
assert.match(css, /#modalAfegirAlumne \.uc118-group-student-document-row #dni_erroni/);
assert.match(css, /position:static!important/);
assert.match(css, /background:transparent!important/);
assert.match(css, /#dni_erroni\.erroni:after\{\s*content:none!important/);
assert.match(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-post-409-diagnostics-20261115/);
assert.match(page, /descompte-grup\.min\.css\?ver=uc118-passport-summary-20261104/);

const conflict=js.slice(js.indexOf('requestPagina5.fail('),
  js.indexOf('} else if (jqXHR.status === 422)',js.indexOf('requestPagina5.fail(')));
assert.match(conflict,/pagina = 4;/);
assert.doesNotMatch(conflict,/pagina = 2;/,
  'conflict must never reset the staged members by navigating to step2');
assert.match(conflict,/X-Prisma-Group-Error/);
assert.match(conflict,/X-Prisma-Group-Trace/);
assert.match(js,/grupResumErrorPendent/);
assert.match(endpoint,/X-Prisma-Group-Error:/);
assert.match(endpoint,/X-Prisma-Group-Trace:/);
assert.match(endpoint,/UC118_GROUP_PRICE_CONFLICT/);
assert.match(endpoint,/UC118_GROUP_CONTACT_IDENTITY_INVALID/);
assert.match(endpoint,/UC118_GROUP_EDITION_SELECTION_INVALID/);
assert.match(endpoint,/UC118_GROUP_ACADEMIC_CONFLICT/);
assert.match(endpoint,/stage=' \. \$summaryStage/);
assert.match(endpoint,/error_log\('UC118_GROUP_SUMMARY_REJECTED/);
assert.match(endpoint,/ob_start\(\)/);
assert.match(endpoint,/ob_end_clean\(\)/);
assert.match(endpoint,/ob_end_flush\(\)/);
assert.doesNotMatch(endpoint,/echo \$error->getMessage\(\)/);
const activeSql=diagnostics.replace(/--[^\n]*/g,'');
for(const stmt of activeSql.split(';').map(x=>x.trim()).filter(Boolean)){
  assert.match(stmt,/^(?:SELECT|WITH)\b/,
    'DOL diagnostics are SELECT-only');
  assert.doesNotMatch(stmt,/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE)\b/);
}
console.log('UC118 passport blank-validation and non-destructive summary 409: PASS (source+simulation).');
