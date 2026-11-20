'use strict';
/*
 * Contractes estàtics de Consulta alumne DEV.
 * Sense dades privades, autenticació real, MySQL, PHP HTTP ni navegador.
 * Executar: node intranet/tests/consulta-alumne-dev-seguretat.test.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const source = {
  page: read('app/pages/alumnes-mostrar-alumne.php'),
  boundary: read('app/IntranetStudentConsultationAccess.php'),
  endpoint: read('app/ajax/alumnes/consulta.php'),
  gateway: read('public/ajax/alumnes/consulta.php'),
  client: read('public/js/alumnes-mostrar-alumne.js'),
};
let count = 0;
function check(value, why) {
  assert.ok(value, why);
  count++;
}
check(source.gateway.includes('IntranetPublicBoundary::enforce(__FILE__)'), 'Gateway validates host/path/DocumentRoot');
check(source.gateway.includes("'/app/ajax/alumnes/consulta.php'"), 'Gateway is fixed');
check(source.page.includes('csrf-token-alumne-consulta'), 'Page supplies scoped CSRF');
check(source.page.includes('IntranetMutationCsrf::token('), 'Server issues scoped CSRF');
check(source.page.includes('src="/js/alumnes-mostrar-alumne.js?ver=2.2-dev-consulta-20261120"'), 'Page uses new JS');
check(!source.page.includes("getenv('SIF_COURSE_CHANGE_UI_ENABLED')"), 'Page does not attach course-change JS');
check(!source.page.includes("getenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED')"), 'Page does not attach cancellation JS');
check(source.boundary.includes("SIF_ENV") && source.boundary.includes("'development'"), 'Backend limited to DEV');
check(source.boundary.includes('assertCanView($user, self::ROUTE)'), 'RBAC read validated');
check(source.boundary.includes("assertUsernameRoute($actor, self::ROUTE, 'WRITE')"), 'Normalized WRITE checked');
check(source.boundary.includes("'SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2'"), 'Legacy WRITE checked');
check(source.boundary.includes("IntranetMutationCsrf::assertValid(self::CSRF_SCOPE"), 'POST requires token');
check(source.boundary.includes("'canvi-curs'") && source.boundary.includes("'donar-baixa'"), 'Lifecycle controls removed server-side');
check(source.boundary.includes('DOMDocument') && source.boundary.includes('sanitizeNode('), 'Source HTML sanitized');
check(source.endpoint.includes("'page', 'search', 'list', 'student', 'enrollment', 'notes'"), 'Bounded GET actions');
check(source.endpoint.includes("'contact', 'add_note', 'hide_note'"), 'Bounded POST actions');
check(source.endpoint.includes("($method === 'GET' && !in_array($action, $getActions, true))"), 'GET/POST separation');
check(source.endpoint.includes("($method === 'POST' && !in_array($action, $postActions, true))"), 'POST/GET separation');
check(source.endpoint.includes('searUserByParam($sqlKey, $value)'), 'Original search predicates reused');
check(source.endpoint.includes('mostrarTaulaUsuaris_Alumnes'), 'Original student chooser reused');
check(source.endpoint.includes('mostrarInformacioUsuari_Alumnes'), 'Original student view reused');
check(source.endpoint.includes('modalConsultaInformacio_resultatCerca'), 'Original enrollment modal reused');
check(source.endpoint.includes('mostrarObservacionsGenerals_resultatCerca'), 'Original observations reused');
check(source.endpoint.includes("'El canvi de document requereix una validació separada'"), 'DNI mutation denied');
check(!/guardarDadesPagament_|guardarEnviarDadesPagament_|confirmacioBaixa|registrarPagament|registerPayment\s*\(/.test(source.endpoint), 'No fiscal or lifecycle writer in adapter');
check(!/guardarDadesPagament_|guardarEnviarDadesPagament_|confirmacioBaixa|registrarPagament|registerPayment\s*\(/.test(source.client), 'Client never calls legacy fiscal writer');
check(!/\.on\(['"]click['"],\s*['"][^'"]*(?:canvi-curs|donar-baixa)/.test(source.client), 'Client never handles lifecycle actions');
check(source.client.includes('csrf-token-alumne-consulta') && source.client.includes("'X-CSRF-Token': csrf"), 'Client mutation token');
check(source.client.includes('$(document).trigger(\'prisma:alumne:loaded\''), 'Existing student-loaded integration hook retained');
check(source.client.includes('/alumnes/factura/'), 'Invoice links remain in SIF consultation route');
new Function(source.client); // syntax only; does not run the code
console.log('Consulta alumne DEV static contract: ' + count + ' PASS / 0 FAIL (sense HTTP/BD/Comvive)');
