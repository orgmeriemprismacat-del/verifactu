'use strict';
/**
 * Structural contract: each physical DB and each runtime environment receives
 * its own MySQL credentials. No network, MySQL, or secrets are required.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..', '..');
const load = f => fs.readFileSync(path.join(root,f), 'utf8');
const config = load('sif/config/sif.php');
const secrets = load('sif/config/load-runtime-secrets.php');
const web = load('web/inc/WebDatabaseConfig.php');
const preflight = load('sif/scripts/preflight-uc014-dev.php');
const webPreflight = load('web/scripts/preflight-course-dev.php');
const policy = load('sif/config/SifDatabaseCredentialBoundary.php');
const manifest = JSON.parse(load('sif/config/pay-domain-deployment.json'));
let n=0;
const check=(yes,msg)=>{assert.ok(yes,msg);n++};

for(const [source,dsn,user,passwd] of [
 ['db','SIF_DB_DSN','SIF_DB_USER','SIF_DB_PASSWORD'],
 ['legacy_db','SIF_LEGACY_DB_DSN','SIF_LEGACY_DB_USER','SIF_LEGACY_DB_PASSWORD'],
 ['legacy_intranet_db','SIF_LEGACY_INTRANET_DB_DSN','SIF_LEGACY_INTRANET_DB_USER','SIF_LEGACY_INTRANET_DB_PASSWORD'],
]){
 const body=config.split("'"+source+"' => [")[1]?.split("],")[0] || '';
 check(body.includes("getenv('"+dsn+"')"),source+' has own DSN');
 check(body.includes("getenv('"+user+"')"),source+' has own user');
 check(body.includes("getenv('"+passwd+"')"),source+' has own password');
}
check(web.includes("getenv('WEB_DB_PASSWORD')") && web.includes("getenv('WEB_DB_NAME')"),
  'WEB runtime has its own DB credentials');
check(!web.includes("SIF_DB_PASSWORD") && !web.includes("SIF_LEGACY_DB_PASSWORD"),
  'WEB must not inherit SIF connection credentials');
check(secrets.includes("private/config/runtime-secrets.ini") &&
  secrets.includes("SIF_RUNTIME_SECRETS_FILE"), 'PAY loads host-local private config');

const examples=[
 ['development', ['sif_dev','web_dev','intra_dev']],
 ['test', ['sif_test','legacy_test_web_fixture','legacy_test_intra_fixture']],
 ['preproduction', ['sif_pre','web_pre','intra_pre']],
 ['production', ['factures','gestio','intranet_prisma']]
];
const keyPrefix=['SIF_DB_PASSWORD','SIF_LEGACY_DB_PASSWORD','SIF_LEGACY_INTRANET_DB_PASSWORD'];
const seen=[];
for (const [env,names] of examples) {
 const file=load('sif/config/environments/'+env+'.runtime-secrets.example.ini');
 const values=keyPrefix.map(k => {
   const re=new RegExp('^'+k+'="([^"]+)"','m');
   const m=file.match(re);
   check(m!==null,env+' '+k+' present');
   return m[1];
 });
 check(new Set(values).size===3, env+' three independent DB password placeholders');
 names.forEach((name,i) => check(values[i].includes(name),env+' '+name+' has distinct placeholder'));
 seen.push(...values);
}
check(new Set(seen).size===12, 'all four environments use distinct placeholders');
check(preflight.indexOf("require $root . '/config/sif.php'") <
  preflight.indexOf("getenv('SIF_DB_DSN')"), 'PAY preflight loads private DB creds before inspecting them');
for(const key of ['sif_dev_password_configured','web_dev_reader_password_configured',
 'intra_dev_reader_password_configured','sif_and_web_passwords_distinct','three_database_passwords_distinct']) {
 check(preflight.includes(key), 'PAY safe check: '+key);
}
check(!preflight.includes("'password' => $sifPassword") &&
  !preflight.includes("'password' => $webPassword"), 'PAY never prints DB passwords in JSON');
check(webPreflight.includes('web_dev_password_configured'), 'WEB preflight reports DB credential presence');
check(config.includes("SifDatabaseCredentialBoundary::assertSafe($configuration)"),
    'Every SIF runtime config is verified against the intended physical databases');
check(config.includes("$allowLocalFixtureFallback ? 'mysql:host=127.0.0.1;dbname=sif_test")
    && config.includes("['local', 'test']"),
    'sif_test fallback is restricted to test and local, never DEV PRE PROD');
for (const db of ['sif_dev','sif_pre','factures','web_dev','web_pre','gestio','intra_dev','intra_pre','intranet_prisma']) {
    check(policy.includes("'"+db+"'"), 'DB policy pins correct environment for '+db);
}
check(policy.includes("SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES"),
    'SIF cannot reuse one password across different physical DBs');
check(policy.includes("SIF_TEST_DATABASE_TARGET_NOT_ISOLATED"),
    'TEST may not target DEV PRE or PROD databases');
check(policy.includes("SIF_DB_ENVIRONMENT_UNKNOWN"),
    'Unknown SIF_ENV must fail closed');
check(preflight.includes("'configuration_error_code' => $configurationErrorCode"),
    'DEV browser preflight returns sanitized reason for invalid DB connection');
check(preflight.includes("GO_INTRANET_DB_READ_DEV")
    && preflight.includes("ConnectionFactory::makeLegacyIntranet"),
    'Intranet DEV connection can be checked independently without writes');
check(manifest.sifFiles.includes('config/SifDatabaseCredentialBoundary.php'),
    'FTP release must ship the DB credentials policy');
console.log('Per-DB/per-environment credential isolation: '+n+' checks PASS (no secrets, no MySQL)');
