'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const js=read('intranet/public/js/alumnes-mostrar-alumne.js');
// Execute the real transport helpers, not an imitation of jQuery dataType.
const helpers=js.slice(js.indexOf('    function errorMessage('),js.indexOf('    function readList('));
const calls=[];
const ctx=vm.createContext({api:'/ajax/alumnes/consulta.php',csrf:'test',$:{ajax:o=>{calls.push(o);return o;}}});
vm.runInContext(helpers+'\nthis.read=read;this.errorMessage=errorMessage;',ctx);
for(const action of ['identity_fields','identity_preview','search','personal_fields','refund_summary','economic_history','course_change_context','course_change_target','course_change_preview']){
    const request=ctx.read(action,{id:'123'});
    assert.equal(request.dataType,'json',action);
    assert.equal(request.method,'POST');
    assert.equal(request.headers['X-CSRF-Token'],'test');
}
for(const action of ['enrollment_kind','enrollment_academic','cancellation_context','student','list','notes']){
    assert.equal(ctx.read(action,{}).dataType,'html',action);
}
assert.equal(ctx.errorMessage({responseJSON:{message:'conflicte'}},'fallback'),'conflicte');
assert.equal(ctx.errorMessage({responseText:'{"message":"Revisió necessària"}',getResponseHeader:()=> 'application/json; charset=utf-8'},'fallback'),'Revisió necessària');
assert.equal(ctx.errorMessage({responseText:'{"message":"No"}',getResponseHeader:()=> 'text/html'},'fallback'),'fallback');
assert.equal(ctx.errorMessage({responseText:'not-json',getResponseHeader:()=> 'application/json'},'fallback'),'fallback');
const sif=read('sif/src/Repository/EnrollmentFamilyHistoryEvidenceReader.php');
const intra=read('intranet/app/IntranetEnrollmentKindReader.php');
const api=read('sif/public/api/students/economics.php');
const client=read('intranet/app/SifInternalApiClient.php');
const controller=read('intranet/app/ajax/alumnes/consulta.php');
assert(!/\b(?:UPDATE\s+|INSERT\s+INTO|DELETE\s+FROM|REPLACE\s+INTO)\b/i.test(sif));
assert(sif.includes("SOURCE_TYPE='GRUP_INVOICE'")&&sif.includes("SOURCE_TYPE='PACK_PAYMENT'"));
assert(sif.includes('commercial_operation_line')&&sif.includes('operation_line_uuid')&&sif.includes('commercial_operation_party'));
assert(sif.includes('course_change_event')&&sif.includes("!=='COMPLETED'")&&sif.includes("['DNI']!=="));
assert(sif.includes('Family changed during read')&&sif.includes('contact_fingerprint'));
assert(intra.includes('hash_equals($fingerprint')&&intra.includes('verifiedOrigins($root,$members,$evidence)'));
assert(intra.includes('Edicions de la compra (sense dades personals)'));
assert(client.includes("'STUDENT_READ'=>'student_consultation_family_history'")&&client.includes("default=>'enrollment_family_history'")&&controller.includes('readEnrollmentFamilyHistory($actorId'));
assert(api.includes("=== 'enrollment_family_history'")&&api.includes("==='student_consultation_family_history'")&&api.includes('StudentConsultationSectionAcl::readResolver')&&api.includes('$resolver->resolveFull($actor)'));
const personal=read('intranet/app/IntranetStudentPersonalEditor.php');
const academic=read('intranet/app/IntranetEnrollmentAcademicReader.php');
assert(personal.includes("if ($key==='obs_cert')"));
assert(personal.includes("appendCertificateNote($old,$value)") && personal.includes("'append_only' => $key==='obs_cert'"));
assert(personal.includes("BINARY i.DNI = BINARY ?") && personal.includes("BINARY CONVERT("));
assert(academic.includes("'OBS. CERTIFICAT' => 'obs_cert'") && js.includes("field.appendOnly || field.old === null"));
assert(js.includes("if (appendOnly) target.after(control)") && js.includes("field.append_only !== true"));
console.log('Consulta alumne: transport JSON/HTML executat, errors i contracte de conciliació històrica PASS');
