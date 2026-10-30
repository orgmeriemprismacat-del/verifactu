'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Real browser functions with an in-memory DOM/AJAX double. No HTTP, PHP,
// database, SMTP or native Node execution is required for the isolated V8 run.
// Native execution remains deferred: node web/tests/uc087_student_document_request_parity.cjs
module.exports = async function runAcademicDocumentRequestParity(read, evaluate) {
  const files = [
    ['CURS','web/js1619773569/mostrarInscripcions.min.js'],
    ['USOC','web/js1619773569/mostrarInscripcionsAfiliats.min.js'],
    ['PACK','web/js1619773569/mostrarInscripcioPack.min.js'],
    ['TALLER','web/js1619773569/mostrarInscripcioTaller.min.js']
  ];
  let checks = 0;
  const check = (ok, label) => {
    if (!ok) throw new Error('UC087 request parity: ' + label);
    checks++;
  };
  function section(source, name) {
    const start = source.indexOf('function ' + name + '(');
    check(start >= 0, name + ' exists');
    const next = [source.indexOf('\nfunction ',start + 1), source.indexOf('\nasync function ',start + 1)]
      .filter(index => index > start);
    return source.slice(start, next.length ? Math.min(...next) : source.length);
  }
  function helpers(source) {
    return ['tipusDocumentAlumne','esDocumentEspanyol','documentAlumneDeclarat','numeroDocumentAlumne']
      .map(name => section(source,name)).join('\n');
  }
  function environment(label, number) {
    const requests = [], events = new Map(), elements = new Map();
    const state = {enrolled:0, errors:0, modalErrors:0};
    function $(selector) {
      if (typeof selector === 'object') return selector;
      if (!elements.has(selector)) {
        elements.set(selector, {
          0: {},
          val: () => selector === '#nif' || selector === '#pass' ? number : selector === '#promo' ? 'COUPON' : '',
          text: () => label,
          html(value) { if (value === undefined) return ''; this.content=value; return this; },
          modal() { return this; },
          off(event) { events.delete(event); return this; },
          on(event,callback) { events.set(event,[...(events.get(event)||[]),callback]); return this; }
        });
      }
      return elements.get(selector);
    }
    $.ajax = options => {
      const pending = {options, success:null, failure:null};
      const deferred = {
        done(callback) { pending.success=callback; return this; },
        fail(callback) { pending.failure=callback; return this; }
      };
      requests.push(pending);
      return deferred;
    };
    const context = {
      $, path:'/', codiCurs:'COURSE', hores:'30', idPreu:'1', edicio:'10',
      checkCarnet:0, checkUSOC:0, checkDiscapacitat:0, checkFamNum:0,
      checkFamMono:0, checkVictViolencia:0,
      // Deliberately stale: no async request may use an earlier field value.
      documentacio:'PREVIOUS-STUDENT', promocionsTrobades:[],
      iniciarCalculPreuUC020:()=>42,
      finalitzarCalculPreuUC020:()=>{},
      mostrarModalError:()=>{state.modalErrors++;},
      errorFunction:()=>{state.errors++;},
      enviarInscripcio:()=>{state.enrolled++;}
    };
    return {
      context, requests, state, events,
      resolve(index,answer) {
        const pending=requests[index];
        if (pending.options.success) pending.options.success(answer);
        if (pending.success) pending.success(answer);
      },
      reject(index) { requests[index].failure({},'error','synthetic'); },
      click() {
        const target=$('#confirmInsc');
        for (const callbacks of [...events.values()]) {
          for (const callback of [...callbacks]) callback.call(target,{preventDefault(){}});
        }
      }
    };
  }
  for (const [channel,file] of files) {
    const source=read(file), helper=helpers(source);
    evaluate(source,{},true);
    check(true,channel+' full script parses without running page code');
    check(source.includes('dni: documentAlumneDeclarat(),'),channel+' original raw typed request remains in capability payload');
    check(!/\b(?:doc|document)\s*:\s*documentacio\b/.test(source),channel+' lookups do not use a stale presentation global');
    for (const [label,number,raw,canonical] of [
      ['DNI / NIF',' 12 345.678 z ','12 345.678 z','12345678Z'],
      ['NIE',' x-1234567 l ','x-1234567 l','X1234567L'],
      ['Passaport',' ab.cd/12-34 ','ab.cd/12-34','AB.CD/12-34'],
      ["Document d'identitat estranger",' aa  bb-1 ','aa  bb-1','AA  BB-1'],
      ['Altre document acreditatiu','abc','abc','ABC'],
      ['Passaport','a'.repeat(30),'a'.repeat(30),'A'.repeat(30)],
      ['DNI / NIF','','','']
    ]) {
      const fixture=environment(label,number);
      const get=evaluate(helper+'\n({raw:documentAlumneDeclarat, canonical:numeroDocumentAlumne});',fixture.context);
      check(get.canonical()===canonical,channel+' lookup number matches persisted format: '+label);
      check(get.raw()===raw,channel+' prior raw receipt payload bytes preserved: '+label);
      const payloadExpression=source.match(/\bdni:\s*([^,\n]+),/)[1];
      check(evaluate(helper+'\n('+payloadExpression+');',fixture.context)===raw,
        channel+' actual capability field reads current DOM without changing raw representation');
    }
  }

  const course=read(files[0][1]), courseHelpers=helpers(course);
  for (const [label,input,canonical] of [
    ['DNI / NIF','12 345.678 z','12345678Z'],
    ['Passaport','ab.cd/12-34','AB.CD/12-34']
  ]) {
    const price=environment(label,input);
    evaluate(courseHelpers+section(course,'calcularPreuSenseCodiPromo')+'\ncalcularPreuSenseCodiPromo;',price.context)(1,42);
    check(price.requests.length===1 && price.requests[0].options.data.doc===canonical,
      'real ordinary-price request reads current canonical '+label);
    const coupon=environment(label,input);
    evaluate(courseHelpers+section(course,'calcularPreu')+'\ncalcularPreu;',coupon.context)(1);
    check(coupon.requests.length===1 && coupon.requests[0].options.data.document===canonical,
      'real personal-coupon request reads current canonical '+label);
    const stacked=environment(label,input);
    evaluate(courseHelpers+section(course,'calcularCodiAcumulableUC020')+'\ncalcularCodiAcumulableUC020;',stacked.context)('synthetic',42);
    check(stacked.requests.length===1 && stacked.requests[0].options.data.doc===canonical,
      'real accumulated-price request reads current canonical '+label);
  }

  for (const [channel,file] of files.slice(0,2)) {
    const source=read(file), code=helpers(source)+section(source,'comprovaSiHaRealitzatElCurs');
    const fixture=environment('NIE','x-1234567 l');
    const history=evaluate(code+'\ncomprovaSiHaRealitzatElCurs;',fixture.context);
    history();
    check(fixture.requests.length===1,channel+' starts exactly one history lookup');
    check(fixture.requests[0].options.data.doc==='X1234567L',channel+' history number matches the DB identity');
    fixture.resolve(0,'Synthetic title|2025|10');
    check(fixture.state.enrolled===0,channel+' existing history waits for explicit confirmation');
    history(); fixture.resolve(1,'Synthetic title|2025|10');
    fixture.click(); fixture.click();
    check(fixture.state.enrolled===1,channel+' repeated modal visits and clicks cause one enrollment');

    const derived=environment('Passaport','ab/123');
    evaluate(code+'\ncomprovaSiHaRealitzatElCurs;',derived.context)();
    derived.resolve(0,''); derived.resolve(1,'BASE');
    check(derived.requests.length===3 && derived.requests[2].options.data.curs==='BASE'
      && derived.requests[2].options.data.doc==='AB/123',channel+' derived-course lookup remains reachable and canonical');
    derived.resolve(2,'Base title|2024|09');
    check(derived.state.enrolled===0,channel+' derived history waits for confirmation');
    derived.click(); derived.click();
    check(derived.state.enrolled===1,channel+' derived history creates at most one enrollment');

    const fresh=environment('DNI / NIF','12345678Z');
    evaluate(code+'\ncomprovaSiHaRealitzatElCurs;',fresh.context)();
    fresh.resolve(0,'');fresh.resolve(1,'');
    check(fresh.requests.length===2 && fresh.state.enrolled===1,channel+' absent direct and derived history proceeds once');

    const refused=environment('DNI / NIF','12345678Z');
    evaluate(code+'\ncomprovaSiHaRealitzatElCurs;',refused.context)();
    refused.resolve(0,'Error: unavailable');
    check(refused.requests.length===1 && refused.state.enrolled===0 && refused.state.modalErrors===1,
      channel+' history error cannot proceed to enrollment');
    const failed=environment('DNI / NIF','12345678Z');
    evaluate(code+'\ncomprovaSiHaRealitzatElCurs;',failed.context)();
    failed.reject(0);
    check(failed.state.enrolled===0 && failed.state.errors===1,channel+' failed lookup cannot proceed to enrollment');
  }
  for (const file of ['web/pagina_inscripcions.php','web/pagina_inscripcio_afiliats.php',
    'web/pagina_inscripcio_pack.php','web/pagina_inscripcio_taller.php']) {
    check(read(file).includes('?ver=pay-9-uc087-confirmation-ack'),file+' new canonical-preview cache version');
  }
  // UC111 no longer uploads through an unauthenticated public legacy endpoint.
  // Exercise the actual pending-handoff function and post-receipt branch; an
  // enrollment receipt never claims documentary custody or redirects to PAY.
  check(!course.includes('ajax/enviarImatgeSocRecentTitulat.php'), 'legacy public upload caller retired');
  check(!course.includes("formData.append('documentacio'"), 'no document identifier sent to legacy uploader');
  check(!course.includes("$('#resguard')"), 'WEB enrollment does not read an obsolete file chooser');
  const handoff = section(course, 'mostrarJustificantNovellPendent');
  const handoffAt = course.indexOf('mostrarJustificantNovellPendent();');
  const branchAt = course.lastIndexOf("if (tipusCurs !== 'S' && socRecentTitulat === 'yes')", handoffAt);
  const redirectAt = course.indexOf('window.location.replace(urlConf);', handoffAt);
  check(branchAt > 0 && redirectAt > handoffAt, 'real post-receipt pending handoff precedes PAY navigation');
  const branch = course.slice(branchAt, redirectAt + 'window.location.replace(urlConf);'.length);
  for (const [recent, subsidized, rawUrl, expectedLink] of [
    ['yes', false, 'https://campus-dev.example.test/intranet-alumnes/titulacio-docent-novell.php', true],
    ['yes', false, '', false],
    ['yes', false, 'https://campus.prisma.cat/intranet-alumnes/titulacio-docent-novell.php', false],
    ['yes', false, 'javascript:alert(1)', false],
    ['no', false, '', false],
    ['yes', true, '', false],
  ]) {
    const state = {redirects:0, uploads:0, texts:{}, links:[], shown:[]};
    const payload = {requestToken:'original-private-capability', dni:'ORIGINAL-RAW-DOCUMENT'};
    const $ = selector => ({
      modal(action) { if (action === 'show') state.shown.push(selector); },
      text(value) { state.texts[selector] = value; },
    });
    $.ajax = () => { state.uploads++; throw new Error('Unexpected public upload'); };
    const target = {appendChild:link => state.links.push(link)};
    const document = {
      getElementById:id => id === 'cnt_input_resguard' ? {getAttribute:() => rawUrl} : target,
      createElement:() => ({}),
    };
    const action = evaluate(handoff + '\n(function(){' + branch + '});', {
      $,document,URL,PrismaPay:{webUrl:() => 'https://web-dev.prisma.cat/'},
      tipusCurs:subsidized ? 'S' : 'O', socRecentTitulat:recent,
      uc107Payload:payload, urlConf:'/confirmacio/#original-receipt',
      window:{location:{replace:() => {state.redirects++;}}},
    });
    action();
    const pending = recent === 'yes' && !subsidized;
    check(state.uploads === 0 && state.redirects === (pending ? 0 : 1),
      'UC111 pending proof does not upload or navigate to payment');
    check(payload.requestToken === 'original-private-capability' && payload.dni === 'ORIGINAL-RAW-DOCUMENT',
      'pending handoff preserves the original enrollment capability and document');
    check(state.links.length === (expectedLink ? 1 : 0), 'only configured same-environment campus navigation offered');
    if (pending) {
      check(state.texts['#modalSuccessTitle'] === 'Justificant pendent de presentar'
        && state.texts['#modalSuccessBody'].includes('La matrícula s’ha registrat.')
        && state.texts['#modalSuccessBody'].includes('continua pendent'),
        'receipt and pending documentary custody are stated separately');
    }
  }
  return {checks, passed:true, execution:'isolated real JS with in-memory DOM/AJAX doubles; no PHP/HTTP/DB'};
};

if (typeof require !== 'undefined' && require.main === module) {
  const fs=require('node:fs'), path=require('node:path'), vm=require('node:vm');
  const root=path.resolve(__dirname,'..','..');
  module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'),
    (code,context,parseOnly)=>parseOnly?new vm.Script(code):vm.runInNewContext(code,context))
    .then(result=>console.log(JSON.stringify(result)))
    .catch(error=>{console.error(error);process.exitCode=1;});
}
