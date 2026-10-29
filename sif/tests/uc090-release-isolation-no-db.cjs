'use strict';
// Real source audit, local-only. No shell, PHP, SQL, HTTP, SMTP or migration.
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const manifest=require('../config/uc053-runtime-manifest.cjs').extend(
  require('../config/uc091-runtime-manifest.cjs').extend(
    require('../config/pay-domain-deployment.json')));
const helper=require('../scripts/lib/uc090-release-isolation.cjs');
const report=helper.validate(root,manifest.sifFiles);
assert.equal(report.excluded.size,166);
assert.deepEqual(report.counts,{servicePhp:118,publicApiPhp:22,migrationSql:26});
assert.equal(report.policy,'EXCLUDED_FROM_FTP_RELEASE_UNTIL_EXPLICIT_UC090_APPROVAL');
const rootSif=path.join(root,'sif');
function walk(folder, extension) {
  const found=[];
  function rec(dir) {
    for(const entry of fs.readdirSync(dir,{withFileTypes:true})) {
      const absolute=path.join(dir,entry.name);
      assert.ok(!entry.isSymbolicLink(),'symlink in critical PAY source');
      if(entry.isDirectory())rec(absolute);
      else if(entry.isFile()&&entry.name.endsWith(extension))
        found.push(path.relative(rootSif,absolute).split(path.sep).join('/'));
    }
  }
  rec(path.join(rootSif,folder));
  return found;
}
const critical=[...walk('src','.php'),...walk('public/api','.php'),
  ...walk('database/migrations','.sql')];
const declared=new Set(manifest.sifFiles);
const undeclared=critical.filter(f=>!declared.has(f));
assert.deepEqual(undeclared.sort(),[...report.excluded].sort(),
  'Every undeclared critical SIF file must be one of the SHA-pinned UC090 exclusions');
for (const f of report.excluded) assert.ok(!declared.has(f),'excluded UC090 was silently shipped');
for(const name of [
  'src/Service/LateDiscountCustomerChoicePolicy.php',
  'public/api/late-discount/request.php',
  'database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql',
]) assert.ok(report.excluded.has(name));
assert.equal(helper.scope('src/Service/PaymentsService.php'),null);
assert.equal(helper.scope('public/api/redsys/callback.php'),null);
assert.equal(helper.scope('database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql'),null);
console.log(JSON.stringify({ok:true,criticalRuntimeFiles:critical.length,
  releaseCriticalFiles:critical.length-undeclared.length,
  withheldUc090Sources:report.excluded.size,shaPinned:true,readyToActivate:false}));
