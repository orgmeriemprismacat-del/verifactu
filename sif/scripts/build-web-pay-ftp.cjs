// Reproducible DEV FTP bundle on the reviewed release; no remote mutation.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const output = path.resolve(process.argv[2] || path.join(root, '.codex-temp/web-pay-ftp'));
const php = process.env.PHP_BINARY || 'php';
execFileSync(process.execPath, [path.join(__dirname, 'build-pay-dev-overlay.cjs'), output, '--require-complete'], {stdio:'inherit', windowsHide:true});
const manifest = JSON.parse(fs.readFileSync(path.join(output,'manifest.json')));
const write = (name, value) => {
    const target = path.join(output, name);
    fs.mkdirSync(path.dirname(target), {recursive:true});
    fs.writeFileSync(target, typeof value === 'string' ? value : JSON.stringify(value,null,2)+'\n');
};
const digest = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
// Configuration is generated only from checked-in examples, never local secrets.
write('configuration/servidors-dev/pay-dev/htdocs/private/config/runtime-secrets.example.ini',
    fs.readFileSync(path.join(root,'sif/config/environments/development.runtime-secrets.example.ini'),'utf8'));
for (const host of ['web-dev','pay-dev']) {
    write('configuration/servidors-dev/'+host+'/php-process.env',
        fs.readFileSync(path.join(root,'web/inc/development-php-process.environment.example.txt'),'utf8'));
}
write('configuration/servidors-dev/LLEGIU.txt',
    'Complete <placeholders> before use. Merge PAY INI into the existing private runtime file; preserve secrets and activation flags.\nPHP process files are settings for the hosting PHP handler, not automatically loaded files.\nDo not copy configuration/ into a DocumentRoot.\n');
for (const directory of ['config','certificates','documents','logs','aeat-evidence']) {
    write('pay-dev/htdocs/private/'+directory+'/.htaccess', 'Require all denied\n');
}
const routes = JSON.parse(execFileSync(php,['-r','echo json_encode(require $argv[1]);',path.join(root,'sif/config/pay-web-routes.php')],{encoding:'utf8',windowsHide:true}));
write('inventory/routes.json', {
    payLegacy:routes,
    payPublicFiles:manifest.files.filter(f=>f.destination.startsWith('pay-dev/htdocs/public/')).map(f=>f.destination),
    webRewriteRules:fs.readFileSync(path.join(root,'web/.htaccess'),'utf8').split(/\r?\n/).filter(l=>/^Rewrite(?:Rule|Cond)|^Redirect/.test(l)),
    webPublicPhp:manifest.files.filter(f=>f.destination.startsWith('web-dev/') && f.destination.endsWith('.php')).map(f=>f.destination),
    status:'static_source_inventory_not_http_verification'
});
const variables = {};
for (const source of new Set(manifest.files.map(f=>f.source))) {
    if (!source.endsWith('.php')) continue;
    const text = fs.readFileSync(path.join(root,source),'utf8');
    for (const match of text.matchAll(/getenv\(\s*['"]([A-Z][A-Z0-9_]+)['"]\s*\)/g)) {
        (variables[match[1]] ||= []).push(source);
    }
}
write('inventory/runtime-variable-consumers.json',variables);
write('inventory/migrations.json',manifest.files.filter(f=>f.source.startsWith('sif/database/migrations/')).sort((a,b)=>a.source.localeCompare(b.source)).map(f=>({file:path.basename(f.source),sha256:f.sha256,destination:f.destination,appliedOnHosting:null})));
// WEB SQL is never placed under the WEB DocumentRoot or inside the FTP ZIP.
// Keep versioned files available for separate DBA review and checksum matching.
const webMigrationRoot=path.join(root,'web/database/migrations');
const webMigrations=[];
for(const name of fs.readdirSync(webMigrationRoot).filter(n=>n.endsWith('.sql')).sort()) {
    if(!/^[A-Za-z0-9_.-]+\.sql$/.test(name)) throw Error('INVALID_WEB_MIGRATION_FILENAME');
    const source=path.join(webMigrationRoot,name),stat=fs.lstatSync(source);
    if(!stat.isFile()||stat.isSymbolicLink()) throw Error('UNSAFE_WEB_MIGRATION');
    const bytes=fs.readFileSync(source),target=path.join(output,'migrations/web',name);
    fs.mkdirSync(path.dirname(target),{recursive:true});
    fs.writeFileSync(target,bytes);
    webMigrations.push({source:'web/database/migrations/'+name,
        destination:'migrations/web/'+name,sha256:digest(bytes),appliedOnHosting:null,
        classification:name==='2026_10_17_uc106_verified_campus_binding.sql'
            ? 'SUPERSEDED_HISTORICAL_COMMENT_ONLY' : 'REVIEW_REQUIRED_BEFORE_APPLY'});
}
write('inventory/web-migrations.json',{database:'web_dev',count:webMigrations.length,
    migrationExecutionAuthorized:false,appliedSchemaVerified:false,files:webMigrations});
write('inventory/release-exclusions.json',
    fs.readFileSync(path.join(root,'sif/config/release-exclusions.json'),'utf8'));

write('inventory/connections.json', {
    verifiedOnHosting:false,
    web:{host:'web-dev.prisma.cat',database:'web_dev',driver:'mysqli',configuration:'PHP process WEB_DB_*'},
    pay:{host:'pay-dev.prisma.cat',database:'sif_dev',driver:'pdo_mysql',configuration:'private/config/runtime-secrets.ini SIF_DB_*'},
    payBusinessData:{database:'web_dev',configuration:'PHP process WEB_DB_* plus SIF_LEGACY_DB_* for SIF adapters'},
    intranetBridge:{database:'intra_dev',configuration:'SIF_LEGACY_INTRANET_DB_*; verify if enabled'},
    external:{smtp:'MailSMTP smtp.gmail.com: TLS; MailSMTPComvive/MailSMTPFile prisma.cat: TLS; credentials supplied by callers, not a universal SMTP env loader',redsys:'sandbox and keys pending physical verification',aeat:'TEST transport, private certificate and evidence paths pending physical verification',carnetJove:'disabled by default; HTTPS/SOAP configuration required'},
    runtimeLoader:'SIF_* only; WEB_* and REDSYS_* in INI are ignored'
});
fs.copyFileSync(path.join(root,'sif/config/web-pay-dependency-inventory.json'),path.join(output,'inventory/dependencies.json'));
// Enumerate *all* private SIF script entries. Classification never activates
// a worker or authorizes an operator to run an existing destructive utility.
function scriptRole(relative) {
    const base=path.basename(relative);
    if(relative==='sif/scripts/run-migrations.php') return 'PRIVATE_DDL_MANUAL_AUTHORIZATION_REQUIRED';
    if(relative.startsWith('sif/scripts/lib/')) return 'PRIVATE_SUPPORT_LIBRARY';
    if(base==='README.md') return 'PRIVATE_DOCUMENTATION';
    if(/\.(?:cjs|ps1|sh)$/.test(base)) return 'LOCAL_BUILD_OR_TEST_TOOL_NOT_REQUIRED_ON_HOST';
    if(/^(?:preflight-|inspect-|preview-|audit-|verify-|validate-|inventory-|prepare-|query-|go-no-go-|compare-|e2e-|build-)/.test(base)) return 'OPTIONAL_PRIVATE_DIAGNOSTIC_REVIEW_SIDE_EFFECTS';
    if(/^(?:process-|run-|recover-|reconcile-|retry-|refresh-|sync-|queue-|publish-|purge-|custody-|retire-|import-|grant-|project-)/.test(base)) return 'PRIVATE_MUTATING_OR_WORKER_REQUIRES_OPERATOR_REVIEW';
    return 'PRIVATE_SCRIPT_UNCLASSIFIED_REVIEW_BEFORE_TRANSFER';
}
const privateScriptFiles=manifest.files.filter(f=>f.source.startsWith('sif/scripts/'))
    .map(f=>({source:f.source,destination:f.destination,
        role:scriptRole(f.source),httpExposed:false,
        approvedToExecute:false}));
const scriptCounts={};
for(const entry of privateScriptFiles) scriptCounts[entry.role]=(scriptCounts[entry.role]||0)+1;
write('inventory/private-script-classification.json',{
    classification:'PREFIX_BASED_STATIC_INVENTORY_WITH_MANUAL_REVIEW',
    permissionToExecute:false,automaticCronConfigured:false,
    counts:scriptCounts,files:privateScriptFiles,
    instruction:'Only approved private workers are scheduled. Optional diagnostics and local tools should not be transferred automatically by the operator.'
});

const runbook = path.join(root,'documentacio/07-operacio-i-desplegaments/RELEASE-FTPS-WEB-PAY-DEV-2026-10-29.md');
fs.copyFileSync(runbook,path.join(output,'INSTAL-LACIO-FTP.md'));
write('configuration/web-process.environment.example.txt', 'SIF_ENV=development\nWEB_DB_HOST=<mysql-host>\nWEB_DB_PORT=3306\nWEB_DB_NAME=web_dev\nWEB_DB_USER=<web-dev-runtime-user>\nWEB_DB_PASSWORD=<secret>\n\nApply these variables to BOTH WEB and PAY PHP processes via hosting configuration.\nDo not upload this file to a DocumentRoot. The SIF INI loader does not import WEB_*.\n');
write('inventory/physical-validation.json',{status:'PENDING_HOSTING_VERIFICATION',checks:['DocumentRoot WEB and PAY','PHP handler/environment variables/extensions','MySQL DATABASE() CURRENT_USER() and grants for each connector','SIF migration ledger names and SHA256','WEB actual schema and synthetic fixtures','private directories inaccessible over HTTP','SMTP sandbox recipients','Redsys sandbox callback/return','PDF QR custody and workers','AEAT TEST'],readyToActivate:false});
// Require the full WEB route boundary as part of each FTP bundle (NO-GO).
const webStage = JSON.parse(execFileSync(process.execPath,
    [path.join(root,'web/tools/prepare-full-web-staging-audit.cjs')],
    {encoding:'utf8',windowsHide:true}));
if (webStage.staticInventoryOk !== true || webStage.candidates !== 24
    || webStage.unimplementedTransactional !== 5 || webStage.readyToActivate !== false) {
    throw new Error('WEB_29_ROUTE_INVENTORY_UNSAFE');
}
write('inventory/full-web-staging.json',webStage);
fs.copyFileSync(
    path.join(root,'documentacio/07-operacio-i-desplegaments/WEB-FTP-DB-BROWSER-ACCEPTANCE-2026-10-12.md'),
    path.join(output,'WEB-FULL-NO-GO-CHECKLIST.md'));

// Two deterministic FTPS archives, each rooted at htdocs/ (no secrets/templates).
const {archiveDirectory,verifyArchive}=require('./reproducible-ftp-zip.cjs');
const generatedArchives=[];
for(const host of ['web-dev','pay-dev']) {
    const name=host.toUpperCase()+'-FTPS.zip';
    const zip=archiveDirectory(path.join(output,host),path.join(output,name));
    verifyArchive(path.join(output,host),path.join(output,name));
    generatedArchives.push({path:name,files:zip.files,sha256:zip.sha256});
}
write('inventory/ftp-archives.json',{reproducible:true,compression:'store',fixedDosDate:'1980-01-01',archives:generatedArchives});
// Include generated support files and deny rules in a separate whole-bundle hash list.
const all=[];
function walk(directory) {
    for(const entry of fs.readdirSync(directory,{withFileTypes:true})) {
        const absolute=path.join(directory,entry.name);
        if(entry.isDirectory()) walk(absolute);
        else all.push({path:path.relative(output,absolute).split(path.sep).join('/'),sha256:digest(fs.readFileSync(absolute))});
    }
}
walk(output);
write('bundle-integrity.json',{sourceCommit:manifest.sourceCommit,files:all.sort((a,b)=>a.path.localeCompare(b.path)),readyToActivate:false});
const verified=JSON.parse(execFileSync(process.execPath,[path.join(__dirname,'verify-web-pay-ftp.cjs'),output],{encoding:'utf8',windowsHide:true}));
console.log(JSON.stringify({output,files:all.length,sifMigrations:manifest.files.filter(f=>f.source.startsWith('sif/database/migrations/')).length,webMigrations:webMigrations.length,archives:generatedArchives,verified:verified.ok,codeDependenciesComplete:manifest.codeDependenciesComplete,readyToActivate:false}));
