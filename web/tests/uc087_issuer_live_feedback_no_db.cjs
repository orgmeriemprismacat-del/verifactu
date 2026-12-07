'use strict';
// UC087 issuer feedback: pure JS regression, no public requests, PHP or database.
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const channels = [
  'mostrarInscripcions.min.js', 'mostrarInscripcionsAfiliats.min.js',
  'mostrarInscripcioPack.min.js', 'mostrarInscripcioTaller.min.js'
];
let checks = 0;
for(const name of channels) {
  const file = 'web/js1619773569/' + name;
  const source = fs.readFileSync(sourcePath(path.join(root,file)), 'utf8');
  const start = source.indexOf('function validarPass() {');
  const end = source.indexOf('\nfunction validarPerfils() {',start);
  assert.ok(start > -1 && end > start,name + ' validator present');
  let number='AB-1234',country='MA',catalog='ES FR MA';
  const errors=new Map();
  const $ = selector => ({
    val: () => selector === '#pass' ? number : country,
    attr: key => selector === '#pais_emissor_document' && key === 'data-uc087-issuer-countries' ? catalog : undefined
  });
  const validate=vm.runInNewContext(source.slice(start,end)+'\nvalidarPass;',{
    $, validacioCampBuit: () => number.trim() ? '' : 'Camp obligatori',
    mostrarError: (id,error) => errors.set(id,error),
    eliminarError: id => errors.delete(id)
  });
  assert.equal(validate(),'',name+' accepts MA'); checks++;
  assert.equal(errors.size,0,name+' no stale error'); checks++;
  country='ma';
  assert.equal(validate(),'',name+' accepts ASCII lowercase'); checks++;
  country='ZZ';
  assert.ok(validate().includes('país emissor'),name+' rejects unknown country'); checks++;
  assert.ok(errors.has('pais_emissor_erroni') && !errors.has('dni_erroni'),name+' error anchored to country'); checks++;
  country='MA';
  assert.equal(validate(),'',name+' clears error after valid input'); checks++;
  assert.equal(errors.size,0,name+' removes country message'); checks++;
  number='AB';
  assert.ok(validate().includes('Número de document incorrecte'),name+' rejects invalid passport'); checks++;
  assert.ok(errors.has('dni_erroni') && !errors.has('pais_emissor_erroni'),name+' passport error remains separate'); checks++;
  number='AB-1234';catalog='';
  assert.ok(validate().includes('catàleg'),name+' missing catalog fails closed'); checks++;
  catalog='ES FR MA';
  assert.equal(validate(),'',name+' valid catalog recovers'); checks++;
  number='';
  assert.equal(validate(true),'',name+' country-only does not demand passport number'); checks++;

  const eventStart=source.indexOf('// UC087: independently recheck the issuer as it changes');
  const eventEnd=source.indexOf('$(".form-dades #doc")',eventStart);
  assert.ok(eventStart>0 && eventEnd>eventStart,name+' country events wired');
  const callbacks=new Map();
  let spanish=false,validations=0,clears=0;
  const form={
    off(){callbacks.clear();return this;},
    on(events,selector,fn){
      assert.equal(selector,'#pais_emissor_document');
      for(const event of events.split(' '))callbacks.set(event.split('.')[0],fn);
      return this;
    }
  };
  vm.runInNewContext(source.slice(eventStart,eventEnd),{
    $: selector => typeof selector==='object' ? {val:()=>country} : selector==='.form-dades' ? form : null,
    esDocumentEspanyol:()=>spanish,
    eliminarError:()=>{clears++;},
    validarPass:onlyIssuer=>{assert.equal(onlyIssuer,true);validations++;}
  });
  assert.equal(callbacks.size,3,name+' binds input/change/blur'); checks++;
  country='M';callbacks.get('input')({type:'input'});
  assert.equal(validations,0,name+' avoids early warning'); checks++;
  country='MA';callbacks.get('input')({type:'input'});
  assert.equal(validations,1,name+' checks two-letter country'); checks++;
  callbacks.get('change')({type:'change'});
  callbacks.get('blur')({type:'blur'});
  assert.equal(validations,3,name+' checks change and blur'); checks++;
  spanish=true;callbacks.get('change')({type:'change'});
  assert.equal(validations,3,name+' DNI/NIE skip foreign validation'); checks++;
  assert.ok(clears>=2,name+' clears stale feedback'); checks++;
}
for(const form of ['InscripcioCurs.php','InscripcioCursAfiliat.php','InscripcioPack.php','InscripcioTaller.php']) {
  const source=fs.readFileSync(sourcePath(path.join(root,'web/'+form)),'utf8');
  assert.ok(source.includes("id='pais_emissor_erroni'"),form+' has accessible feedback'); checks++;
  assert.ok(source.includes('Uc087StudentDocument::issuerCountries()'),form+' uses canonical country catalog'); checks++;
}
const css=fs.readFileSync(sourcePath(path.join(root,'web/css1619773569/inscripcio.min.css')),'utf8');
assert.ok(css.includes('.prisma-issuer-error.erroni:after{display:none}')); checks++;
for(const page of ['pagina_inscripcions.php','pagina_inscripcio_afiliats.php','pagina_inscripcio_pack.php','pagina_inscripcio_taller.php']) {
  const source=fs.readFileSync(sourcePath(path.join(root,'web/'+page)),'utf8');
  assert.ok(source.includes('-issuer-feedback-20261103'),page+' JS cache invalidated'); checks++;
  assert.ok(source.includes('20261103-issuer-feedback-3'),page+' CSS cache invalidated'); checks++;
}
console.log('UC087 issuer live feedback '+checks+'/'+checks+' PASS: synthetic JS/source, no browser or PHP');
