'use strict';
// UC-020d: invoke EXACT versioned JS browser methods with fake $.ajax and DOM.
// Deterministic, side-effect-free test; no browser, HTTP, DB, SMTP, Redsys.
// This exercises the actual branching, request-version gate and full cent math.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const ui = fs.readFileSync(path.resolve(__dirname,
  '../js1619773569/mostrarInscripcions.min.js'), 'utf8');

function extract(name) {
  const start = ui.indexOf('function ' + name + '(');
  assert.ok(start >= 0, 'Missing function ' + name);
  const begin = ui.indexOf('{', start);
  let depth = 0;
  for (let i = begin; i < ui.length; ++i) {
    if (ui[i] === '{') depth++;
    if (ui[i] === '}' && --depth === 0) return ui.slice(start, i + 1);
  }
  throw new Error('Unclosed actual JS function ' + name);
}
const functions = [
  'preuPromoPercentatgeCentims', 'preuPromoImportFixCentims',
  'aplicarPreuCodiPromocions', 'calcularPreuAcumulableUC020d',
].map(extract).join('\n\n');
const build = new Function('environment', `
  var $ = environment.$;
  var path = '/', codiCurs = 'CURS', hores = '30', idPreu = 4,
    edicio = 'OCT', preuCurs = 100, preuInscripcio = 100,
    promocioAplicada = '', promocioATrobadaplicada = '',
    checkCarnet = 0, checkUSOC = 0, checkDiscapacitat = 0,
    checkFamNum = 0, checkFamMono = 0, checkVictViolencia = 0,
    tipusPreuAplicat = -1, missPreu = '';
  function esCalculPreuVigentUC020() { return environment.isCurrent(); }
  function finalitzarCalculPreuUC020(version, result = true) {
    environment.completions.push([version,result]);
  }
  function mostrarModalError(message) { environment.errors.push(message); }
  function errorFunction() { environment.errors.push('AJAX_FAILED'); }
  function mostraPreu(message, modal, ok) {
    environment.displays.push([message, modal, ok]);
  }
  ${functions}
  return {
    run: promo => calcularPreuAcumulableUC020d(promo, 17),
    state: () => ({preuInscripcio, tipusPreuAplicat, promocioAplicada,
      displays: environment.displays, errors: environment.errors,
      completions: environment.completions, ajaxArgs: environment.ajaxArgs}),
  };
`);
function scenario(answer, mode = '0', value = '10', current = true) {
  const env = {errors:[], displays:[], completions:[], ajaxArgs:[],
    isCurrent:()=>current};
  const $ = selector => ({
    html: value => value === undefined ? (selector === '#doc .element-selected' ? 'NIF/NIE' : '') : '',
    val: () => selector === '#nif' ? 'SYNTHETIC-A'
      : selector === '#promo' ? 'AUTUMN10' : '',
  });
  $.ajax = options => {
    env.ajaxArgs.push(options);
    return {
      done(callback) { if (answer !== null) callback(answer); return this; },
      fail(callback) { if (answer === null) callback({status:503}, 'error', ''); return this; },
    };
  };
  env.$ = $;
  const app = build(env);
  app.run('1|1|0||OCT|CURS|' + value + '|' + mode
    + '|5.00|90.00|1');
  return app.state();
}
let n = 0;
function check(condition, message) { assert.ok(condition, message); n++; }
const stacked = scenario('20|80.00|Temporary|Valid');
check(stacked.preuInscripcio === 72, '100 -> 80 -> 72 exact cents');
check(stacked.tipusPreuAplicat === 20, 'retains actual temporal type');
check(stacked.promocioAplicada === 'AUTUMN10|10|0', 'retains code, not browser price authority');
check(stacked.displays.length === 1 && stacked.errors.length === 0,
  'one displayed result and no synthetic errors');
check(stacked.completions.length === 1 && stacked.completions[0][1] === true,
  'async chain completes exactly once');
check(stacked.ajaxArgs[0].method === 'GET'
  && stacked.ajaxArgs[0].data.doc === 'SYNTHETIC-A',
  'uses existing WEB price lookup with user-selected identity');

const amount = scenario('20|80.00|Temporary|Valid', '1', '10');
check(amount.preuInscripcio === 75, 'fixed amount 5 applies after temporal 80');
const fixed = scenario('20|80.00|Temporary|Valid', '2', '0');
check(fixed.preuInscripcio === 90 || fixed.errors.length > 0,
  'absolute fixed price above current net is never accepted');
check(fixed.completions.length === 1 && fixed.completions[0][1] === false,
  'invalid fixed-price coupon refuses checkout');
const single = scenario('0|0|0|0');
check(single.preuInscripcio === 90 && single.tipusPreuAplicat === 0,
  'ACUM1 on base when no prior discount');
for (const [response,label] of [
  ['1|90.00|AP|No', 'non-temporal student'],
  ['4|90.00|USOC|No', 'non-temporal USOC'],
  ['15|80.00|Special|No', 'unresolved TYPE15'],
  ['broken data', 'invalid commercial source'],
]) {
  const x = scenario(response);
  check(x.displays.length === 0 && x.errors.length === 1
    && x.completions.length === 1 && x.completions[0][1] === false,
    'unqualified combination rejected: ' + label);
}
const stale = scenario('20|80.00|Temp|Valid','0','10',false);
check(stale.displays.length === 0 && stale.completions.length === 0,
  'outdated AJAX callback cannot override a subsequent quote');
const unavailable = scenario(null);
check(unavailable.errors.includes('AJAX_FAILED')
  && unavailable.completions.length === 1
  && unavailable.completions[0][1] === false,
  'failed WEB lookup blocks a new enrollment');

console.log('UC020dStackedBrowserAsync: ' + n
  + ' synthetic actual-JS PASS; no real network/DOM/checkout');
