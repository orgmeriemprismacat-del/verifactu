'use strict';
// UC090 sources are included in the CODE bundle, but never executed by packaging.
// Exercises committed Git blobs and manifest coverage. No PHP/DB/HTTP/FTP.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname,'../..');
const manifest = require('../config/uc053-runtime-manifest.cjs').extend(
  require('../config/uc091-runtime-manifest.cjs').extend(
    require('../config/pay-domain-deployment.json')));
const helper = require('../scripts/lib/uc090-release-inclusion.cjs');
const report = helper.validate(root, manifest.sifFiles);
assert.equal(report.included.size,166);
assert.deepEqual(report.counts,{servicePhp:118,publicApiPhp:22,migrationSql:26});
assert.equal(report.policy,'UC090_CODE_INCLUDED_SQL_PRIVATE_NOT_APPLIED');
assert.equal(report.migrationExecutionAuthorized,false);
assert.equal(report.activationAuthorized,false);

const sifRoot=path.join(root,'sif');
function walk(folder, extension) {
  const found=[];
  function rec(directory) {
    for(const ent of fs.readdirSync(directory,{withFileTypes:true})) {
      const name=path.join(directory,ent.name);
      assert.ok(!ent.isSymbolicLink(),'critical PAY runtime includes symlink');
      if(ent.isDirectory())rec(name);
      else if(ent.isFile() && ent.name.endsWith(extension))
        found.push(path.relative(sifRoot,name).split(path.sep).join('/'));
    }
  }
  rec(path.join(sifRoot,folder));
  return found;
}
const critical=[
  ...walk('src','.php'),
  ...walk('public/api','.php'),
  ...walk('database/migrations','.sql')
];
const declared=new Set(manifest.sifFiles);
const missing=critical.filter(f=>!declared.has(f));
assert.deepEqual(missing,[],'Every critical SIF PHP/SQL must be in the PAY code package');
for(const f of report.included) assert.ok(declared.has(f),'UC090 source missing from code package');
// These 22 public endpoints MUST fail closed in DEV until separately activated.
// Static presence is not a substitute for HTTP/HMAC/E2E verification.
for (const file of report.included) {
  if (!file.startsWith('public/api/late-discount/')) continue;
  const php=fs.readFileSync(path.join(sifRoot,file),'utf8');
  assert.match(php,/REQUEST_METHOD/,'UC090 endpoint requires HTTP method guard: '+file);
  assert.match(php,/getenv\(['"]SIF_ENV['"]\)/,'UC090 endpoint requires DEV-only gate: '+file);
  assert.match(php,/SIF_UC090_[A-Z0-9_]+/,'UC090 endpoint requires OFF-by-default flag: '+file);
  assert.match(php,/InternalApiAuthenticator/,'UC090 endpoint requires signed internal actor: '+file);
}
for(const f of [
  'src/Service/LateDiscountCustomerChoicePolicy.php',
  'public/api/late-discount/request.php',
  'database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql'
]) assert.ok(report.included.has(f),'expected UC090 source must ship');
assert.throws(
  ()=>helper.validate(root,manifest.sifFiles.filter(x=>x!=='public/api/late-discount/request.php')),
  /UC090_CODE_NOT_DECLARED_OR_INVALID/,
  'a missing UC090 API is a hard packaging NO-GO'
);
assert.equal(helper.scope('src/Service/PaymentsService.php'),null);
assert.equal(helper.scope('public/api/redsys/callback.php'),null);
assert.equal(helper.scope('database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql'),null);
console.log(JSON.stringify({ok:true,criticalRuntimeFiles:critical.length,
  includedUC090Sources:report.included.size,gitBlobPinsChecked:true,
  migrationExecutionAuthorized:false,readyToActivate:false}));
