'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const source = p => fs.readFileSync(path.join(root, p), 'utf8');
const page = source('pagina_efectuar_pagament_automatic.php');
const gateway = source('inc/CourseRedsysGatewayGuard.php');
const mail = source('MailSMTPComvive.php');
const registration = source('ajax/enviarInscripcio.php');
const webPreflight = source('scripts/preflight-course-dev.php');
const sifPreflight = fs.readFileSync(path.join(root, '..', 'sif/scripts/preflight-uc014-dev.php'), 'utf8');
const checks = [];
const check = (ok, why) => { assert.ok(ok, why); checks.push(why); };

check(gateway.includes('sis-t.redsys.es:25443/sis/realizarPago'), 'official Redsys sandbox test port');
check(gateway.includes('sis.redsys.es/sis/realizarPago'), 'real gateway is a separate exact endpoint');
check(gateway.includes("'development', 'test', 'preproduction' => $sandbox"), 'DEV/PRE/test sandbox only');
check(gateway.includes("'production' => $live"), 'production live only');
check(gateway.includes('hash_equals($allowed, $url)'), 'exact URL allowlisting, no ambiguous port/query');
check(page.indexOf('CourseRedsysGatewayGuard::assertTrusted(') >
    page.indexOf("$gatewayUrl = trim("), 'gateway validated from env');
check(page.indexOf('CourseRedsysGatewayGuard::assertTrusted(') <
    page.indexOf('JasomNovicePaymentGate::assertCanPrepare('), 'gateway validated before creating payment');
check(mail.includes("if (getenv('SIF_ENV') === 'development')"), 'DEV transport isolated');
check(mail.includes("if ($devMode === 'mock')") && mail.includes('return;'), 'DEV mock returns before mail transport');
check(mail.indexOf("if ($devMode === 'mock')") < mail.indexOf("$this->mailer->send()"), 'mock never reaches send()');
check(mail.includes("$this->mailer->Host = '127.0.0.1';") && mail.includes("$this->mailer->Port = 1025;"), 'sink loopback-only');
check(mail.includes("WEB_DEV_SMTP_MODE_MUST_BE_MOCK_OR_LOCAL_SINK"), 'unconfigured DEV SMTP fails closed');
check(mail.includes("DEV_SMTP_MOCK_NOT_SENT"), 'mock does not claim real delivery');
check(registration.indexOf("getenv('WEB_DEV_SMTP_MODE')") <
  registration.indexOf('$idPag = $connexio->reserveIdPag()'), 'SMTP isolation verified before IDPAG reservation');
check(registration.includes("$creditRequested !== '0'"), 'credit spending still forbidden');
check(webPreflight.includes("PHP_SAPI !== 'cli'"), 'WEB preflight cannot be invoked via HTTP');
check(webPreflight.includes("$dbName === 'web_dev'"), 'WEB preflight scoped to web_dev');
check(webPreflight.includes("GO_UPLOAD_CODE_DEV"), 'upload gate separate from enrollment gate');
check(webPreflight.includes("GO_NORMAL_ENROLLMENT_SMOKE_DEV"), 'real DB enrollment gate present');
check(webPreflight.includes("GO_PRODUCTION' => false"), 'WEB preflight cannot authorize production');
check(webPreflight.includes("GO_REAL_CREDIT_SPENDING' => false"), 'WEB preflight cannot authorize real credit');
check(sifPreflight.includes("PHP_SAPI !== 'cli'"), 'SIF preflight CLI-only');
check(sifPreflight.includes("dbname=sif_dev"), 'SIF preflight restricted to sif_dev');
check(sifPreflight.includes("dbname=web_dev"), 'SIF legacy bridge restricted to web_dev');
check(sifPreflight.includes("GO_PRODUCTION' => false"), 'SIF preflight cannot authorize production');
check(sifPreflight.includes("GO_REAL_CREDIT_SPENDING' => false"), 'SIF preflight cannot authorize credit');
console.log('UC-014 DEV deploy structural gates: ' + checks.length + ' PASS (no actual host DB/runtime)');
