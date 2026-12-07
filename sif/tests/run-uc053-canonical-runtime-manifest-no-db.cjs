'use strict';

// Pure module checks plus the existing builder's manifest expression only.
// No package is built; no PHP, configuration secrets, database or network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createRequire} = require('node:module');
const addition = require('../config/uc053-runtime-manifest.cjs');
const uc091 = require('../config/uc091-runtime-manifest.cjs');
const baseManifest = require('../config/pay-domain-deployment.json');

let pass = 0;
let fail = 0;
function check(name, test) {
  try { test(); pass++; process.stdout.write(`PASS ${name}\n`); }
  catch (error) { fail++; process.stdout.write(`FAIL ${name}: ${error.message}\n`); }
}

const base = Object.freeze({
  kind:'reviewed-base',
  sifFiles:Object.freeze(['src/OwnerFeature.php', 'scripts/sync-web-invoice-relations.php']),
  webFiles:Object.freeze(['inc/OwnerFeature.php']),
  webRuntimeFiles:Object.freeze(['inc/OwnerRuntime.php']),
  ownerMetadata:Object.freeze({revision:17}),
});
const before = JSON.stringify(base);
const extended = addition.extend(base);
check('frozen caller manifest is unchanged', () => assert.equal(JSON.stringify(base), before));
check('base SIF order and membership are preserved', () =>
  assert.deepEqual(extended.sifFiles.slice(0, base.sifFiles.length), base.sifFiles));
check('WEB lists and unrelated owner metadata are preserved', () => {
  for (const field of ['kind','webFiles','webRuntimeFiles','ownerMetadata']) assert.equal(extended[field], base[field]);
});
check('new arrays do not alias caller SIF inventory', () => {
  assert.notEqual(extended, base); assert.notEqual(extended.sifFiles, base.sifFiles);
});
check('overlapping worker entry appears exactly once', () =>
  assert.equal(extended.sifFiles.filter(file => file === 'scripts/sync-web-invoice-relations.php').length, 1));
check('composition is idempotent', () => assert.deepEqual(addition.extend(extended), extended));
check('published addition list is immutable and unique', () => {
  assert.ok(Object.isFrozen(addition)); assert.ok(Object.isFrozen(addition.sifFiles));
  assert.equal(new Set(addition.sifFiles).size, addition.sifFiles.length);
});

for (const [name, value] of [
  ['null',null], ['array',[]], ['missing inventory',{}], ['non-list',{sifFiles:'file.php'}],
  ['duplicate',{sifFiles:['same.php','same.php']}], ['empty path',{sifFiles:['']}],
  ['non-string',{sifFiles:[12]}], ['absolute path',{sifFiles:['/private.php']}],
  ['traversal',{sifFiles:['src/../private.php']}], ['backslash',{sifFiles:['src\\private.php']}],
]) check(`invalid base ${name} is rejected`, () => assert.throws(() => addition.extend(value)));

check('only the three intended UC053 panel files are public', () => assert.deepEqual(
  addition.sifFiles.filter(file => file.startsWith('public/')).sort(),
  ['public/sif/divergencies/actions.php','public/sif/divergencies/app.js','public/sif/divergencies/index.php']
));
check('review and relation workers remain outside the document root', () => {
  for (const file of ['scripts/review-legacy-divergence.php','scripts/sync-web-invoice-relations.php']) {
    assert.ok(addition.sifFiles.includes(file)); assert.ok(!file.startsWith('public/'));
  }
});
check('runtime list excludes tests, legacy trees, database files and secrets', () => {
  for (const file of addition.sifFiles) {
    assert.match(file, /^(config|src|scripts|public\/sif\/divergencies)\//);
    assert.doesNotMatch(file, /(?:^|\/)(?:tests|original|codi-drive|private|secrets)(?:\/|$)|\.sql$|\.ini$|\.env$|\.pem$|\.key$/i);
  }
});

const builderPath = path.resolve(__dirname, '../scripts/build-pay-dev-overlay.cjs');
const builder = fs.readFileSync(builderPath, 'utf8');
const manifestStatement = builder.match(/^const manifest = [\s\S]*?;/m);
check('existing builder exposes its real manifest composition statement', () => assert.ok(manifestStatement));
if (manifestStatement) {
  // Evaluate just this real statement with ordinary local module resolution;
  // the rest of the builder (copying and strict release checks) is not run.
  const composed = new Function('require', `${manifestStatement[0]}\nreturn manifest;`)(createRequire(builderPath));
  check('builder composition includes every UC053 runtime addition', () => {
    for (const file of addition.sifFiles) assert.ok(composed.sifFiles.includes(file), file);
  });
  check('builder composition preserves UC091 and all base SIF files', () => {
    for (const file of [...baseManifest.sifFiles, ...uc091.sifFiles]) assert.ok(composed.sifFiles.includes(file), file);
    assert.equal(new Set(composed.sifFiles).size, composed.sifFiles.length);
  });
  check('builder composition preserves base WEB inventories', () => {
    assert.deepEqual(composed.webFiles, baseManifest.webFiles);
    assert.deepEqual(composed.webRuntimeFiles, baseManifest.webRuntimeFiles);
  });
  check('existing detail-reader and canonical workflow dependencies remain declared', () => {
    for (const file of ['src/Domain/DecimalAmount.php','src/Domain/PaymentStatusCalculator.php',
      'src/Service/ConfirmedInvoicePaymentBalanceReader.php','src/Exception/SifException.php',
      'src/Service/LegacyReconciliationComparisonService.php','src/Service/LegacyReconciliationWorkflow.php']) {
      assert.ok(composed.sifFiles.includes(file), file);
    }
  });
}
process.stdout.write(JSON.stringify({pass,fail,scope:'pure UC053 module and real builder manifest expression; no package or environment'})+'\n');
process.exitCode = fail === 0 ? 0 : 1;
