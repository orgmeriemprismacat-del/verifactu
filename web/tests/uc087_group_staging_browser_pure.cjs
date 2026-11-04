'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Exact active GRUP callbacks/handler with memory-only DOM/AJAX. Native deferred.
module.exports = function runGroupStaging(read, evaluate) {
  const source = read('web/js1619773569/mostrarDescompteGrup.min.js');
  const php = read('web/DescompteGrup.php');
  let checks = 0;
  const check = (ok, label) => { if (!ok) throw new Error(label); ++checks; };
  const section = name => {
    const start = source.indexOf('function ' + name + '(');
    const end = source.indexOf(name === 'mostrarPagina' ? '\nif ( urlPagina' : '\nfunction ', start + 1);
    if (start < 0) throw new Error('Missing helper ' + name);
    return source.slice(start, end < 0 ? source.length : end);
  };
  const start = source.indexOf("$('.cntPage').on('click', '#form_afegir_alumne'");
  const end = source.indexOf('//Quan es clica l\'element amb id «enrere»', start);
  const handler = source.slice(start, end);
  const callback = request => {
    const match = new RegExp(request + '\\.done\\(([^]*?)\\);\\s*' + request + '\\.fail\\(').exec(source);
    if (!match) throw new Error('Missing callback ' + request);
    return match[1];
  };
  const marker = (state, count) => "<input type='hidden' id='grup-participant-count' data-state='" + state + "' value='" + count + "'>";
  function setup() {
    let click, done, fail;
    const state = {requests: [], messages: [], rendered: 0, hidden: 0, html: [], props: {}};
    const values = {'#nom': 'Synthetic', '#cog': 'Student', '#nif': ' ab.cd/12-34 ', '#telf': '600000000', '#email': 'synthetic@example.invalid', '#adreca': 'Address', '#cp': '08001', '#poble': 'City', '#titol_de': '', '#comentaris': 'Original comment', '#group-student-type': 'PASSAPORT', '#group-student-issuer': ' fr ', '#grup-inscripcio-csrf': 'original-csrf'};
    const $ = selector => {
      const chain = {on(event, id, cb) { if (id === '#form_afegir_alumne') click = cb; return chain; },
        val() { return values[selector] ?? ''; }, html(value) { if (arguments.length) state.html.push(value); return arguments.length ? chain : (String(selector).includes('altres') ? 'ALTRES' : 'Synthetic profile'); },
        prop(name, value) { state.props[selector + ':' + name] = value; return chain; }};
      for (const method of ['remove', 'removeClass', 'addClass', 'css', 'fadeIn', 'animate', 'click', 'append']) chain[method] = () => chain;
      return chain;
    };
    $.ajax = options => { state.requests.push(options); return {done(cb) { done = cb; }, fail(cb) { fail = cb; }}; };
    const context = {$, numAlumnesGrup: 2, dadesGrup: [['first'], ['second']], codiPostal: '', grupParticipantEnviant: false, grupParticipantsPerRevisar: false, grupConsultaEnCurs: false, hemPassatPerLaPagina1: false, edicio: '11', any: 2025, dates: 'Original dates', conegut: 'Original referral',
      amagarModalAfegirAlumne() { ++state.hidden; }, mostrarPagina() { ++state.rendered; }, mostrarModalError(message) { state.messages.push(message); }, mostrarDates() {}, comHasConegut() {}};
    for (const name of ['validarNom', 'validarCognoms', 'validarTel', 'validarEmail', 'validarEmailConf', 'validarAdreca', 'validarPoble', 'validarPerfils', 'validarTitulacio', 'validarDocumentAlumneGrup']) context[name] = () => '';
    const api = evaluate(section('recompteParticipantsGrup') + '\n' + section('errorAfegirAlumneGrup') + '\n' + section('errorConsultaGrup') + '\n' + handler + '\n({' +
      'snapshot:()=>({count:numAlumnesGrup,rows:dadesGrup,pending:grupParticipantEnviant,review:grupParticipantsPerRevisar,edicio,any,dates,conegut}),' +
      'initialize:(' + callback('requestPagina2') + '),refresh:(' + callback('requestPagina4') + ')});', context);
    return {state, values, api, click: () => click(), done: body => done(body), fail: status => fail({status}, 'error', '<PRIVATE_RESPONSE>')};
  }
  for (const body of ['', 'Error', '<html>PRIVATE_RESPONSE</html>', 'OK<script>PRIVATE_RESPONSE</script>', null, 0, {}]) {
    const t = setup(); t.click();
    check(t.api.snapshot().count === 2 && t.api.snapshot().rows.length === 2, 'no optimistic participant before ACK');
    t.done(body);
    check(t.api.snapshot().count === 2 && t.api.snapshot().rows.length === 2 && !t.api.snapshot().pending && t.api.snapshot().review, 'malformed ACK keeps original rows and requires list refresh');
    check(t.state.hidden === 0 && t.state.rendered === 0 && t.state.messages.length === 1 && !t.state.messages[0].includes('PRIVATE_RESPONSE'), 'malformed ACK retains form and shows only fixed message');
    check(t.values['#grup-inscripcio-csrf'] === 'original-csrf' && t.values['#comentaris'] === 'Original comment', 'form and CSRF retained');
    t.click(); check(t.state.requests.length === 1, 'uncertain ACK cannot blindly append again');
  }
  for (const status of [422, 503, 0]) {
    const t = setup(); t.click(); t.fail(status);
    check(t.api.snapshot().count === 2 && t.api.snapshot().rows.length === 2 && t.state.hidden === 0 && t.state.rendered === 0, 'failed HTTP never stages locally');
    check(t.api.snapshot().review === (status !== 422), 'only explicit pre-staging validation rejection permits correction without refresh');
    check(t.state.messages.length === 1 && !t.state.messages[0].includes('PRIVATE_RESPONSE'), 'HTTP failure does not reflect response details');
  }
  for (const body of ['OK', ' \nOK\t']) {
    const t = setup(); t.click(); t.click();
    check(t.state.requests.length === 1, 'double click sends one participant POST');
    check(t.state.requests[0].method === 'POST' && t.state.requests[0].data.csrf_token === 'original-csrf', 'existing POST and CSRF preserved');
    t.done(body); t.done(body);
    const snap = t.api.snapshot();
    check(snap.count === 3 && snap.rows.length === 3 && snap.rows[2][2] === 'AB.CD/12-34' && snap.rows[2][11] === 'PASSAPORT' && snap.rows[2][12] === 'FR', 'one exact ACK appends original canonical participant metadata once');
    check(t.state.hidden === 1 && t.state.rendered === 1 && snap.review, 'success reloads authoritative list before another add');
  }
  for (const body of ['<html>PRIVATE_RESPONSE</html>', marker('initialized', 1), marker('staged', 0), marker('initialized', 0) + marker('initialized', 0)]) {
    const t = setup(); t.api.initialize(body);
    check(t.api.snapshot().count === 2 && t.api.snapshot().rows.length === 2 && t.state.html.length === 0, 'unverified initialization preserves existing local group');
  }
  const initialized = setup(); initialized.api.initialize(marker('initialized', 0));
  check(initialized.api.snapshot().count === 0 && initialized.api.snapshot().rows.length === 0 && initialized.state.html.length === 1, 'verified fresh server group clears old local rows/count');
  check(initialized.api.snapshot().edicio === '0' && initialized.api.snapshot().any === 0 && initialized.api.snapshot().dates === '' && initialized.api.snapshot().conegut === '', 'fresh group does not reuse old edition metadata');
  const refresh = setup(); refresh.api.refresh(marker('staged', 4));
  check(refresh.api.snapshot().count === 4 && refresh.api.snapshot().rows.length === 2 && !refresh.api.snapshot().review, 'authoritative refresh updates count without inventing or replacing participant fields');
  check(source.includes('} else if (numAlumnesGrup > 2)') && !source.includes('} else if (dadesGrup.length > 2)'), 'continue uses authoritative count after backtracking or uncertain ACK');
  check(php.includes("ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'") && php.includes('.self::groupHtml($this->dadesGrup[$i][$j]).'), 'participant HTML uses UTF8 quote-safe output escape');
  check((php.match(/\$alumnesInscrits = \$this->renderGroupParticipants\(\);/g) || []).length === 2, 'same safe participant view used in both active steps');
  check(php.includes("<th scope='col'>Document</th>") && !php.includes("<th scope='col'>Dni</th>"), 'academic document column is type-neutral');
  check(php.includes('.self::groupHtml($dates).') && php.includes('.self::groupHtml($conegut).') && php.includes('$contacteVista = array_map(static fn($value) => self::groupHtml($value), $this->dadesContacte[0]);'), 'summary escapes contact/date/referral views only');
  check(php.includes("$this->groupParticipantCountMarker('initialized')") && php.includes("$this->groupParticipantCountMarker('staged')") && php.includes('$numAlumnes = count($this->dadesGrup);'), 'server count markers derive from session participants');
  function navigation() {
    const state = {requests: [], handlers: new Map(), retry: false, messages: [], hidden: 0, form: 'original form and CSRF', props: {}};
    const values = {'#nom': 'Synthetic', '#cog': 'Student', '#nif': '12345678Z', '#telf': '600000000', '#email': 'synthetic@example.invalid', '#adreca': 'Address', '#cp': '08001', '#poble': 'City', '#titol_de': '', '#comentaris': 'Original', '#group-student-type': 'DNI', '#group-student-issuer': 'ES', '#grup-inscripcio-csrf': 'original-csrf'};
    const $ = selector => {
      const chain = {length: selector === '#revisar-grup' ? Number(state.retry) : 1,
        on(event, id, fn) { state.handlers.set(event + ':' + id, fn); return chain; },
        off() { if (selector === '.cntPage') state.handlers.clear(); return chain; },
        val() { return values[selector] ?? ''; },
        html(value) { if (arguments.length) { state.form = value; state.retry = value.includes('revisar-grup'); return chain; } return String(selector).includes('altres') ? 'ALTRES' : 'Profile'; },
        append(value) { state.retry ||= value.includes('revisar-grup'); return chain; },
        prop(name, value) { state.props[selector + ':' + name] = value; return chain; }};
      for (const method of ['remove', 'removeClass', 'addClass', 'css', 'fadeIn', 'animate', 'click']) chain[method] = () => chain;
      return chain;
    };
    $.ajax = options => { const request = {options}; state.requests.push(request); return {done(fn) { request.done = fn; }, fail(fn) { request.fail = fn; }}; };
    const context = {$, console: {log() {}}, pagina: 4, codiCurs: 'SYNTHETIC', numAlumnesGrup: 2, dadesGrup: [['first'], ['second']], codiPostal: '', hemPassatPerLaPagina4: false, grupParticipantEnviant: false, grupParticipantsPerRevisar: false, grupConsultaEnCurs: false,
      amagarModalAfegirAlumne() { ++state.hidden; }, mostrarModalError(message) { state.messages.push(message); }, mostrarDates() {}, comHasConegut() {}};
    for (const field of ['nomCentreContacte', 'nomPersonaContacte', 'cognomsPersonaContacte', 'dniPersonaContacte', 'telefonPersonaContacte', 'emailPersonaContacte', 'adrecaPersonaContacte', 'cpPersonaContacte', 'poblacioPersonaContacte']) context[field] = 'Original';
    for (const name of ['validarNom', 'validarCognoms', 'validarTel', 'validarEmail', 'validarEmailConf', 'validarAdreca', 'validarPoble', 'validarPerfils', 'validarTitulacio', 'validarDocumentAlumneGrup']) context[name] = () => '';
    const code = ['recompteParticipantsGrup', 'errorAfegirAlumneGrup', 'errorConsultaGrup', 'removeEvents', 'mostrarPagina'].map(section).join('\n');
    const api = evaluate(code + '\n({show:mostrarPagina,snapshot:()=>({count:numAlumnesGrup,pending:grupParticipantEnviant,review:grupParticipantsPerRevisar,reading:grupConsultaEnCurs})});', context);
    return {state, api, click: id => { const fn = state.handlers.get('click:' + id); if (!fn) throw new Error('Missing active handler ' + id); fn(); }};
  }
  const nav = navigation(); nav.api.show(); nav.state.requests[0].done(marker('staged', 2));
  nav.click('#form_afegir_alumne'); nav.state.requests[1].done('OK');
  check(nav.state.requests.length === 3 && nav.state.requests[2].options.method === 'GET', 'successful add performs one authoritative read after removing old handlers');
  nav.state.requests[2].fail({status: 503}, 'error', '<PRIVATE_RESPONSE>');
  check(nav.state.retry && nav.api.snapshot().review && !nav.api.snapshot().reading, 'failed post-add read keeps explicit retry and mutation lock');
  nav.click('#revisar-grup'); nav.click('#revisar-grup');
  check(nav.state.requests.length === 4, 'retry delegate survives failed reload and double click sends one GET');
  nav.state.requests[3].done('<html>PRIVATE_RESPONSE</html>'); nav.click('#revisar-grup');
  check(nav.state.requests.length === 5 && nav.state.requests.filter(request => request.options.method === 'POST').length === 1, 'malformed reload retains working GET retry without another participant POST');
  nav.state.requests[4].done(marker('staged', 3));
  check(nav.api.snapshot().count === 3 && !nav.api.snapshot().review && !nav.api.snapshot().reading, 'successful retry restores authoritative count and edit flow');
  const firstRead = navigation(); firstRead.api.show(); firstRead.state.requests[0].fail({status: 503}, 'error', '<PRIVATE_RESPONSE>');
  check(firstRead.state.retry && firstRead.state.form === 'original form and CSRF', 'initial failed transition preserves original form and creates safe retry affordance');
  firstRead.click('#revisar-grup');
  check(firstRead.state.requests.length === 2 && firstRead.state.requests.every(request => request.options.method === 'GET'), 'initial transition recovery reads group only');
  const dateContext = {$: () => ({html: () => undefined}), edicio: '11', any: 2025, edicioNoReconeguda() {}, edicioSensePerfil() {}};
  const dateState = evaluate(section('mostrarDates') + '\nmostrarDates(0);({edicio,any});', dateContext);
  check(dateState.edicio === '0' && dateState.any === 0, 'unavailable old edition is reset before trimming missing HTML');
  return {checks, passed: true, execution: 'exact GRUP JS callbacks with memory DOM/AJAX plus PHP source contracts; native PHP/Node/DB/HTTP/browser deferred'};
};
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
  const root = path.resolve(__dirname, '../..');
  console.log(JSON.stringify(module.exports(file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8'), (code, context) => vm.runInNewContext(code, context))));
}
