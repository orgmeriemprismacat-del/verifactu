'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');
const common = {nom:'nom_cognom_erroni',cog:'cognom_erroni',nif:'dni_erroni',telf:'telf_erroni',email:'correu_erroni',email_conf:'correu_conf_erroni',adreca:'adreca_erroni',cp:'cp_erroni',poble:'poble_erroni'};
for (const [file, required, optional] of [
  ['app/RegalCurs.php',{...common,desti:'desti_erroni'},['origen','dedicatoria','comentaris']],
  ['app/BescanviaRegal.php',{...common,codiRegal:'codiRegal_erroni'},['titol_de','comentaris']]
]) {
  const source = read(file);
  for (const id of [...Object.keys(required), ...optional]) {
    assert.ok(source.includes("for='" + id + "'"), file + ': label ' + id);
    const tags = [...source.matchAll(/<(?:input|textarea)\b[^>]*>/g)].map(m => m[0]);
    const tag = tags.find(t => t.includes("id='" + id + "'"));
    assert.ok(tag, file + ': missing ' + id);
    assert.ok(tag.includes("name='" + id + "'"), file + ': name ' + id);
    assert.equal(/\srequired(?:\s|>)/.test(tag), Object.hasOwn(required,id), file + ': required ' + id);
    if (Object.hasOwn(required,id)) {
      assert.ok(tag.includes("aria-describedby='" + required[id] + "'"), file + ': error association ' + id);
      assert.ok(source.includes("id='" + required[id] + "'"), file + ': missing error target ' + id);
    }
  }
  assert.ok(!source.includes("<label class='position-absolute mb-0'>"), file + ': unassociated label');
}
for (const [file,count] of [['public/js1619773569/mostrarRegal.min.js',1],['public/js1619773569/mostrarBescanvia.min.js',6]]) {
  const source = read(file);
  assert.equal(source.split("for='\" + idInput + \"'").length-1,count,file + ': dynamic labels');
  assert.equal(source.split("required aria-required='true' aria-describedby='\" + idError + \"'").length-1,count,file + ': dynamic required/error');
}
console.log('REGAL static form accessibility contract PASS');
