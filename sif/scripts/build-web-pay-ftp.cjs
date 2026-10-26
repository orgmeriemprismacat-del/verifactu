// Reproducible DEV FTP bundle on the reviewed release; no remote mutation.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const args = process.argv.slice(2);
const expectedFlags = args.filter(arg => arg.startsWith('--expect-source-commit='));
const positional = args.filter(arg => !arg.startsWith('--'));
if (positional.length > 1 || expectedFlags.length > 1
    || args.some(arg => arg.startsWith('--') && !arg.startsWith('--expect-source-commit='))) {
    throw new Error('Usage: build-web-pay-ftp.cjs [output] [--expect-source-commit=<40-hex-SHA>]');
}
const expectedCommit = expectedFlags[0]?.slice('--expect-source-commit='.length);
function assertExpectedSource() {
    if (!expectedFlags.length) return;
    if (!/^[a-f0-9]{40}$/.test(expectedCommit || '')) throw new Error('INVALID_EXPECTED_SOURCE_COMMIT');
    const actual = execFileSync('git', ['rev-parse', 'HEAD'], {cwd:root, encoding:'utf8'}).trim();
    if (actual !== expectedCommit) throw new Error('SOURCE_COMMIT_MISMATCH');
    if (execFileSync('git', ['status', '--porcelain'], {cwd:root, encoding:'utf8'}).trim()) {
        throw new Error('SOURCE_WORKING_TREE_MODIFIED');
    }
}
assertExpectedSource();
const output = path.resolve(positional[0] || path.join(root, '.codex-temp/web-pay-ftp'));
const php = process.env.PHP_BINARY || 'php';
// Check the current route dispositions before creating a partial transfer tree.
// Counts describe that inventory; an old 24/5 snapshot is not release authority.
const webStage = JSON.parse(execFileSync(process.execPath,
    [path.join(root,'web/tools/prepare-full-web-staging-audit.cjs')],
    {encoding:'utf8',windowsHide:true}));
if (webStage.schemaVersion !== 2 || webStage.scope !== 'OFFLINE_STAGING_INVENTORY_ONLY'
    || webStage.staticInventoryOk !== true || webStage.readyToActivate !== false
    || !Array.isArray(webStage.excludedEntrypoints)
    || webStage.trackedRouteDecisions !== webStage.candidates
        + webStage.unimplementedTransactional + webStage.sourcePresentNotPackaged) {
    throw new Error('WEB_ROUTE_INVENTORY_UNSAFE');
}
execFileSync(process.execPath, [path.join(__dirname, 'build-pay-dev-overlay.cjs'), output, '--require-complete'], {stdio:'inherit', windowsHide:true});
const manifest = JSON.parse(fs.readFileSync(path.join(output,'manifest.json')));
if (expectedCommit && (manifest.sourceCommit !== expectedCommit || manifest.sourceWorkingTreeModified !== false)) {
    throw new Error('PACKAGED_SOURCE_IDENTITY_MISMATCH');
}
const write = (name, value) => {
    const target = path.join(output, name);
    fs.mkdirSync(path.dirname(target), {recursive:true});
    fs.writeFileSync(target, typeof value === 'string' ? value : JSON.stringify(value,null,2)+'\n');
};
const digest = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
// Configuration is generated only from checked-in examples, never local secrets.
write('configuration/servidors-dev/pay-dev/htdocs/private/config/runtime-secrets.ini',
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
write('inventory/connections.json', {
    verifiedOnHosting:false,
    web:{host:'web-dev.prisma.cat',database:'web_dev',driver:'mysqli',configuration:'PHP process WEB_DB_*'},
    pay:{host:'pay-dev.prisma.cat',database:'sif_dev',driver:'pdo_mysql',configuration:'private/config/runtime-secrets.ini SIF_DB_*'},
    payBusinessData:{database:'web_dev',configuration:'PHP process WEB_DB_* plus SIF_LEGACY_DB_* for SIF adapters'},
    intranetBridge:{database:'intra_dev',configuration:'SIF_LEGACY_INTRANET_DB_*; verify if enabled'},
    external:{smtp:'MailSMTP smtp.gmail.com: TLS; MailSMTPComvive/MailSMTPFile prisma.cat: TLS; credentials supplied by callers, not a universal SMTP env loader',redsys:'sandbox and keys pending physical verification',aeat:'TEST transport, private certificate and evidence paths pending physical verification',carnetJove:'disabled by default; HTTPS/SOAP configuration required'},
    runtimeLoader:'SIF_* only; WEB_* and REDSYS_* in INI are ignored'
});
// The checked-in dependency inventory is historical promotion provenance.
// The transfer inventory must describe the bytes produced by THIS build.
write('inventory/dependencies.json', {
    schemaVersion:2,
    scope:'current_bundle_files_not_transitive_or_server_validation',
    sourceCommit:manifest.sourceCommit,
    sourceWorkingTreeModified:manifest.sourceWorkingTreeModified,
    codeDependenciesComplete:manifest.codeDependenciesComplete,
    historicalProvenance:'sif/config/web-pay-dependency-inventory.json (2026-10-12 snapshot, not current file hashes)',
    files:manifest.files,
    readyToActivate:false
});
const runbook = path.join(root,'documentacio/07-operacio-i-desplegaments/PAQUET-FTP-WEB-PAY-2026-10-12.md');
fs.copyFileSync(runbook,path.join(output,'INSTAL-LACIO-FTP.md'));
write('configuration/web-process.environment.example.txt', 'SIF_ENV=development\nWEB_DB_HOST=<mysql-host>\nWEB_DB_PORT=3306\nWEB_DB_NAME=web_dev\nWEB_DB_USER=<web-dev-runtime-user>\nWEB_DB_PASSWORD=<secret>\n\nApply these variables to BOTH WEB and PAY PHP processes via hosting configuration.\nDo not upload this file to a DocumentRoot. The SIF INI loader does not import WEB_*.\n');
write('inventory/physical-validation.json',{status:'PENDING_HOSTING_VERIFICATION',checks:['DocumentRoot WEB and PAY','PHP handler/environment variables/extensions','MySQL DATABASE() CURRENT_USER() and grants for each connector','SIF migration ledger names and SHA256','WEB actual schema and synthetic fixtures','private directories inaccessible over HTTP','SMTP sandbox recipients','Redsys sandbox callback/return','PDF QR custody and workers','AEAT TEST'],readyToActivate:false});
write('inventory/full-web-staging.json',{...webStage,sourceCommit:manifest.sourceCommit,
    sourceWorkingTreeModified:manifest.sourceWorkingTreeModified});
fs.copyFileSync(
    path.join(root,'documentacio/07-operacio-i-desplegaments/WEB-FTP-DB-BROWSER-ACCEPTANCE-2026-10-12.md'),
    path.join(output,'WEB-FULL-NO-GO-CHECKLIST.md'));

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
// Detect source changes while building as well as a wrong initial checkout.
assertExpectedSource();
write('bundle-integrity.json',{sourceCommit:manifest.sourceCommit,
    sourceWorkingTreeModified:manifest.sourceWorkingTreeModified,
    files:all.sort((a,b)=>a.path.localeCompare(b.path)),readyToActivate:false});
console.log(JSON.stringify({output,sourceCommit:manifest.sourceCommit,
    sourceWorkingTreeModified:manifest.sourceWorkingTreeModified,files:all.length,
    migrations:manifest.files.filter(f=>f.source.startsWith('sif/database/migrations/')).length,
    codeDependenciesComplete:manifest.codeDependenciesComplete,
    fullWebCodeComplete:webStage.fullWebCodeComplete,
    excludedEntrypoints:webStage.excludedEntrypoints,readyToActivate:false}));
