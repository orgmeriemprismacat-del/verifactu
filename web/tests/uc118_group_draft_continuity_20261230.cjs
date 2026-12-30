'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
for (const base of ['web/public','sif/private/checkout-release']) {
    const read = p => fs.readFileSync(path.join(root,base,p),'utf8');
    const js = read('js1619773569/mostrarDescompteGrup.min.js');
    const start = js.indexOf('requestPagina4.done(function(page) {');
    const end = js.indexOf('numAlumnesGrup = serverCount;',start);
    assert.ok(start >= 0 && end > start);
    const prefix = js.slice(start+'requestPagina4.done(function(page) {'.length,end);
    for (const serverCount of [null, 0, 2, 3]) {
        const ctx = {grupConsultaEnCurs:true, numAlumnesGrup:3, grupResumErrorPendent:'old', errors:0,
            recompteParticipantsGrup:()=>serverCount, page:'fixture',
            $:()=>({stop(){return this},fadeIn(){return this}}),
            errorConsultaGrup(){ctx.errors++}};
        vm.runInNewContext('(function(){'+prefix+'numAlumnesGrup=serverCount;})()',ctx);
        assert.equal(ctx.numAlumnesGrup,3);
        assert.equal(ctx.errors,serverCount===3?0:1);
    }
    const add = read('ajax/afegirAlumne_desompteGrup.php');
    assert.ok(add.indexOf('persistDraft(serialize($group))') < add.indexOf("echo 'OK'"));
    for (const file of ['mostra_dades_curs_i_grup.php','mostrar_formulari_dades_contacte.php','mostrar_resum_dades_descompte_grup.php']) {
        const src=read('ajax/'+file);
        assert.match(src,/readDraft\(\$_SESSION\)/);
        assert.match(src,/persistDraft\(serialize\(\$descompteGrup\)\)/);
        assert.ok(src.indexOf('persistDraft(') < src.indexOf('echo $mostrar'));
    }
    const final=read('ajax/enviaDades_DescompteGrup.php');
    assert.match(final,/readDraft\(\$_SESSION\)/);
    assert.match(final,/writeDraft\(\$_SESSION, serialize\(\$descompteGrup\)\)/);
    const summary=read('ajax/mostrar_resum_dades_descompte_grup.php');
    assert.match(summary,/UC118_GROUP_SESSION_COUNT_MISMATCH/);
}
console.log('PASS UC118 staged count cannot regress silently; same draft across steps, WEB/PAY');
