'use strict';

/**
 * UC-087 regression-test-of-tests: each invariant has a synthetic mutation
 * must make the pure postmerge contract test fail on its intended assertion.
 * The harness runs locally with read-only source fixtures, not with DB/HTTP.
 *
 * Native Node execution is explicitly deferred with the other UC-087 runners.
 * When authorized, run:
 *   node sif/tests/run-uc087-postmerge-contract-selftest.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const script = fs.readFileSync(
  path.join(__dirname, 'run-uc087-postmerge-contract-static.cjs'), 'utf8'
);
const prefix = path.resolve(root) + path.sep;

function sourceFile(relative) {
  const absolute = path.resolve(root, relative);
  if (!absolute.startsWith(prefix)) {
    throw new Error('UC-087 fixture outside checkout');
  }
  return absolute;
}

/**
 * Native path resolution remains in Node; fs reads are interceptable so a
 * mutation never edits files on disk and cannot reach external resources.
 */
function execute(overrides = new Map()) {
  const readOnlyFs = {
    readFileSync(filename, encoding) {
      assert.equal(encoding, 'utf8');
      const absolute = path.resolve(filename);
      assert.ok(absolute.startsWith(prefix), 'UC-087 external read denied');
      return overrides.has(absolute)
        ? overrides.get(absolute)
        : fs.readFileSync(absolute, encoding);
    }
  };
  const requireFixture = (moduleName) => {
    if (moduleName === 'node:fs') return readOnlyFs;
    if (moduleName === 'node:path') return path;
    if (moduleName === 'node:assert/strict') return assert;
    throw new Error('UC-087 unexpected module: ' + moduleName);
  };
  vm.runInNewContext(script, {
    require: requireFixture,
    __dirname,
    console: { log() {} },
    process: { stdout: { write() {} } }
  }, { filename: 'run-uc087-postmerge-contract-static.cjs', timeout: 5000 });
}

function mutate(file, before, after) {
  const absolute = sourceFile(file);
  const original = fs.readFileSync(absolute, 'utf8');
  assert.ok(original.includes(before), 'UC-087 mutation target moved: ' + file);
  return new Map([[absolute, original.replace(before, after)]]);
}

let passed = 0;
execute();
passed++;
console.log('PASS UC-087 selftest: baseline source contract accepted');

const mutants = [
  {
    title: 'WEB/SIF pure classification parity',
    file: 'web/inc/uc087/FiscalRecipientIdentificationBoundary.php',
    before: '<?php',
    after: '<?php /* UC087 synthetic mutation: WEB copy differs */',
    error: 'WEB/SIF identification pure code stays byte-identical'
  },
  {
    title: 'fiscal validator canonical recipient protection',
    file: 'sif/src/Service/InvoicePayloadValidator.php',
    before: 'FiscalSnapshotFactory::assertCanonicalRecipientForDocument($payload)',
    after: 'FiscalSnapshotFactory::syntheticRemovedGuard($payload)',
    error: 'validator protects canonical identifier before readiness gate'
  },
  {
    title: 'registration guard before chain PDO',
    file: 'sif/src/Aeat/RegistrationSnapshot.php',
    before: 'FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration(',
    after: 'FiscalSnapshotFactory::syntheticRemovedGuard(',
    error: 'registration checks the frozen recipient before previous chain read'
  },
  {
    title: 'F2 120-char guard',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: "self::assertAeatRecipientNameLength($billing['name']);",
    after: '/* synthetic guard removed */',
    error: 'F2 postal exception retains AEAT name-length guard'
  },
  {
    title: 'WEB fiscal name max 120',
    file: 'web/inc/CourseBillingConfirmation.php',
    before: "'name' => [2, 120]",
    after: "'name' => [2, 150]",
    error: 'WEB and signed SIF agree on fiscal-recipient 120'
  },
  {
    title: 'payer name independent max 150',
    file: 'sif/src/Service/CourseBillingConfirmationPolicy.php',
    before: '$payerCharacters > 150',
    after: '$payerCharacters > 180',
    error: 'payer declared separately remains at 150 on both sides'
  },
  {
    title: 'IDOtro exact OFF guard',
    file: 'sif/src/Service/FiscalRecipientIdentificationBoundary.php',
    mirror: 'web/inc/uc087/FiscalRecipientIdentificationBoundary.php',
    before: "getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') !== '1'",
    after: "getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') !== '0'",
    error: 'IDOtro fiscal issuance gate stays fail-closed without exact flag 1'
  },
  {
    title: 'PDF compares frozen snapshot identity',
    file: 'sif/src/Service/VerifactuFiscalPdfRenderer.php',
    before: 'PDF recipient differs from immutable fiscal snapshot',
    after: 'PDF recipient synthetic mismatch',
    error: 'PDF refuses a different mutable recipient versus fiscal snapshot'
  },
  {
    title: 'WEB/SIF country catalogue parity',
    file: 'web/inc/uc087/AeatRecipientCountryCatalog.php',
    before: '<?php',
    after: '<?php /* UC087 synthetic country catalogue drift */',
    error: 'WEB/SIF country catalogue stays byte-identical'
  },
  {
    title: 'WEB/SIF exception contract parity',
    file: 'web/inc/uc087/SifException.php',
    before: '<?php',
    after: '<?php /* UC087 synthetic exception drift */',
    error: 'WEB/SIF exception contract stays byte-identical'
  },
  {
    title: 'invoice validation before transaction',
    file: 'sif/src/Service/InvoiceService.php',
    before: '$payload = $this->validator->validate($payload);',
    after: '$payload = $payload; /* UC087 synthetic skip validation */',
    error: 'ordinary issuer validates before transaction'
  },
  {
    title: 'factory prefreeze guard',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: 'self::assertCompleteRecipientBeforeRegistration($payload);',
    after: 'self::syntheticRemovedGuard($payload);',
    error: 'factory validates recipient before frozen invoice snapshot'
  },
  {
    title: 'AEAT mapper 120-char limit',
    file: 'sif/src/Aeat/FiscalMapper.php',
    before: "textLength($name, 120, 'billing name')",
    after: "textLength($name, 150, 'billing name')",
    error: 'AEAT map uses 120 Unicode code points for fiscal name'
  },
  {
    title: 'GRUP screen fiscal-name maxlength',
    file: 'web/pagina_confirmar_facturacio_grup.php',
    before: "$field === 'name' ? '120'",
    after: "$field === 'name' ? '150'",
    error: 'course, group and gift screens prevent an overlong fiscal name'
  },
  {
    title: 'XML invisible format-control rejection',
    file: 'sif/src/Service/FiscalTextXmlGuard.php',
    before: "preg_match('/\\p{Cf}/u', $value) !== 1",
    after: "preg_match('/\\p{Cf}/u', $value) === 1",
    error: 'XML 1.0 guard still excludes invisible format controls'
  },
  {
    title: 'COURSE installment validates payload before transaction',
    file: 'sif/src/Service/InvoiceService.php',
    before: "$payload = $this->validator->validate($payload);\n        $payment = $payload['payment'] ?? null;",
    after: "$payload = $payload; /* UC087 synthetic installment skip */\n        $payment = $payload['payment'] ?? null;",
    error: 'course installment validates before its fiscal transaction'
  },
  {
    title: 'shared settlement validates before fiscal sequence',
    file: 'sif/src/Service/InvoiceService.php',
    before: "$payload = $this->validator->validate($payload);\n                (new SharedInstallmentFiscalLinkPolicy())->validate($payload);",
    after: "$payload = $payload; /* UC087 synthetic shared skip */\n                (new SharedInstallmentFiscalLinkPolicy())->validate($payload);",
    error: 'shared settlement validates before fiscal sequence and graph'
  }
  ,
  {
    title: 'F2 XML validation remains ahead of AEAT name length',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: "if (!FiscalTextXmlGuard::hasMeaningfulXmlCharacters($billing['name'])) {",
    after: "if (false /* synthetic XML validation bypass */) {",
    error: 'F2 supplied name validates XML before 120-character length guard'
  }
  ,
  {
    title: 'F2 supplied-name guard cannot be disabled by false condition',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: "if (array_key_exists('name', $billing)) {",
    after: "if (false && array_key_exists('name', $billing)) {",
    error: 'F2 supplied name remains gated by executable XML and length checks'
  }
  ,
  {
    title: 'F2 malformed billing array rejection cannot be inverted',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: "&& !is_array($payload['billing'])) {",
    after: "&& is_array($payload['billing'])) {",
    error: 'F2 rejects non-array supplied billing before name access'
  }
  ,
  {
    title: 'commented ordinary issue guard cannot pass source check',
    file: 'sif/src/Service/InvoiceService.php',
    before: '        $payload = $this->validator->validate($payload);\n\n        if ($this->requiresBeforePaymentCoverage',
    after: '        // $payload = $this->validator->validate($payload);\n\n        if ($this->requiresBeforePaymentCoverage',
    error: 'ordinary issuer validates before transaction'
  },
  {
    title: 'commented F2 name guard cannot pass source check',
    file: 'sif/src/Aeat/FiscalSnapshotFactory.php',
    before: "                self::assertAeatRecipientNameLength($billing['name']);",
    after: "                /* self::assertAeatRecipientNameLength($billing['name']); */",
    error: 'F2 postal exception retains AEAT name-length guard'
  },
  {
    title: 'commented XML Cf guard cannot pass source check',
    file: 'sif/src/Service/FiscalTextXmlGuard.php',
    before: "preg_match('/\\p{Cf}/u', $value) !== 1",
    after: "/* preg_match('/\\p{Cf}/u', $value) !== 1 */",
    error: 'XML 1.0 guard still excludes invisible format controls'
  }
 ];

assert.equal(mutants.length, 23, 'UC-087 20 primary + 3 comment-bypass mutants required');
assert.equal(new Set(mutants.slice(0, 20).map(test => test.error)).size, 20,
  'UC-087 primary mutants must target distinct invariants');

for (const test of mutants) {
  const changed = mutate(test.file, test.before, test.after);
  // Preserve intended cross-channel parity in the gate mutant so the
  // IDOtro assertion, not an earlier pure-copy check, detects the defect.
  if (test.mirror) {
    for (const [file, contents] of mutate(test.mirror, test.before, test.after)) {
      changed.set(file, contents);
    }
  }
  assert.throws(
    () => execute(changed),
    (error) => error != null && typeof error.message === 'string'
      && error.message.includes(test.error),
    'UC-087 mutant escaped detection: ' + test.title
  );
  passed++;
  console.log('PASS UC-087 selftest: mutation caught: ' + test.title);
}

console.log('UC-087 postmerge contract selftest: ' + passed + '/24 PASS (baseline + 23 isolated mutants; no PHP/DB/HTTP).');
