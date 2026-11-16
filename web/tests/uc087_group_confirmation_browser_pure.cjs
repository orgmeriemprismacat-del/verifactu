'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Exact consumer JS with memory-only DOM/fetch doubles; no native browser/HTTP.
module.exports = async function runGroupConfirmation(read, evaluate) {
  let checks = 0;
  const check = (ok, label) => { if (!ok) throw new Error(label); ++checks; };
  const js = read('web/js1619773569/mostrarConfirmacioInscripcioGrup.js');
  const page = read('web/pagina_confirmacio_inscripcio_grup.php');
  const ajax = read('web/ajax/mostrar_confirmacio_inscripcio_grup.php');
  const reader = read('web/inc/GroupEnrollmentConfirmation.php');
  const routes = read('sif/config/pay-web-routes.php');
  const router = read('sif/src/Http/PayWebRouter.php');
  const enrollmentPage = read('web/pagina_descompte_grup.php');
  const apache = read('web/.htaccess');
  check(!/innerHTML|localStorage|sessionStorage|document\.cookie/.test(js), 'consumer uses text and HttpOnly access only');
  check(!/PackConfirmationToken|PagamentGrupAutomatic|openssl_decrypt|keyEncriptar|GroupCheckoutToken|gp2/.test(reader + ajax + page), 'no alternate crypto, product, payment or credentials');
  check(reader.includes('WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2'), 'binary original bearer proof');
  check(reader.includes("FROM inscripcions WHERE IDPAG = ? ORDER BY ID"), 'all sibling products and states read');
  check(reader.includes('$members->fetch() !== null') && reader.includes('$stmt->fetch() !== null'), 'false EOF is not complete');
  check(['stmt', 'responsible', 'members'].every(name => reader.includes('$' + name + '->errno !== 0')), 'null EOF accompanied by errors cannot confirm');
  check(reader.includes('SELECT IDPAG FROM respGrups WHERE IDPAG = ? LIMIT 2') && reader.includes('(string) $responsible->num_rows !== \'1\''), 'exact single academic GRUP linkage');
  check(page.indexOf("header('Location:") < page.indexOf('<!doctype html>'), 'handoff terminates before assets');
  check(page.includes("header('Location: ' . $route . $token") && page.includes('data-group-confirmation-view'), 'gc2 POST redirects to path hash, browser receives only a scoped selector');
  check(page.includes('confirmacioInscripcio.min.css') && page.includes('/img/logo-prisma-light.png'), 'GRUP uses PrisMa confirmation styling and logo');
  check(page.includes('Aquest justificant no és una factura ni acredita'), 'academic acknowledgment makes no payment or invoice claim');
  check(page.includes("'secure' => true, 'httponly' => true, 'samesite' => 'Strict'") && !page.includes("'expires'"), 'private session cookie without business TTL');
  check(page.includes("$endpoint = '/ajax/mostrar_confirmacio_inscripcio_grup.php'") && ajax.includes("PayBrowserAccess::token('/ajax/mostrar_confirmacio_inscripcio_grup.php')"), 'same endpoint-specific cookie binding');
  check(routes.includes("'descompte-curs-grup/confirmacio' => 'pagina_confirmacio_inscripcio_grup.php'") && routes.includes("'descompte-amic/confirmacio' => 'pagina_confirmacio_descompte_grup.php'"), 'dedicated GRUP route; parked AMICS unchanged');
  check(router.includes("['packs/confirmacio', 'descompte-curs-grup/confirmacio']"), 'GRUP POST allowed by exact route');
  check(enrollmentPage.indexOf('prisma-pay.js?ver=2') < enrollmentPage.indexOf('mostrarDescompteGrup.min.js?ver='), 'enrollment loads same-environment PAY helper before ACK bundle');
  check(enrollmentPage.includes('uc118-gc2-hash-ui-20261116'), 'new GRUP browser validator has a cache-busting asset URL');
  check(apache.includes('^descompte-curs-grup/confirmacio/(.+) /pagina_confirmacio_inscripcio_grup.php') && apache.includes('^descompte-amic/confirmacio/(.+) /pagina_confirmacio_descompte_grup.php'), 'narrow legacy mapping without parked reactivation');
  check(ajax.indexOf('$connection->desconectarBD();') < ajax.indexOf("echo json_encode(['status' => 'confirmed'"), 'connection cleanup precedes successful JSON');
  async function observe(search, result, ok = true, fail = false, pageView = null) {
    const ids = ['group-confirmation-status', 'group-academic', 'group-course', 'group-year', 'group-edition', 'group-participants'];
    const nodes = Object.fromEntries(ids.map(id => [id, {textContent: '', hidden: id === 'group-academic'}]));
    for (const node of Object.values(nodes)) Object.defineProperty(node, 'innerHTML', {set() { throw new Error('unsafe HTML assignment'); }});
    const requests = [];
    evaluate(js, {
      document: {getElementById: id => nodes[id], body: {getAttribute: name => name === 'data-group-confirmation-view' ? pageView : null}}, window: {location: {search}}, URLSearchParams,
      fetch(url, options) {
        requests.push({url, options});
        return fail ? Promise.reject(new Error('offline')) : Promise.resolve({ok, json: () => Promise.resolve(result)});
      }
    });
    for (let turn = 0; turn < 8; ++turn) await Promise.resolve();
    return {nodes, requests};
  }
  const academic = {course: '<img src=x onerror=malicious()>', year: '2026', edition: '10', participants: 2};
  const valid = await observe('?view=0123456789abcdef', {status: 'confirmed', academic});
  check(valid.requests.length === 1 && valid.requests[0].url === '/ajax/mostrar_confirmacio_inscripcio_grup.php?view=0123456789abcdef', 'one same-origin read with public selector only');
  const modern = await observe('', {status: 'confirmed', academic}, true, false, 'fedcba9876543210');
  check(modern.requests.length === 1 && modern.requests[0].url === '/ajax/mostrar_confirmacio_inscripcio_grup.php?view=fedcba9876543210', 'gc2 path uses hidden selector rather than public query');
  check(modern.nodes['group-course'].textContent === academic.course && !modern.nodes['group-academic'].hidden, 'modern browser receipt renders safely');
  check(valid.requests[0].options.credentials === 'same-origin' && valid.requests[0].options.referrerPolicy === 'no-referrer', 'private fetch options');
  check(valid.nodes['group-course'].textContent === academic.course && !valid.nodes['group-academic'].hidden, 'academic value remains inert text');
  check(valid.nodes['group-confirmation-status'].textContent.includes('acadèmica'), 'acknowledgment claims enrollment only');
  for (const search of ['', '?view=bad', '?view=0123456789abcdeF', '?view=' + 'a'.repeat(17)]) {
    const state = await observe(search, {status: 'confirmed', academic});
    check(state.requests.length === 0 && state.nodes['group-academic'].hidden && state.nodes['group-confirmation-status'].textContent.includes('Secretaria'), 'invalid selector fails locally');
  }
  for (const result of [null, {}, {status: 'unavailable'}, {status: 'unavailable', academic}, {status: 'confirmed', academic: {...academic, participants: 0}}, {status: 'confirmed', academic: {...academic, participants: '2'}}, {status: 'confirmed', academic: {...academic, year: '26'}}]) {
    const state = await observe('?view=0123456789abcdef', result);
    check(state.nodes['group-academic'].hidden && state.nodes['group-confirmation-status'].textContent.includes('Secretaria'), 'invalid read is not enrollment success');
  }
  for (const args of [[false, false], [true, true]]) {
    const state = await observe('?view=0123456789abcdef', {status: 'confirmed', academic}, ...args);
    check(state.nodes['group-academic'].hidden && state.nodes['group-confirmation-status'].textContent.includes('Secretaria'), 'HTTP/network failure remains unavailable');
  }
  return {checks, passed: true, execution: 'exact JS and source contracts in isolated memory; PHP/DB/HTTP not run'};
};
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
  const root = path.resolve(__dirname, '../..');
  module.exports(file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8'), (code, context) => vm.runInNewContext(code, context))
    .then(result => console.log(JSON.stringify(result))).catch(error => { console.error(error); process.exitCode = 1; });
}
