'use strict';
// Source-only regression contract. No database, SMTP, payment or network calls.
// Run: node web/tests/uc1764_otp_request_ui_contract_no_db.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
let pass = 0;
const check = (test, note) => { assert.ok(test, note); ++pass; };

const course = read('web/app/PagamentCursAutomatic.php');
check(course.includes('prisma-pay-otp-request') && course.includes("Sol·licita codi d\\'accés"),
  'OTP request button is present in source');
check(course.includes("data-otp-locked='1'") && course.includes("aria-disabled='true'"),
  'payment anchor is disabled before JS initializes');
check(course.includes("if (!$otpEnabled)") && course.includes('dniInscrit'),
  'academic identifiers remain hidden from the OTP variant');
check(course.includes('getTemplate_Web_Pagaments_PagamentAmbTargeta')
  && course.includes('INPUT_FRACC'),
  'the existing fractional amount control is retained');

for (const item of [
  ['pagamentInscripcio.min.css', 'pagina_pagament_automatic.php',
   'mostrarPagamentAutomatic.min.js'],
  ['confirmacioInscripcio.min.css', 'pagina_confirmacio_inscripcio_automatic.php',
   'mostrarConfirmacioInscripcioAutomatic.min.js'],
]) {
  const [cssName, pageName, jsName] = item;
  const css = read('web/public/css1619773569/' + cssName);
  const page = read('web/public/' + pageName);
  const js = read('web/public/js1619773569/' + jsName);
  check(css.includes('.prisma-pay-otp-request') && css.includes('background:#fff')
    && css.includes('justify-content:center'), 'white centered secondary OTP control: ' + cssName);
  check(css.includes("#form_enviar_dades[data-otp-locked='1']")
    && css.includes('pointer-events:none'), 'locked payment CTA style: ' + cssName);
  check(page.includes('uc1764-otp-503-ui-20261114'),
    'style and JS cache revision: ' + pageName);
  check(js.includes("'aria-disabled': 'true'") && js.includes('unlockPayment();')
    && js.includes("if ($('#prisma-pay-otp-verified').val() !== '1')"),
    'UI and actual user action are locked until verified: ' + jsName);
  check(js.includes('X-Prisma-Payment-Access-Trace')
    && js.includes('Referència tècnica: '), 'safe support reference shown on AJAX failure');
  const requestStart = js.indexOf(".on('click.uc1764Otp', '#prisma-pay-request-code'");
  const verifyStart = js.indexOf("verifyButton.on('click'", requestStart);
  check(requestStart > 0 && verifyStart > requestStart,
    'delegated OTP click on dynamically loaded AJAX fragment: ' + jsName);
  const requestHandler = js.slice(requestStart, verifyStart);
  check(requestHandler.includes('event.preventDefault();')
    && requestHandler.includes('sendingCode = true;')
    && requestHandler.includes("postOtp('/sollicitarCodiPagament/'")
    && !requestHandler.includes('validarImport('),
    'OTP is requested without requiring amount validation: ' + jsName);
  check(requestHandler.includes('otpToken.trim()')
    && requestHandler.includes('suport.informatic@prisma.cat'),
    'visible user feedback when token is missing: ' + jsName);
  check(page.includes('uc1764-request-click-20261116'),
    'script cache revision loaded after deployment: ' + pageName);
  new vm.Script(js, {filename:jsName});
  check(read('sif/private/checkout-release/js1619773569/' + jsName) === js
    && read('sif/private/checkout-release/' + pageName) === page,
    'PAY private JS and page mirrors match WEB: ' + jsName);
}

check(read('sif/private/checkout-release/PagamentCursAutomatic.php') === course,
  'canonical CURS renderer matches PAY mirror');
const service = read('sif/src/Service/PaymentAccessOtpService.php');
const schemaCheck = service.indexOf('SELECT SMTP_DESTINATION_EMAIL FROM payment_access_challenge LIMIT 0');
const profileCheck = service.indexOf('CoursePaymentLegacySmtpProfile())->resolve');
const insert = service.indexOf('INSERT INTO payment_access_challenge');
check(schemaCheck !== -1 && profileCheck > schemaCheck && insert > profileCheck,
  'OTP schema, profile and QA transport preflight before challenge insert');
check(service.includes('SMTP_SEND') && service.includes('SMTP_EVIDENCE')
  && service.includes('diagnosticStage()'), 'fixed private diagnostic stages');
const router = read('sif/public/pay-web.php');
check(router.includes('UC1764_OTP_FAILED trace=') && router.includes("'ACCESS_UNAVAILABLE'")
  && router.includes('X-Prisma-Payment-Access-Trace'), 'non-PII support trace');
check(!router.includes("error_log($error->getMessage())")
  && !router.includes("echo $error->getMessage()"), 'no PHP error details in public/logging');
console.log('UC1764 OTP UI and server diagnostic contract: ' + pass + ' PASS / 0 FAIL (no DB)');
