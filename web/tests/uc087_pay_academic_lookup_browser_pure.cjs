'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Exact academic lookup functions with in-memory fields only. No PHP, native
// Node/browser, HTTP, SQL, payment, fiscal validation or enrollment executes.
module.exports = function runAcademicPayLookup(read, evaluate) {
  const bundles = [
    ['web/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js', 'web/pagina_confirmacio_inscripcio_automatic.php'],
    ['web/js1619773569/mostrarPagamentAutomatic.min.js', 'web/pagina_pagament_automatic.php']
  ];
  let checks = 0, lifecycleChecks = 0;
  const check = (ok, label) => { if (!ok) throw new Error('UC087 PAY academic lookup: ' + label); ++checks; };
  function section(source, name) {
    const start = source.indexOf('function ' + name + '(');
    if (start < 0) throw new Error('Missing academic lookup function ' + name);
    const end = source.indexOf('\nfunction ', start + 1);
    return source.slice(start, end < 0 ? source.length : end);
  }
  const approvedValidator = section(read('web/js1619773569/mostrarInscripcions.min.js'), 'validarNifNieAlumne');
  function observe(source, number, enrolled, spanish, invoke = 'validarNif') {
    const state = {errors: [], cleared: 0, submitted: 0};
    const label = spanish ? 'NIF/NIE de l’alumne/a' : 'Una altre documentació de l’alumne/a';
    const fields = {number, enrolled};
    const $ = selector => ({
      val: () => selector === '#dni' ? fields.number : fields.enrolled,
      text: () => label,
      submit: () => { ++state.submitted; }
    });
    const code = ['numeroDocumentEspanyolPagament', 'validarNifNieAlumne', 'validarNif', 'validarPass']
      .map(name => section(source, name)).join('\n');
    const api = evaluate(code + '\n({validarNif,validarPass});', {
      $, validacioCampBuit: () => number.trim() === '' ? 'Cal omplir el camp' : '',
      mostrarError: (_id, error) => state.errors.push(error),
      eliminarError: () => { ++state.cleared; }
    });
    const error = api[invoke]();
    return {accepted: error === '', error, state, fields};
  }
  function exerciseLifecycle(source, verify) {
    const state = {spanish: true, number: '', enrolled: '', errors: [], validations: 0,
      cleared: 0, unrelated: 0, inputWrites: 0, submitted: 0, handlers: []};
    const form = {
      off(namespace, selector) {
        state.handlers = state.handlers.filter(entry => entry.selector !== selector || !entry.event.endsWith(namespace));
        return this;
      },
      on(event, selector, callback) { state.handlers.push({event, selector, callback}); return this; }
    };
    const emit = event => {
      for (const entry of [...state.handlers]) {
        if (entry.selector === '#dni' && entry.event.split('.')[0] === event) entry.callback();
      }
    };
    const $ = selector => selector === '.form-dades' ? form : {
      val(...args) {
        if (args.length) { ++state.inputWrites; throw new Error('Academic lookup cannot rewrite a field'); }
        return selector === '#dni' ? state.number : state.enrolled;
      },
      text: () => state.spanish ? 'NIF/NIE de l’alumne/a' : 'Una altre documentació de l’alumne/a',
      html: () => {}, focus: () => emit('focus'), submit: () => { ++state.submitted; }
    };
    form.on('change.payment', '#dni', () => { ++state.unrelated; });
    form.on('focus.payment', '#nom-titular', () => { ++state.unrelated; });
    const code = ['mostrarDocumentacio', 'numeroDocumentEspanyolPagament', 'validarNifNieAlumne', 'validarNif', 'validarPass']
      .map(name => section(source, name)).join('\n');
    const api = evaluate("var documentacio = 'earlier declaration';\n" + code + '\n({select:mostrarDocumentacio, declaration:()=>documentacio});', {
      $, validacioCampBuit: () => { ++state.validations; return state.number.trim() === '' ? 'Cal omplir el camp' : ''; },
      mostrarError: (_id, error) => state.errors.push(error), eliminarError: () => { ++state.cleared; }
    });
    let oldSpanish, oldForeign;
    const select = spanish => {
      state.spanish = spanish;
      api.select(spanish ? 'doc-dni' : 'doc-passaport');
      const academic = state.handlers.filter(entry => entry.event.endsWith('.uc087paydocument') && entry.selector === '#dni');
      verify(academic.length === 3 && ['change', 'blur', 'focus'].every(event =>
        academic.filter(entry => entry.event.split('.')[0] === event).length === 1), 'one academic handler per event after selector change');
      verify(state.handlers.filter(entry => entry.event.endsWith('.payment')).length === 2,
        'selector change preserves unrelated delegated handlers');
      const changed = academic.find(entry => entry.event.startsWith('change.')).callback;
      if (spanish && !oldSpanish) oldSpanish = changed;
      if (!spanish && !oldForeign) oldForeign = changed;
    };
    for (let toggle = 0; toggle < 12; ++toggle) {
      const spanish = toggle % 2 === 0;
      select(spanish);
      state.number = spanish ? ' z-1234.567 r ' : ' ab.cd/12-34 ';
      state.enrolled = spanish ? 'Z1234567R' : 'AB.CD/12-34';
      for (const event of ['change', 'blur']) {
        const before = state.validations;
        state.errors = [];
        emit(event);
        verify(state.validations === before + 1 && state.errors.length === 0, 'one current-mode validation per ' + event);
        verify(api.declaration() === state.number.trim(), 'event preserves the raw declaration in documentacio');
      }
      const validations = state.validations, cleared = state.cleared;
      emit('focus');
      verify(state.validations === validations && state.cleared === cleared + 1, 'one focus clear without validation');
      verify(state.inputWrites === 0 && state.submitted === 0, 'events neither rewrite fields nor submit payment');
    }
    select(false);
    state.number = state.enrolled = 'Z1234567A'; state.errors = [];
    oldSpanish();
    verify(state.errors.length === 0 && api.declaration() === 'Z1234567A', 'saved Spanish callback follows current foreign mode');
    select(true);
    state.number = state.enrolled = 'Z1234567A'; state.errors = [];
    oldForeign();
    verify(state.errors.length === 1 && api.declaration() === 'Z1234567A', 'saved foreign callback follows current Spanish mode');
    verify(state.unrelated === 12 && state.inputWrites === 0 && state.submitted === 0,
      'unrelated field listeners survive every toggle without field writes or payment submission');
  }
  const spanishCases = [
    ['DNI', '12345678Z', '12345678Z', true],
    ['lowercase ASCII DNI', '12345678z', '12345678Z', true],
    ['formatted DNI', ' 12.345-678 z ', '12345678Z', true],
    ['ASCII whitespace DNI', '12\t345\n678 z', '12345678Z', true],
    ['historical formatted enrollment', '12345678Z', '12.345.678Z', true],
    ['NIE X', 'X1234567L', 'X1234567L', true],
    ['NIE Y', 'Y1234567X', 'Y1234567X', true],
    ['NIE Z', 'Z1234567R', 'Z1234567R', true],
    ['formatted lowercase NIE Z', ' z-1234.567 r ', 'Z1234567R', true],
    ['wrong DNI checksum', '12345678A', '12345678A', false],
    ['wrong NIE checksum', 'Z1234567A', 'Z1234567A', false],
    ['different valid enrolled DNI', '12345678Z', '00000015S', false],
    ['wrong NIE prefix', 'W1234567R', 'W1234567R', false],
    ['Unicode long s', '00000015\u017f', '00000015S', false],
    ['fullwidth digits', '１２３４５６７８Z', '12345678Z', false],
    ['embedded zero width', '1234\u200b5678Z', '12345678Z', false],
    ['slash is not a Spanish separator', '1234/5678Z', '12345678Z', false],
    ['empty field', ' ', '12345678Z', false]
  ];
  const foreignCases = [
    ['passport', ' ab.cd/12-34 ', 'AB.CD/12-34', true],
    ['foreign identity', 'aa  bb-1', 'AA  BB-1', true],
    ['other supporting document', 'abc', 'ABC', true],
    ['thirty characters', 'a'.repeat(30), 'A'.repeat(30), true],
    ['numeric foreign document keeps its own format', '12345678A', '12345678A', true],
    ['NIE-shaped foreign document is not inferred', 'Z1234567A', 'Z1234567A', true],
    ['punctuation is meaningful', 'AB-CD', 'ABCD', false],
    ['slash is meaningful', 'AB/CD', 'ABCD', false],
    ['internal spaces are meaningful', 'AA  BB-1', 'AA BB-1', false],
    ['Unicode is not ASCII S', 'AB\u017f1234', 'ABS1234', false],
    ['empty foreign field', '', 'ABC', false]
  ];
  for (const [file, loader] of bundles) {
    const source = read(file);
    evaluate(source, {}, true);
    check(true, file + ' complete bundle parses without executing page code');
    check(section(source, 'validarNifNieAlumne').trimEnd() === approvedValidator.trimEnd(),
      file + ' reuses the approved academic validator literally');
    check(read(loader).includes(file.split('/').pop() + '?ver=pay-uc087-academic-lookup-20261026'),
      loader + ' refreshes the changed active bundle');
    for (const [label, number, enrolled, accepted] of spanishCases) {
      const result = observe(source, number, enrolled, true);
      check(result.accepted === accepted, file + ' Spanish academic lookup: ' + label);
      check(result.fields.number === number && result.fields.enrolled === enrolled && result.state.submitted === 0,
        file + ' validation leaves form bytes and submission untouched: ' + label);
    }
    for (const [label, number, enrolled, accepted] of foreignCases) {
      for (const invoke of ['validarNif', 'validarPass']) {
        const result = observe(source, number, enrolled, false, invoke);
        check(result.accepted === accepted, file + ' other-document lookup: ' + label + '/' + invoke);
        check(result.fields.number === number && result.fields.enrolled === enrolled && result.state.submitted === 0,
          file + ' keeps full foreign declaration bytes: ' + label + '/' + invoke);
      }
    }
    for (const [label, old, replacement, probe] of [
      ['Z prefix', "{'X':'0','Y':'1','Z':'2'}", "{'X':'0','Y':'1'}", s => observe(s, 'Z1234567R', 'Z1234567R', true).accepted],
      ['canonical enrolled value', "numeroDocumentEspanyolPagament($('#dniInscrit').val())", "$('#dniInscrit').val()", s => observe(s, '12345678Z', '12.345.678Z', true).accepted],
      ['explicit Spanish selection', "if ($('#doc .element-selected').text().trim().indexOf('NIF/NIE') < 0) return validarPass();", '', s => observe(s, 'Z1234567A', 'Z1234567A', false).accepted],
      ['foreign punctuation', "const number = $('#dni').val().trim().replace(/[a-z]/g, letter => letter.toUpperCase());", "const number = $('#dni').val().trim().replace(/[.\\/-]/g, '').replace(/[a-z]/g, letter => letter.toUpperCase());", s => !observe(s, 'AB-CD', 'ABCD', false, 'validarPass').accepted]
    ]) {
      const changed = source.replace(old, replacement);
      check(changed !== source && !probe(changed), file + ' negative control detects loss of ' + label);
    }
    const beforeLifecycle = checks;
    exerciseLifecycle(source, (ok, label) => check(ok, file + ' lifecycle: ' + label));
    for (const [label, old, replacement] of [
      ['namespaced removal', "form.off('.uc087paydocument', '#dni');", ''],
      ['current mode in saved callbacks', '        validarNif();\n        documentacio',
        "        if (id === 'doc-passaport') validarPass(); else validarNif();\n        documentacio"]
    ]) {
      const changed = source.replace(old, replacement);
      let rejected = false;
      try { exerciseLifecycle(changed, ok => { if (!ok) throw new Error('Lifecycle negative control'); }); }
      catch (_) { rejected = true; }
      check(changed !== source && rejected, file + ' negative control detects loss of ' + label);
    }
    lifecycleChecks += checks - beforeLifecycle;
  }
  return {checks, lookup_checks: checks - lifecycleChecks, lifecycle_checks: lifecycleChecks,
    negative_controls: bundles.length * 6, passed: true,
    execution: 'exact academic lookup JS with memory-only fields and source contracts; no native PHP/Node/browser/HTTP/SQL/fiscal flow'};
};
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
  const root = path.resolve(__dirname, '../..');
  const result = module.exports(file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8'),
    (code, context, parseOnly) => parseOnly ? new vm.Script(code) : vm.runInNewContext(code, context));
  console.log(JSON.stringify(result));
}
