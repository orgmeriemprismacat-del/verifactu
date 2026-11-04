'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const read = rel => fs.readFileSync(sourcePath(path.join(root, rel)), 'utf8');

const preview = read('ajax/calcularPreu.php');
const api = read('inc/CourseRegistrationPriceGuard.php');
const carnetAdapter = read('inc/buscarAlumneCarnetJove.php');
const enrollment = read('ajax/enviarInscripcio.php');
const js = read('js1619773569/mostrarInscripcions.min.js');

let checks = 0;
function check(ok, why) { assert.ok(ok, why); checks++; }

const carnet = preview.indexOf('else if ($checkCarnet==1 && $descomptes[$pos][0]==2)');
const ap = preview.indexOf('else if ($descomptes[$pos][0]==1)', carnet);
check(carnet >= 0 && ap > carnet, 'Carnet Jove must precede AP fallback');
const denied = preview.slice(preview.indexOf('if ($carnetJove)', carnet), ap);
check(denied.includes('$pos++;'), 'definitive denial must continue searching');
check(!/else\s*\{[^}]*\$trobat\s*=\s*true/.test(denied),
  'denial must not mark ordinary price as successfully selected');
check(preview.includes("throw new RuntimeException('CARNET_JOVE_NOT_VERIFIED', 503)"),
  'disabled external proof is not a definitive denial');
check(preview.includes('http_response_code(503)'),
  'unavailable proof must return an HTTP failure');
check(preview.includes('include("../inc/buscarAlumnePrisMa.php")'),
  'reuse established AP history check');
check(api.includes('allowsPrismaStudentFallback('),
  'server must use explicit definitive-denial allowlist');
check(api.includes("self::assertEntitlement($db, 1, $courseCode, $document, $posted)"),
  'server must verify AP from source data');
check(api.includes('COURSE_DISCOUNT_CHANGED_RECONFIRM'),
  'changed discount type requires confirmation even for same amount');
check(api.includes('($type === 1 && ($netCents <= 0 || $netCents >= $baseCents))'),
  'AP tariff must remain positive and strictly below base');
check(api.includes('COURSE_PRICE_CHANGED_RECONFIRM'),
  'changed total requires confirmation');
check(api.includes('COURSE_CARNET_JOVE_NOT_VERIFIED'),
  'server must distinguish unverified Carnet Jove');
check(api.includes('COURSE_CARNET_JOVE_RESPONSE_INVALID') &&
      carnetAdapter.includes('CARNET_JOVE_RESPONSE_INVALID'),
  'unknown SOAP response cannot be treated as definitive denial');
check(carnetAdapter.includes("[true, false, 'true', 'false']") &&
      api.includes("[true, false, 'true', 'false']"),
  'both provider consumers need a strict boolean response contract');
check(enrollment.indexOf('CourseRegistrationPriceGuard::validate(')
    < enrollment.indexOf('$idPag = $connexio->reserveIdPag();'),
  'server must guard before IDPAG and insertion');
const fail = js.slice(js.indexOf('searchPrice.fail('), js.indexOf('searchPrice.fail(') + 370);
check(fail.includes('finalitzarCalculPreuUC020(uc020RequestVersion, false)'),
  'AJAX failure may not leave price calculation marked valid');
check(js.includes('vectorTipusMsgPreu.length < 4') &&
  js.includes('finalitzarCalculPreuUC020(uc020RequestVersion, false)'),
  'malformed HTTP 200 price result must not authorize checkout');
check(js.includes("$('#carnetjove').prop('checked', false)"),
  'AP fallback clears obsolete selected Carnet Jove checkbox');

// The 020c/020d preview already drops definitively invalid promotion
// candidates into the ordinary price resolver, which must still check AP.
// #957/#953 own promotion preview hardening; do not duplicate their implementation.
const meetingBlock = js.slice(js.indexOf('if ( promocionsTrobades.length > 0 )'),
  js.indexOf('function validacionsCodiPromocional'));
const privateBlock = js.slice(js.indexOf('function validacionsCodiPromocional'),
  js.indexOf('function aplicarPreuCodiPromocions'));
check(meetingBlock.includes('if ( !trobat )') &&
  meetingBlock.includes('calcularPreuSenseCodiPromo( 2, uc020RequestVersion )'),
  'unknown meeting code reruns AP-aware price selection');
check(privateBlock.includes('if ( !promoValida )') &&
  privateBlock.includes('calcularPreuSenseCodiPromo( 2, uc020RequestVersion )'),
  'invalid personal promotion reruns AP-aware price selection');

console.log('UC-020 AP fallback wiring: ' + checks +
  ' static checks PASS (not PHP/MySQL/HTTP/E2E)');
