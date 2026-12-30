'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
for (const prefix of ['web/public','sif/private/checkout-release']) {
 const read=p=>fs.readFileSync(path.join(root,prefix,p),'utf8');
 const php=read('ajax/afegirAlumne_desompteGrup.php');
 const start=php.indexOf("=== 'participants_read_v1'");
 const end=php.indexOf("$fields = ['nom'",start);
 const branch=php.slice(start,end);
 assert.ok(start>php.indexOf('hash_equals($expectedCsrf, $providedCsrf)'));
 assert.match(branch,/validPayload\(/);
 assert.match(branch,/groupParticipantView\(\)/);
 assert.match(branch,/session_abort\(\)/);
 assert.doesNotMatch(branch,/persistDraft|afegirDadesAlumne|IDPAG|enviarDades/);
 const js=read('js1619773569/mostrarDescompteGrup.min.js');
 const extract=name=>{const s=js.indexOf('function '+name+'('); return js.slice(s,js.indexOf('\nfunction ',s+1));};
 for(const [response,count,locked,errors] of [
  ["<input type='hidden' id='grup-participant-count' data-state='staged' value='2'>",2,false,0],
  ["<input type='hidden' id='grup-participant-count' data-state='staged' value='3'>",3,false,0],
  ["<input type='hidden' id='grup-participant-count' data-state='staged' value='1'>",2,true,1],
  ["invalid",2,true,1],
  [null,2,true,1]
 ]){
  let requests=0,done,fail;const c={errors:0,grupParticipantEnviant:false,grupConsultaEnCurs:false,pagina:4,grupFormCsrf:'x'.repeat(64),numAlumnesGrup:2,grupParticipantRecovery:true,grupParticipantsPerRevisar:true,grupResumVigent:true,errorConsultaGrup(){c.errors++},amagarModalAfegirAlumne(){}};
  const sel={length:1,prop(){return this},html(){return this},find(){return this},remove(){return this},empty(){return this},append(){return this},contents(){return this},val(){return this},text(){return this},insertBefore(){return this}};
  c.$=()=>sel;c.$.ajax=options=>{requests++;assert.equal(options.method,'POST');assert.equal(options.data.response_format,'participants_read_v1');assert.deepEqual(Object.keys(options.data).sort(),['csrf_token','response_format']);return {done(cb){done=cb;return this},fail(cb){fail=cb;return this}}};
  vm.runInNewContext(extract('recompteParticipantsGrup')+'\n'+extract('recuperarParticipantsGrup')+'\nrecuperarParticipantsGrup();recuperarParticipantsGrup();',c);
  assert.equal(requests,1);
  if(response===null)fail();else done(response);
  assert.equal(c.numAlumnesGrup,count);assert.equal(c.grupParticipantsPerRevisar,locked);assert.equal(c.errors,errors);assert.equal(c.grupConsultaEnCurs,false);
 }
}
console.log('PASS roster recovery in WEB/PAY: exact CSRF read, single flight, equal/higher count, fail-closed regression and HTTP failure');
