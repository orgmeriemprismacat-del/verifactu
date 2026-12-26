'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const read = p => fs.readFileSync(path.join(__dirname,'..',p),'utf8');
const source = read('public/js/alumnes-canvi-curs.js');
const anchor = 'root.PrismaCourseChange={mount};';
assert.equal(source.split(anchor).length,2);
class Element {
    constructor(tag) { this.tag=tag; this.children=[]; this.textContent=''; }
    append(...children) { this.children.push(...children); }
    get text() { return [this.textContent,...this.children.map(c=>c.text)].join(' '); }
}
const scope={window:{},document:{createElement:tag=>new Element(tag)}};
vm.runInNewContext(source.replace(anchor,'root.PrismaCourseChange={mount,origin,originTariff,reviewAmounts,failureReference};'),scope);
const {origin,originTariff,reviewAmounts,failureReference}=scope.window.PrismaCourseChange;
let reviewed=0;
// 3 price directions × 3 payment states × fee/no fee, and every excess treatment.
for (const price of [5000,8000,11000]) for (const paid of [0,4000,8000]) for (const fee of [0,1500]) {
    const due=price+fee-paid, excess=Math.max(0,-due);
    const treatments=excess?[['reserva',0,0],['devolucio-total',excess,excess],
        ['devolucio-parcial',Math.floor(excess/2),Math.floor(excess/2)],['decisio-pendent',0,excess]]:[['',0,0]];
    for (const [treatment,refund,hold] of treatments) {
        const a=reviewAmounts({due,paid,refund,treatment});
        assert.equal(a.destinationPaid+hold,paid);
        assert.equal(a.originPending,hold);
        assert.equal(a.pending,Math.max(0,due));
        assert.equal(a.destinationExcess,excess-hold);
        reviewed++;
    }
}
assert.equal(originTariff({discount_type:null}),'No verificada');
assert.equal(originTariff({discount_type:'0'}),'Sense descompte registrat');
assert.match(originTariff({discount_type:'4',discount_status:'1'}),/validat$/);
assert.match(originTariff({discount_type:'4',discount_status:'0'}),/pendent de validar$/);
const panel=new Element('div');
origin(panel,{state:'1',course:'TEST',month:'01',year:2027,group:'A',kind:'I',
    academic_review:{course_access:'CHECK_MOODLE',open_classroom:true},
    original_context:{title:'Curs de prova',certificate_present:null},
    legacy_projection:{a_pagar:'80.00',pagament:'100.00',split:true,discount_type:'4',discount_status:'1'}});
assert.match(panel.text,/Inscripció d’origen.*Codi.*Mes i any.*Moodle.*Cal verificar l’accés al curs.*Aula oberta registrada/);
assert.match(panel.text,/Certificat No verificat/);
assert.match(panel.text,/Tarifa aplicada Descompte 4 · validat/);
assert.match(panel.text,/Pendent 0,00.*Excés segons WEB 20,00/);
assert.doesNotMatch(panel.text,/Sense certificat/);
assert.equal(failureReference({status:503,responseJSON:{message:'Error. Referència: 0123456789abcdef'}}),' Referència: 0123456789abcdef');
assert.equal(failureReference({status:503,responseJSON:{message:'Referència: 0123456789abcdef <private>'}}),'');
assert.equal(failureReference({status:409,responseJSON:{message:'Referència: 0123456789abcdef'}}),'');
assert.equal(failureReference(), '');
const gateway=read('app/ajax/alumnes/consulta.php'), reader=read('app/IntranetTransitionalCourseChangeReader.php'), review=read('app/IntranetCourseChangeReview.php');
for(const stage of ['WEB_CONNECT','SOURCE_PREPARE','SOURCE_READ','SOURCE_PROJECT','CONTEXT','PROGRESS','CATALOG','TARGET','PRICING'])
    assert(reader.includes(`$markStage('COURSE_CHANGE_${stage}')`));
for(const stage of ['ACL','INPUT'])
    assert(gateway.includes(`$stage = 'COURSE_CHANGE_${stage}'`));
for(const stage of ['READER','ECONOMIC_EVIDENCE','TERMS','REFUNDS','REVISION','PREVIEW','PAY_PREFLIGHT','RESPONSE'])
    assert(review.includes(`$markStage('COURSE_CHANGE_${stage}')`));
assert(gateway.includes('use (&$stage): void { $stage=$checkpoint; }'));
assert(gateway.includes('stage=\' . $stage'));
const diagnostic=gateway.slice(gateway.indexOf("$courseChangeDiagnostic = '';"),gateway.indexOf("error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL"));
for(const kind of ['MISSING_METHOD','MISSING_FUNCTION','MISSING_TYPE','REQUIRE_FAILED','MISSING_CONSTANT','TYPE_ERROR','PARSE_ERROR','OTHER_PHP_ERROR']) assert(diagnostic.includes(`'${kind}'`));
assert(diagnostic.includes('basename($error->getFile())'));
assert(diagnostic.includes("php_kind='.$kind.' php_site='.$safeFile.':'.$error->getLine()"));
assert(diagnostic.includes('&& $error instanceof Error'));
assert(!diagnostic.includes('getTrace') && !diagnostic.includes('error_log('));
const log=gateway.slice(gateway.indexOf("error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL"));
assert(log.includes('. $courseChangeDiagnostic') && !log.slice(0,log.indexOf('$fail(')).includes('getMessage()'));
assert(gateway.includes("$status >= 500 ? 'Consulta d’alumne temporalment no disponible. Referència: '"));
assert(source.includes("button(review,'Confirma el canvi · Pendent de validació',null,true).disabled=true"));
assert(gateway.includes("'course_change_command'"));
assert(gateway.includes('IntranetCourseChangeCommand::canConfirmEvidence($result)'));
assert(gateway.includes('if (!$linkedCase)'));
assert(source.includes("confirmation?.enabled===true&&confirmation.status==='NONE'&&confirmation.can_confirm===true"));
assert(source.includes('confirmation=r.confirmation||null'));
assert(read('app/IntranetRuntimeEnvironment.php').includes("'INTRA_COURSE_CHANGE_2007_DEV'"));
const commandOwner=read('app/IntranetCourseChangeCommand.php');
for(const code of ['ENVIRONMENT_NOT_SUPPORTED','CONFIRMATION_DISABLED','WRITER_OR_JOURNAL_UNAVAILABLE','REQUEST_STATE_UNAVAILABLE']){
    assert(commandOwner.includes("'"+code+"'"));
    assert(source.includes(code+':'));
}
assert(commandOwner.includes("'execution_provider_present'=>is_file("));
assert(source.includes('confirmation.execution_provider_present===false'));
assert(source.includes('Cal verificar les evidències econòmiques i de devolució abans de confirmar.'));
console.log(`PASS ${reviewed} V9 review partitions, original fields, correlation reference and read/confirm diagnostics (no browser/DB)`);
