// Reproducible DEV FTP bundle on the reviewed release; no remote mutation.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const pinnedSources = require('./lib/pinned-git-sources.cjs').open(root);
const finalOutput = path.resolve(process.argv[2] || path.join(root, '.codex-temp/web-pay-ftp'));
const php = process.env.PHP_BINARY || 'php';
// A half-built directory must never look like a transfer-ready artifact.
if (fs.existsSync(finalOutput)) throw new Error('FTP output already exists; use a new directory');
fs.mkdirSync(path.dirname(finalOutput), {recursive:true});
const output = finalOutput + '.building-' + process.pid + '-' + crypto.randomBytes(8).toString('hex');
if (fs.existsSync(output)) throw new Error('FTP staging path already exists');
try {
execFileSync(process.execPath, [path.join(__dirname, 'build-pay-dev-overlay.cjs'), output, '--require-complete'], {stdio:'inherit', windowsHide:true});
const manifest = JSON.parse(fs.readFileSync(path.join(output,'manifest.json')));
const write = (name, value) => {
    const target = path.join(output, name);
    fs.mkdirSync(path.dirname(target), {recursive:true});
    fs.writeFileSync(target, typeof value === 'string' ? value : JSON.stringify(value,null,2)+'\n');
};
const digest = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
// Generated operator documents and example configuration must also be sourced
// from immutable Git HEAD objects, not ignored/untracked local substitutions.
const readPinned = relative => {
    const bytes = fs.readFileSync(path.join(root,relative));
    pinnedSources.assertCommittedFile(relative,bytes);
    return bytes;
};
const copyPinned = (relative,destination) => {
    const bytes=readPinned(relative);
    const target=path.join(output,destination);
    fs.mkdirSync(path.dirname(target),{recursive:true});
    fs.writeFileSync(target,bytes);
};
// Configuration is generated only from checked-in examples, never local secrets.
write('configuration/servidors-dev/pay-dev/htdocs/private/config/runtime-secrets.example.ini',
    readPinned('sif/config/environments/development.runtime-secrets.example.ini').toString('utf8'));
for (const host of ['web-dev','pay-dev']) {
    write('configuration/servidors-dev/'+host+'/php-process.environment.example.txt',
        readPinned('web/inc/development-php-process.environment.example.txt').toString('utf8'));
}
write('configuration/servidors-dev/LLEGIU.txt',
    'All configuration files are examples, NOT direct-upload runtime files. Merge PAY INI into private runtime-secrets.ini; preserve existing secrets and activation flags.\nPHP process examples document settings for the hosting PHP handler, not automatically loaded files.\nDo not copy configuration/ into a DocumentRoot.\n');
for (const directory of ['config','certificates','documents','logs','aeat-evidence']) {
    write('pay-dev/htdocs/private/'+directory+'/.htaccess', 'Require all denied\n');
}
const routes = JSON.parse(execFileSync(php,['-r','echo json_encode(require $argv[1]);',path.join(root,'sif/config/pay-web-routes.php')],{encoding:'utf8',windowsHide:true}));
write('inventory/routes.json', {
    payLegacy:routes,
    payPublicFiles:manifest.files.filter(f=>f.destination.startsWith('pay-dev/htdocs/public/')).map(f=>f.destination),
    webRewriteRules:readPinned('web/.htaccess').toString('utf8').split(/\r?\n/).filter(l=>/^Rewrite(?:Rule|Cond)|^Redirect/.test(l)),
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
const privateScriptFiles = manifest.files.filter(file =>
    file.source.startsWith('sif/scripts/') && file.destination.startsWith('pay-dev/htdocs/scripts/'));
const workerNames = new Set([
    'process-redsys-callback-queue.php','run-document-worker.php','run-aeat-worker.php',
    'recover-missing-pdf-jobs.php','sync-web-invoice-relations.php',
    'run-payment-notifications.php','process-course-notification-outbox.php',
]);
const privateScriptInventory=privateScriptFiles.map(file=>{
    const name=path.basename(file.source);
    let kind='PRIVATE_OPERATION_REVIEW_REQUIRED';
    if (workerNames.has(name)) kind='PRIVATE_WORKER_SCHEDULER_PENDING';
    else if (/^(?:preflight-|inspect-|audit-|verify-|preview-|e2e-|test-)/.test(name))
        kind='PRIVATE_DIAGNOSTIC_OPTIONAL_REVIEW_EFFECTS';
    else if (/(?:\.ps1|\.sh|\.cjs)$/.test(name) || /^local-test/.test(name))
        kind='LOCAL_BUILD_OR_TEST_SUPPORT_ONLY';
    else if (/^(?:process-|run-|recover-|reconcile-|queue-|review-|project-|publish-|sync-|import-|grant-|purge-)/.test(name))
        kind='PRIVATE_OPERATION_NOT_AUTOMATICALLY_SCHEDULED';
    return {source:file.source,destination:file.destination,sha256:file.sha256,classification:kind,
        exposedUnderDocumentRoot:false,executedByBuilder:false,scheduleConfigured:false};
});
write('inventory/private-scripts.json',{
    scope:'DECLARED_PRIVATE_SIF_SCRIPTS_ONLY_NO_AUTOMATIC_DISCOVERY',
    count:privateScriptInventory.length,
    schedulerConfigured:false,operatorActivationAuthorized:false,
    mustNotExposeWorkersOverHttp:true,scripts:privateScriptInventory
});

write('inventory/migrations.json',manifest.files.filter(f=>f.source.startsWith('sif/database/migrations/')).sort((a,b)=>a.source.localeCompare(b.source)).map(f=>({file:path.basename(f.source),sha256:f.sha256,destination:f.destination,appliedOnHosting:null})));
// Stage WEB SQL only as an OFFLINE review artifact; never under a WEB DocumentRoot.
// Reconcile hashes against the independent read-only migration catalog and the
// actual SIF SQL files emitted under PAY's non-public database/ directory.
const catalog = JSON.parse(execFileSync(process.execPath,
    [path.join(root,'scripts/audit-web-pay-sif-migration-catalog.cjs'),'--full','--web-pay-only'],
    {encoding:'utf8',windowsHide:true}));
const sifCatalog = catalog.scopes?.find(scope=>scope.name==='SIF');
const webCatalog = catalog.scopes?.find(scope=>scope.name==='WEB');
if (catalog.ok !== true || catalog.migrationExecutionAuthorized !== false
    || !sifCatalog || !webCatalog) throw new Error('MIGRATION_CATALOG_UNSAFE');
const shippedSifMigrations = new Map(manifest.files
    .filter(file=>file.source.startsWith('sif/database/migrations/'))
    .map(file=>[file.source,{sha256:file.sha256,destination:file.destination}]));
const releasedSifSql = sifCatalog.source;
const includedUc090Sql = sifCatalog.source.filter(item =>
    item.classification === 'UC090_CODE_INCLUDED_SQL_REVIEW_ONLY');
if (shippedSifMigrations.size !== releasedSifSql.length
    || includedUc090Sql.length !== 26 || catalog.includedUc090Sql !== 26
    || catalog.shippedSifSql !== releasedSifSql.length
    || catalog.uc090Policy !== 'UC090_CODE_INCLUDED_SQL_PRIVATE_NOT_APPLIED'
    || catalog.migrationExecutionAuthorized !== false) {
    throw new Error('SIF_MIGRATION_RELEASE_COUNT_OR_UC090_INCLUSION_MISMATCH');
}
for (const item of releasedSifSql) {
    const included = shippedSifMigrations.get(item.path);
    if (!included || included.sha256 !== item.sha256 ||
        included.destination !== 'pay-dev/htdocs/' + item.path.slice('sif/'.length)) {
        throw new Error('SIF_MIGRATION_RELEASE_HASH_MISMATCH: ' + item.path);
    }
}
const webSql = [];
const seenWebSql = new Set();
for (const item of webCatalog.source) {
    if (!/^web\/database\/migrations\/\d{4}_\d{2}_\d{2}_[A-Za-z0-9_]+\.sql$/.test(item.path)
        || seenWebSql.has(item.path) || !/^[a-f0-9]{64}$/.test(item.sha256)) {
        throw new Error('UNSAFE_WEB_MIGRATION_SOURCE: ' + item.path);
    }
    seenWebSql.add(item.path);
    const source = path.join(root,item.path);
    if (!fs.lstatSync(source).isFile() || fs.lstatSync(source).isSymbolicLink()
        || !fs.realpathSync(source).startsWith(path.join(root,'web','database','migrations') + path.sep)) {
        throw new Error('UNSAFE_WEB_MIGRATION_FILE: ' + item.path);
    }
    const contents = fs.readFileSync(source);
    if (digest(contents) !== item.sha256) throw new Error('WEB_MIGRATION_HASH_MISMATCH: ' + item.path);
    const destination = 'offline-migrations/web/' + path.basename(item.path);
    const target = path.join(output,destination);
    fs.mkdirSync(path.dirname(target),{recursive:true});
    fs.writeFileSync(target,contents);
    webSql.push({source:item.path,destination,sha256:item.sha256,
        classification:item.classification,appliedOnHosting:null});
}
if (webSql.length !== webCatalog.source.length) throw new Error('WEB_MIGRATION_RELEASE_COUNT_MISMATCH');
write('inventory/web-migrations.json',{scope:'WEB_SQL_OFFLINE_REVIEW_ONLY',count:webSql.length,
    executionAuthorized:false,appliedSchemaVerified:false,
    historicalSqlExcludedFromExecution:webSql.filter(x=>x.classification==='SUPERSEDED_HISTORICAL_COMMENT_ONLY')
        .map(x=>x.source),files:webSql});
write('inventory/migration-catalog.json',{scope:'WEB_AND_SIF_ONLY_NO_INTRANET',
    sif:{discoveredCount:sifCatalog.count,shippedCount:releasedSifSql.length,
        includedUc090SqlCount:includedUc090Sql.length,
        uc090SqlExecutionAuthorized:false,files:sifCatalog.source},
    web:{count:webCatalog.count,files:webCatalog.source},
    intranetExcluded:true,migrationExecutionAuthorized:false,appliedSchemaVerified:false});
write('inventory/connections.json', {
    verifiedOnHosting:false,
    web:{host:'web-dev.prisma.cat',database:'web_dev',driver:'mysqli',configuration:'PHP process WEB_DB_*'},
    pay:{host:'pay-dev.prisma.cat',database:'sif_dev',driver:'pdo_mysql',configuration:'private/config/runtime-secrets.ini SIF_DB_*'},
    payBusinessData:{database:'web_dev',configuration:'PHP process WEB_DB_* plus SIF_LEGACY_DB_* for SIF adapters'},
    intranetBridge:{status:'OUT_OF_SCOPE_NOT_REQUIRED_FOR_WEB_PAY_DEV',configuration:'Do not configure INTRANET credentials for this checkout bundle'},
    external:{smtp:'MailSMTP smtp.gmail.com: TLS; MailSMTPComvive/MailSMTPFile prisma.cat: TLS; credentials supplied by callers, not a universal SMTP env loader',redsys:'sandbox and keys pending physical verification',aeat:'TEST transport, private certificate and evidence paths pending physical verification',carnetJove:'disabled by default; HTTPS/SOAP configuration required'},
    runtimeLoader:'SIF_* only; WEB_* and REDSYS_* in INI are ignored'
});
copyPinned('sif/config/web-pay-dependency-inventory.json','inventory/dependencies.json');
const runbook = path.join(root,'documentacio/07-operacio-i-desplegaments/PAQUET-FTP-WEB-PAY-2026-10-12.md');
copyPinned('documentacio/07-operacio-i-desplegaments/PAQUET-FTP-WEB-PAY-2026-10-12.md','INSTAL-LACIO-FTP.md');
write('configuration/web-process.environment.example.txt', 'SIF_ENV=development\nWEB_DB_HOST=<mysql-host>\nWEB_DB_PORT=3306\nWEB_DB_NAME=web_dev\nWEB_DB_USER=<web-dev-runtime-user>\nWEB_DB_PASSWORD=<secret>\n\nApply these variables to BOTH WEB and PAY PHP processes via hosting configuration.\nDo not upload this file to a DocumentRoot. The SIF INI loader does not import WEB_*.\n');
write('inventory/physical-validation.json',{status:'PENDING_HOSTING_VERIFICATION',checks:['DocumentRoot WEB and PAY','PHP handler/environment variables/extensions','MySQL DATABASE() CURRENT_USER() and grants for each connector','SIF migration ledger names and SHA256','WEB actual schema and synthetic fixtures','private directories inaccessible over HTTP','SMTP sandbox recipients','Redsys sandbox callback/return','PDF QR custody and workers','AEAT TEST'],readyToActivate:false});
// Require the full WEB route boundary as part of each FTP bundle (NO-GO).
const webStage = JSON.parse(execFileSync(process.execPath,
    [path.join(root,'web/tools/prepare-full-web-staging-audit.cjs')],
    {encoding:'utf8',windowsHide:true}));
if (webStage.staticInventoryOk !== true || webStage.candidates !== 24
    || webStage.unimplementedTransactional !== 4
    || webStage.historicalPendingRouteCount !== 5
    || webStage.reviewedGroupCodeStaged !== 1
    || webStage.readyToActivate !== false) {
    throw new Error('WEB_29_ROUTE_INVENTORY_UNSAFE');
}
write('inventory/full-web-staging.json',webStage);
copyPinned('documentacio/07-operacio-i-desplegaments/WEB-FTP-DB-BROWSER-ACCEPTANCE-2026-10-12.md','WEB-FULL-NO-GO-CHECKLIST.md');

// Emit the per-host FTPS file ledger from the actual staged bytes. Neither
// this step nor the bundle builder performs a transfer or authorizes activation.
execFileSync(process.execPath,
    [path.join(__dirname,'prepare-web-pay-ftp-transfer-plan.cjs'),output],
    {stdio:'inherit',windowsHide:true});

// Check all PHP in BOTH staged DocumentRoots/private checkouts: the narrower
// PHP include inspectors above do not necessarily parse every vendored file.
// Only token_get_all(TOKEN_PARSE) is used; no application PHP is executed.
const phpSyntax = JSON.parse(execFileSync(php,
    [path.join(__dirname,'inspect-staged-php-syntax.php'), output],
    {encoding:'utf8',windowsHide:true,timeout:180000}));
if (phpSyntax.ok !== true || phpSyntax.php_syntax_complete !== true ||
    !(phpSyntax.checked_php > 0) ||
    phpSyntax.counts_by_host?.['web-dev'] < 1 ||
    phpSyntax.counts_by_host?.['pay-dev'] < 1) {
    throw new Error('STAGED_PHP_SYNTAX_INSPECTION_INCOMPLETE');
}
write('php-syntax-report.json',phpSyntax);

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
// Fail closed: verify every generated byte, destination and code inspector before reporting success.
execFileSync(process.execPath,[path.join(__dirname,'verify-web-pay-ftp-bundle.cjs'),output],{stdio:'inherit',windowsHide:true});
// Publish the directory only after inspectors, manifest, inventory hashes and
// whole-bundle verifier have ALL succeeded. The caller still needs to build
// and verify the ZIP; this rename is not an activation/deploy authorization.
if (fs.existsSync(finalOutput)) throw new Error('FTP output appeared during build');
fs.renameSync(output, finalOutput);
console.log(JSON.stringify({output:finalOutput,files:all.length,migrations:manifest.files.filter(f=>f.source.startsWith('sif/database/migrations/')).length,codeDependenciesComplete:manifest.codeDependenciesComplete,readyToActivate:false}));
} catch (error) {
  // Remove only our randomly named staging directory; never remove or modify
  // an operator's existing destination, credentials, invoices or remote files.
  fs.rmSync(output,{recursive:true,force:true});
  throw error;
}
