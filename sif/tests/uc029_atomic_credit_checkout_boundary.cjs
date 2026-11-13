'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const endpoint = read('public/api/credits/settle-new-course-invoice.php');
const service = read('src/Service/Uc029AtomicCourseCreditInvoiceCommand.php');
const command = read('src/Service/InvoiceBeforePaymentCommandService.php');
const issuer = read('src/Service/InvoiceBeforePaymentService.php');
const invoice = read('src/Service/InvoiceService.php');
const credit = read('src/Service/CreditBalanceService.php');
const web = fs.readFileSync(path.join(root, '..', 'web/public/ajax/enviarInscripcio.php'), 'utf8');
const guard = read('public/api/factures/before-payment.php');

assert.match(endpoint, /SIF_UC029_REAL_CREDIT_DEV_ENABLED/);
assert.match(endpoint, /SIF_UC069_DEV_HTTP_RELEASE_ENABLED/);
assert.match(endpoint, /InternalApiAuthenticator/);
assert.match(endpoint, /InternalInvoiceBeforePaymentScopeResolver/);
assert.match(endpoint, /SIF_UC029_REAL_CREDIT_WRITE_ROLES/);
assert.match(endpoint, /Uc069DevHttpGate::permits/);
assert.match(endpoint, /SELECT DATABASE\(\)/);
assert.match(endpoint, /assertRawJsonSelectionArray/);
assert.match(endpoint, /InvoiceBeforePaymentHttpInputValidator::normalize/);
assert.match(endpoint, /confirmAndApply/);
assert.doesNotMatch(endpoint, /session_start\(|WEB_CREDIT_BALANCE_MODE|dev_credit_simulation_consume|SIMULATION_ONLY/);

assert.match(service, /applyCreditByUuidInTransaction/);
assert.match(service, /COMPENSATION/);
assert.match(service, /count\(\$origins\) !== 1/);
assert.match(service, /EMESA_ABANS_COBRAMENT/);
assert.match(service, /idempotency_reused/);
assert.match(service, /Previously issued course invoice has no corresponding credit operation/);
assert.match(service, /SELECT DATABASE\(\)/);
assert.match(service, /redsys_intent_created' => false/);
assert.match(service, /web_projection_status' => 'PENDING_POSTCOMMIT'/);
assert.match(command, /\$recorder->record\(\$db, \$confirmation, \$invoice\)/);
assert.match(command, /\$afterFiscalAccepted\(\$db, \$invoice\)/);
assert.ok(command.indexOf('$recorder->record($db, $confirmation, $invoice)') <
    command.indexOf('$afterFiscalAccepted($db, $invoice)'), 'fiscal acceptance precedes credit application');
assert.match(issuer, /InvoiceBeforePaymentFiscalConsentGate::assertCanIssue/);
assert.match(invoice, /runBeforeCommit\(\$beforeCommit, \$db, \$result\)/);
assert.match(credit, /consumeCredit\(/);

assert.match(web, /el pagament amb saldo encara no està disponible/);
assert.match(guard, /UC069_SIF_HTTP_RELEASE_PENDING/);
console.log('UC029 real SIF atomic credit boundary: PASS (static contract; no PHP/MySQL/HTTP E2E)');
