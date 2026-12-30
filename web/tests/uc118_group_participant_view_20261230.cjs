'use strict';
const assert=require('node:assert/strict'), fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
for (const [prefix,app] of [['web/public','web/app'],['sif/private/checkout-release','sif/private/checkout-release']]) {
 const read=(p)=>fs.readFileSync(path.join(root,p),'utf8');
 const js=read(prefix+'/js1619773569/mostrarDescompteGrup.min.js');
 const php=read(app+'/DescompteGrup.php');
 const endpoint=read(prefix+'/ajax/afegirAlumne_desompteGrup.php');
 const ack=js.slice(js.indexOf('afegirAlumne.done(function(page)'),js.indexOf('afegirAlumne.fail(function'));
 const code=ack.slice(ack.indexOf('if (!grupParticipantEnviant)'),ack.lastIndexOf('});'));
 for (const [old,server,legacy,want,errors,reads] of [[4,5,false,5,0,0],[9,10,false,10,0,0],[3,0,false,3,1,0],[3,3,false,3,1,0],[3,5,false,3,1,0],[3,null,true,4,0,1]]) {
  const effects={errors:0,reads:0};
  const sel={length:1,remove(){return this},removeClass(){return this},css(){return this},prop(){return this},empty(){return this},append(){return this},contents(){return this},find(){return this},html(){return this},val(){return this},text(){return this}};
  const ctx={page:legacy?'OK':'fixture',grupParticipantEnviant:true,numAlumnesGrup:old,dadesGrup:[],participantPendent:[],grupParticipantsPerRevisar:true,grupResumVigent:true,$:()=>sel,recompteParticipantsGrup:()=>server,amagarModalAfegirAlumne(){},errorAfegirAlumneGrup(){effects.errors++},mostrarPagina(){effects.reads++}};
  vm.runInNewContext('(function(){'+code+'})()',ctx);
  assert.equal(ctx.numAlumnesGrup,want);assert.equal(effects.errors,errors);assert.equal(effects.reads,reads);
 }
 assert.ok(endpoint.indexOf('persistDraft(serialize($group))')<endpoint.indexOf('echo $view'));
 assert.ok(endpoint.indexOf('groupParticipantCount()')<endpoint.indexOf('afegirDadesAlumne'));
 assert.match(php,/groupParticipantView\(\): string/);
 assert.match(php,/grup-participants-list/);
 assert.match(php,/class='camp'>"\.\$contactDocumentLabel\."/);
 assert.match(js,/mostrarConegut\(conegutId, true\)/);
 assert.match(js,/conegutAltres = \$\(this\)\.val\(\)/);
 assert.match(js,/if \(conegutId === "conegut-altres"\) conegut \+=/);
 const summary=read(prefix+'/ajax/mostrar_resum_dades_descompte_grup.php');
 assert.match(summary,/groupParticipantCount\(\) !== \$_GET\['numAlumnes'\]/);
}
console.log('PASS participant ACK at 5 and 10; fail-closed count mismatch, legacy compatibility, referral and document wiring in WEB/PAY');
