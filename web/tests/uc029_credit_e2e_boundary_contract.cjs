'use strict';

/* Cheap source-level regression, not a substitute for PHP/MySQL/HTTP tests. */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const atomic = read('sif/src/Service/Uc029AtomicCourseCreditInvoiceCommand.php');
const invoice = read('sif/src/Service/InvoiceBeforePaymentCommandService.php');
const handoff = read('sif/src/Service/Uc029CourseCreditHandoff.php');
const endpoint = read('sif/public/api/credits/settle-new-course-invoice.php');
const recovery = read('sif/public/api/credits/reconcile-course-credit.php');
const worker = read('sif/scripts/process-uc029-credit-handoffs.php');
const registration = read('web/app/InscripcioCurs.php');
const guard = read('web/app/inc/CourseRegistrationPriceGuard.php');
const submit = read('web/public/ajax/enviarInscripcio.php');
const browser = read('web/app/inc/Uc029BrowserCreditSession.php');
const ticket = read('web/app/inc/Uc029BrowserCreditTicketStore.php');
const presenter = read('web/public/ajax/uc029BalanceStatus.php');
const appScript = read('web/public/pagina_inscripcions.php');
const verified = read('sif/src/Service/Uc029DevVerifiedCreditBalanceReader.php');
const migration = read('sif/database/migrations/2026_11_13_000118_uc029_course_credit_handoff.sql');

let pass = 0;
function check(condition, label) {
  assert.equal(Boolean(condition), true, label);
  pass += 1;
}
check(invoice.includes('?callable $afterFiscalAccepted = null'), 'optional fiscal callback');
check(invoice.includes('$afterFiscalAccepted($db, $invoice)'), 'fiscal callback executed');
check(atomic.includes('applyCreditByUuidInTransaction'), 'canonical SIF credit writer');
check(atomic.includes('Uc029CourseCreditHandoff::record($db'), 'outbox in same SIF transaction');
check(atomic.includes("'idpag' => $request['idpag']"), 'frozen IDPAG');
check(migration.includes('PRIMARY KEY (UUID_COMMAND)'), 'outbox command PK');
check(migration.includes('UNIQUE KEY uq_uc029_credit_payment'), 'compensation UUID unique');
check(handoff.includes('OrdinaryEnrollmentPaymentProjection())->sync'), 'postcommit WEB projection');
check(handoff.includes("STATUS='SYNCED'"), 'durable successful projection');
check(handoff.includes("STATUS='PENDING_WEB'"), 'recoverable projection status');
check(endpoint.includes('Uc029CourseCreditHandoff::project'), 'SIF endpoint postcommit');
check(endpoint.includes("'checkout_blocked'"), 'checkout stops on pending WEB');
check(recovery.includes('InternalApiAuthenticator'), 'recovery HMAC');
check(recovery.includes('Uc029CourseCreditHandoff::project'), 'recovery reuses projector');
check(!recovery.includes('applyCreditByUuidInTransaction'), 'recovery never debits again');
check(!worker.includes('issueInvoice('), 'worker never issues invoice');
check(worker.includes('PHP_SAPI'), 'worker CLI only');
check(guard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'), 'price guard not bypassed');
check(submit.includes("el pagament amb saldo encara no està disponible"), 'public POST still fails closed');
check(registration.includes('id=\'uc029_real_balance\''), 'DEV real balance section exists');
check(registration.includes('WEB_UC029_BROWSER_LOGIN_ENABLED'), 'browser flag required');
check(browser.includes("'secure'=>true") && browser.includes("'httponly'=>true"), 'host session cookie secure');
check(browser.includes('session_regenerate_id(true)'), 'session rotation');
check(ticket.includes('aes-256-gcm'), 'encrypted backend ticket');
check(ticket.includes('FOR UPDATE'), 'single-use ticket lock');
check(ticket.includes('CONSUMED_AT=CURRENT_TIMESTAMP'), 'ticket consumed');
check(presenter.includes('Uc029BrowserCreditSession::current'), 'balance requires verified WEB session');
check(verified.includes("if ($holder !== '00000000T')"), 'pilot only synthetic NIF');
check(appScript.includes('uc029-credit-balance.js'), 'UI script loaded');

console.log('UC029 WEB/SIF source contracts: ' + pass + '/' + pass + ' PASS');
