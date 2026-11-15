'use strict';
const fs=require('node:fs'), path=require('node:path'), assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const js=read('public/js1619773569/mostrarInscripcionsTastets.min.js');
const page=read('public/pagina_inscripcions_tastets.php');
const backend=read('public/ajax/enviarInscripcioTastet.php');
new Function(js);
assert.match(page,/mostrarInscripcionsTastets\.min\.js\?ver=pay-3-tastet-guard-20261104/);
assert.match(backend,/UC108_BACKEND_NOT_RELEASED/);
assert.match(js,/var mailing = '1';/);
assert.match(js,/if \(estatEnviamentTastet !== 'idle'\) return;/);
const i=js.indexOf('function enviarInscripcio() {');
const j=js.indexOf('\nfunction validacioCampBuit(',i);
assert(i>=0 && j>i);
const fn=js.slice(i,j);
function make() {
  const calls=[], errors=[], urls=[], props={};
  function $(s) {return {
    val(){return 'Valor';},
    html(v){return arguments.length?this:(s==='.nom-curs'?'Tastet de prova':s.includes('comConegut')?'Xarxes socials':'NIF/NIE');},
    prop(k,v){props[s+':'+k]=v;return this;},
    modal(){return this;}
  };}
  $.ajax=opts=>{const call={opts};calls.push(call);return {
    done(f){call.ok=f;return this;},
    fail(f){call.fail=f;return this;}
  };};
  const vars="var estatEnviamentTastet='idle';var path='/';var documentacio='12345678Z';var codiCurs='TAS';var urlPagina='/tastets/prova';var urlPart2='prova';";
  const flow=new Function('$','window','PrismaPay','mostrarModalError',vars+fn+'return {send:enviarInscripcio,state:()=>estatEnviamentTastet};')(
    $,{location:{replace:u=>urls.push(u)}},{url:u=>u},m=>errors.push(m));
  return {flow,calls,errors,urls,props};
}
const unavailable=make();
unavailable.flow.send();unavailable.flow.send();
assert.equal(unavailable.calls.length,1,'double call must only POST once');
assert.equal(unavailable.calls[0].opts.data.mailing,'1');
unavailable.calls[0].fail({status:503,responseText:'{"error":"UC108_BACKEND_NOT_RELEASED"}'});
unavailable.flow.send();
assert.equal(unavailable.flow.state(),'blocked');
assert.equal(unavailable.calls.length,1);
assert.match(unavailable.errors[0],/encara no estan habilitades/);
assert.equal(unavailable.props['#form_enviar_dades:disabled'],true);
const uncertain=make();
uncertain.flow.send();uncertain.calls[0].fail({status:0,responseText:''});uncertain.flow.send();
assert.equal(uncertain.flow.state(),'uncertain');
assert.equal(uncertain.calls.length,1);
assert.match(uncertain.errors[0],/consulta Secretaria/);
const duplicate=make();
duplicate.flow.send();duplicate.calls[0].ok('DUPLICATE');duplicate.flow.send();
assert.equal(duplicate.flow.state(),'duplicate');
assert.equal(duplicate.calls.length,1);
assert.equal(duplicate.urls.length,0);
const success=make();
success.flow.send();success.calls[0].ok('dGVzdA==');
assert.equal(success.flow.state(),'confirmed');
assert.match(success.urls[0],/^\/tastets\/confirmacio\/prova#/);
console.log('Tastet submit guard: JS syntax, 503, unknown result, duplicate, success PASS (mocked)');
