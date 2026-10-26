#!/usr/bin/env node
'use strict';

// Read-only contract of the three-way GRUP reconciliation. No MySQL/Redsys.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const sources = {
  intent: fs.readFileSync(path.join(root, 'sif/src/Service/RedsysGroupPaymentIntentService.php'), 'utf8'),
  owner: fs.readFileSync(path.join(root, 'sif/src/Service/Uc130LegacyCheckoutOwnershipGuard.php'), 'utf8'),
  builder: fs.readFileSync(path.join(root, 'sif/scripts/build-pay-dev-overlay.cjs'), 'utf8'),
};

function check(intent, owner, builder) {
  const begin = intent.indexOf('public function create(\\PDO $sifDb, \\PDO $legacyDb, array $input)');
  const inner = intent.indexOf('private function createInternal(\\PDO $sifDb, \\PDO $legacyDb, array $input)');
  assert.ok(begin > -1 && inner > begin, 'Public GRUP wrapper and private creator must coexist');
  const entry = intent.slice(begin, inner);
  const fractionGuard = entry.indexOf('SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);');
  const ownerCall = entry.indexOf('Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(');
  assert.ok(fractionGuard > -1 && ownerCall > fractionGuard,
    'UC-088 fraction guard must run before UC-130 source ownership lock');
  assert.match(entry, /fn\s*\(\)\s*:\s*array\s*=>\s*\$this->createInternal\(\$sifDb,\s*\$legacyDb,\s*\$input\)/,
    'UC-130 wrapper must call original checkout creator, not a replacement');
  assert.ok(intent.includes('(new ConfirmedInvoicePaymentBalanceReader())'),
    'GRUP should use exact confirmed SIF balance rather than a float');
  assert.ok(intent.includes("preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $value)"),
    'GRUP requested amount must remain a canonical DECIMAL string');
  assert.ok(intent.includes('hash_equals($left, $right)'),
    'Pending order reuse must retain exact monetary string equality');
  assert.ok(owner.includes("if(getenv('PRISMA_UC130_ENABLED')!=='1') return $operation();"),
    'UC-130 ownership gate must preserve explicitly disabled legacy operation');
  assert.ok(owner.includes('SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID FOR SHARE'),
    'UC-130 ownership gate must hold enrollment read locks');
  assert.ok(owner.includes('SELECT RELEASE_LOCK(?)'),
    'UC-130 gate must release economic admission lock');
  assert.ok(builder.includes('privatePackReturnDependencies') &&
    builder.includes('!privatePackReturnDependencies.has(file)'),
    'main PAY builder must keep PACK return endpoints out of public WEB');
  assert.ok(builder.includes('function copySharedWebRuntime(file, destination)'),
    'main PAY builder must preserve private destination de-duplication');
}
function mustFail(label, mutate) {
  const variant = {...sources};
  mutate(variant);
  assert.throws(() => check(variant.intent, variant.owner, variant.builder), undefined, label);
}
check(sources.intent, sources.owner, sources.builder);
mustFail('Missing UC-088 fraction guard', s => {
  s.intent = s.intent.replace('SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);', '');
});
mustFail('Missing UC-130 ownership wrapper', s => {
  s.intent = s.intent.replace('Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(', 'MissingOwnerWrapper(');
});
mustFail('Lost exact SIF payment reader', s => {
  s.intent = s.intent.replace('(new ConfirmedInvoicePaymentBalanceReader())', '(new LegacyFloatBalanceReader())');
});
mustFail('Lost main private PACK copy protection', s => {
  s.builder = s.builder.replaceAll('privatePackReturnDependencies', 'legacyUnprotectedPrivatePackReturn');
});
console.log('5 PASS / 0 FAIL (UC-016 GRUP + UC-130 main merge boundaries, 4 negative controls; no DB)');
