'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-128: executable static contract for the PAY fiscal-confirmation
// templates. No database, browser, payment, or protected credentials required.
// The ES province guard is owned by UC-128 PR #945 (shared PAY/SIF validators).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const pages = [
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_confirmar_facturacio_grup.php',
  'pagina_confirmar_facturacio_pack.php',
  'pagina_confirmar_facturacio_regal.php',
];

let passed = 0;
for (const file of pages) {
  const source = fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
  const diagnostic = (detail) => `${file}: ${detail}`;

  assert.ok(
    source.includes("Content-Security-Policy: default-src 'none'"),
    diagnostic('expected restrictive CSP'),
  );
  const isCourse = file === 'pagina_confirmar_facturacio_automatic.php';
  // CURS already loads the reviewed single PAY-local shell. Other legacy
  // templates must still reject script tags and all inline event handlers.
  if (isCourse) {
    assert.match(source, /script-src 'self'/, diagnostic('course script boundary'));
    assert.equal((source.match(/<script\b/g) || []).length, 1,
      diagnostic('course checkout must have exactly one PAY-local script'));
    assert.match(source,
      /<script defer src="\/js1619773569\/pay-billing-confirmation-shell\.js\?ver=[^"]+"><\/script>/);
    assert.doesNotMatch(source, /\bon(?:input|change|load|submit)\s*=/i,
      diagnostic('course may not execute inline handlers'));
  } else {
    assert.doesNotMatch(source, /<script\b|\bon(?:input|change|load|submit)\s*=/i,
      diagnostic('script/inline handler would be blocked by CSP'));
  }
  assert.ok(
    isCourse ? source.includes('for="bill-province"')
      : source.includes('Província (obligatòria si país ES)'),
    diagnostic('Spanish province field must be clearly explained'),
  );
  assert.ok(
    (source.includes('billing_country') && source.includes('billing_province')) ||
      (source.includes('name="billing_<?=') &&
        /'country'\s*=>/.test(source) && /'province'\s*=>/.test(source)),
    diagnostic('country/province fields must both be editable (literal or PHP loop)'),
  );
  assert.ok(
    source.includes('billing_csrf') && source.includes('nonce'),
    diagnostic('existing confirmation CSRF/nonce boundary must be preserved'),
  );
  assert.ok(
    source.includes('CourseBillingConfirmation.php'),
    diagnostic('must use existing confirmed billing policy, not local fiscal writer'),
  );
  assert.ok(
    source.includes('method="post"'),
    diagnostic('confirmation step must remain a POST'),
  );
  const confirmStart = source.indexOf(
    isCourse ? '<?php if ($reviewScreen): ?>' : '<?php if ($confirmed): ?>');
  const paymentFormStart = source.indexOf('<form', confirmStart);
  assert.ok(
    confirmStart >= 0 && paymentFormStart > confirmStart &&
      (isCourse || source.slice(confirmStart, paymentFormStart).includes('Província / regió:')) &&
      source.slice(confirmStart, paymentFormStart).includes("billing['province']"),
    diagnostic('fiscal province must be visible in the confirmed summary before payment'),
  );
  passed++;
}

// Opaque token/ID shapes remain denied before HMAC and DB. A malformed
// confirmation ACTION, however, must reach the authenticated revocation
// boundary instead of returning early and preserving the old payment nonce.
const packSource = fs.readFileSync(sourcePath(path.join(root, 'pagina_confirmar_facturacio_pack.php')), 'utf8');
const tokenTypeCheck = packSource.indexOf('!is_string($token) || !is_string($idpag)');
const tokenVerify = packSource.indexOf('PackCheckoutToken::verify($token)');
const firstDb = packSource.indexOf('new ConnexioBBDDSTMT()');
assert.ok(tokenTypeCheck > 0 && tokenVerify > tokenTypeCheck && firstDb > tokenVerify,
  'PACK array-valued token/idPag rejected before HMAC and database');
assert.ok(packSource.includes("array_key_exists('billing_csrf', $_POST)") &&
  packSource.includes("array_key_exists('confirmar_facturacio_pack', $_POST)") &&
  packSource.includes("$confirmationActionValid = $phase === '1';"),
  'PACK challenge or action identifies correction; only exact scalar 1 authorizes consent');
assert.doesNotMatch(packSource, /\(\$phase !== null && \$phase !== '1'\)/,
  'PACK malformed action must not bypass the authenticated revocation');
const recovery = packSource.indexOf('CourseBillingConfirmation::validationMessage($error)');
const typedRecovery = packSource.indexOf('$billingInputRecoverable', recovery);
assert.ok(recovery > 0 && typedRecovery > recovery &&
  packSource.indexOf('$confirmationActionValid', recovery) > recovery,
  'PACK correctable 422 cannot reflect an array as visible payer text');

const groupSource = fs.readFileSync(sourcePath(path.join(root, 'pagina_confirmar_facturacio_grup.php')), 'utf8');
assert.ok(groupSource.includes("array_key_exists('billing_csrf', $_POST)") &&
  groupSource.includes("array_key_exists('confirmar_facturacio_grup', $_POST)") &&
  groupSource.includes("$confirmationAttempt ? '1' : null"),
  'GRUP challenge or malformed action retains the strict PAY correction-origin policy');
assert.ok(groupSource.indexOf('$billingInputRecoverable',
  groupSource.indexOf('CourseBillingConfirmation::validationMessage($error)')) > 0,
  'GRUP editable recovery requires all submitted fiscal/payer fields to be strings');

// UC088's shared page reuses both product entry points but has its own
// confirmed request and replay contract. This is source evidence, not a
// rendered page, CSP browser result or executed PHP session regression.
const recipientSource = fs.readFileSync(sourcePath(path.join(root, 'pagina_confirmar_facturacio_receptor.php')), 'utf8');
assert.ok(recipientSource.includes("Content-Security-Policy: default-src 'none'"));
// Unlike the older standalone page, UC-088 now loads the same PAY-local
// read-only PrisMa shell as COURSE. It must never admit inline scripts or
// event handlers, third-party scripts, or a foreign form destination.
assert.match(recipientSource, /script-src 'self'/);
assert.match(recipientSource, /connect-src 'self'/);
assert.match(recipientSource, /form-action 'self'/);
assert.equal((recipientSource.match(/<script\b/g) || []).length, 1);
assert.match(recipientSource,
  /<script defer src="\/js1619773569\/pay-billing-confirmation-shell\.js\?ver=[^"]+"><\/script>/);
assert.doesNotMatch(recipientSource, /\bon(?:input|change|load|submit)\s*=/i);
assert.ok(recipientSource.includes('Província (obligatòria si el país és ES)') &&
  recipientSource.includes('name="billing_country"') &&
  recipientSource.includes('name="billing_province"') &&
  recipientSource.includes('name="recipient_billing_nonce"'));
assert.ok(recipientSource.includes('method="post"') &&
  recipientSource.includes("PrismaPayUrls::url('/pagamentReceptor/')"));
assert.ok(recipientSource.includes("array_key_exists('billing_csrf', $_POST)") &&
  recipientSource.includes("array_key_exists('recipient_confirm', $_POST)") &&
  recipientSource.includes('RecipientScopedBillingConfirmation::resumeForConfirmation('),
  'shared correction authenticates the challenge before resuming frozen consent');
const recipientConfirmed = recipientSource.indexOf('<?php if ($confirmed): ?>');
const recipientPayment = recipientSource.indexOf('<form', recipientConfirmed);
assert.ok(recipientConfirmed >= 0 && recipientPayment > recipientConfirmed &&
  recipientSource.slice(recipientConfirmed, recipientPayment).includes("billing['province']"),
  'shared fiscal province is visible before the payment form');
passed++;

assert.equal(passed, 5);
console.log(`UC128 PAY confirmation pages (static CSP/fields/POST): ${passed}/5 PASS`);
