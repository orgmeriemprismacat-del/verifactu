// Optional DEV transfer package, generated from web/ and sif/ only.
// FileZilla is one possible transfer client, not a runtime dependency.
// No network, DB, secrets or activation.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');

// The operator guide is part of the deliverable, not an unchecked late copy.
// Validate before creating output, and copy the SAME bytes that were checked.
const releaseGuideSource = 'documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md';
const releaseGuidePath = path.join(root, releaseGuideSource);
const releaseGuideStat = fs.lstatSync(releaseGuidePath);
if (!releaseGuideStat.isFile() || releaseGuideStat.isSymbolicLink()
    || !fs.realpathSync(releaseGuidePath).startsWith(fs.realpathSync(root) + path.sep)) {
    throw new Error('Release guide must be a regular file inside the repository');
}
const releaseGuideBytes = fs.readFileSync(releaseGuidePath);
const releaseGuideText = new TextDecoder('utf-8', {fatal:true}).decode(releaseGuideBytes);
if (!releaseGuideText.trim()) throw new Error('Release guide is empty');
const conflictMarker = /^(?:\uFEFF)?[ \t]*(?:<{7,}(?:[ \t].*)?|\|{7,}(?:[ \t].*)?|={7,}[ \t]*|>{7,}(?:[ \t].*)?)\r?$/m;
const conflict = conflictMarker.exec(releaseGuideText);
if (conflict) {
    const line = releaseGuideText.slice(0, conflict.index).split('\n').length;
    throw new Error('Unresolved merge marker in release guide: ' + releaseGuideSource + ':' + line);
}
const releaseGuide = {source:releaseGuideSource, destination:'LLEGIU-ABANS-DE-PUJAR.md',
    sha256:crypto.createHash('sha256').update(releaseGuideBytes).digest('hex')};
// Keep the current owner's PAY/WEB inventory intact. UC091 adds only reviewed files.
const manifest = require('../config/uc053-runtime-manifest.cjs')
    .extend(require('../config/uc091-runtime-manifest.cjs')
        .extend(require('../config/pay-domain-deployment.json')));
const dependencies = require('../config/pay-web-dependencies.json');
// Keep the existing canonical WEB/PAY packaging and PAY-only boundaries.
// This flag adds the approved WEB-DEV public/private layout as an opt-in
// until its full route/runtime tests and coordinated release validation pass.
const webPublicLayout = process.argv.includes('--web-public-layout');
const webLayout = webPublicLayout
    ? require('../../web/tools/audit-public-private-layout.cjs') : null;
// Refuse to package a stale manifest when SIF adds runtime PHP or SQL.
// Files under tools/ and tests/ are intentionally not published automatically.
const declaredSifFiles = new Set(manifest.sifFiles);
if (declaredSifFiles.size !== manifest.sifFiles.length) {
    throw new Error('Duplicate SIF release manifest entries');
}
function listRuntimeFiles(relativeRoot, extensions) {
    const found = [];
    const rootPath = path.join(root, 'sif', relativeRoot);
    function walk(directory) {
        for (const entry of fs.readdirSync(directory, {withFileTypes:true})) {
            const full = path.join(directory, entry.name);
            if (entry.isSymbolicLink()) throw new Error('Runtime source symlink: ' + full);
            if (entry.isDirectory()) walk(full);
            else if (entry.isFile() && extensions.some(ext => entry.name.endsWith(ext))) {
                found.push(path.relative(path.join(root, 'sif'), full).split(path.sep).join('/'));
            }
        }
    }
    walk(rootPath);
    return found;
}
const undeclaredRuntime = [
    ...listRuntimeFiles('src', ['.php']),
    ...listRuntimeFiles('public/api', ['.php']),
    ...listRuntimeFiles('database/migrations', ['.sql']),
].filter(file => !declaredSifFiles.has(file)).sort();
if (undeclaredRuntime.length) {
    throw new Error('FTP manifest missing SIF runtime: ' + undeclaredRuntime.join(', '));
}

const output = path.resolve(process.argv[2] || path.join(root,'.codex-temp/pay-dev-overlay'));
const revision = spawnSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8',windowsHide:true});
const sourceCommit = revision.status === 0 ? revision.stdout.trim() : null;
const status = spawnSync('git',['status','--porcelain'],{cwd:root,encoding:'utf8',windowsHide:true});
const sourceWorkingTreeModified = status.status !== 0 || status.stdout.trim() !== '';
if (fs.existsSync(output)) throw new Error('Output already exists; use a fresh directory.');
const files = [];
const destinations = new Set();
function copy(source, destination, compiledBytes = null) {
    const versionedMigration = /^sif\/database\/migrations\/\d{4}_\d{2}_\d{2}_\d+_[A-Za-z0-9_]+\.sql$/.test(source);
    if (!/^(web|sif)\//.test(source) || source.includes('..')
        || /(?:^|\/)(?:private|secrets|tests|\.git)(?:\/|$)/.test(source)
        || ((/^(?:sif|web)\/database\//.test(source) || /\.sql$/i.test(source)) && !versionedMigration)
        || /(?:runtime-secrets\.ini|parametres[-_]connexio|\.env|\.(?:pem|key|p12|pfx))$/i.test(source)) {
        throw new Error('Source outside the code-only allowlist: ' + source);
    }
    const sourcePath = path.join(root,source);
    if (fs.lstatSync(sourcePath).isSymbolicLink()
        || !fs.realpathSync(sourcePath).startsWith(root + path.sep)) {
        throw new Error('Source must be a regular file inside the repository: ' + source);
    }
    if (destinations.has(destination)) throw new Error('Duplicate release destination: ' + destination);
    destinations.add(destination);
    if (compiledBytes !== null && !Buffer.isBuffer(compiledBytes)) {
        throw new Error('Compiled WEB PHP must be an exact Buffer');
    }
    const bytes = compiledBytes === null ? fs.readFileSync(sourcePath) : compiledBytes;
    const target = path.join(output,destination);
    fs.mkdirSync(path.dirname(target),{recursive:true});
    fs.writeFileSync(target,bytes);
    files.push({source,destination,sha256:crypto.createHash('sha256').update(bytes).digest('hex')});
}
// PACK receipt consultation is a PAY-session boundary. Its declared sources
// may also appear in the broad WEB manifests; never promote these particular
// handlers/helpers into the public WEB destination while completing the bundle.
const packReturnFiles = [
    'inc/PayPackReturnContext.php',
    'inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php',
    'js1619773569/pay-pack-return.js',
    'respostaPagamentPack.php',
];
const privatePackReturnDependencies = new Set(packReturnFiles);
// GRUP status and return capabilities are PAY-session-only: never place in WEB public.
const privateGroupReturnDependencies = new Set([
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
]);
// The canonical PHP compiler uses PHP's tokenizer, not fragile regexes.
function compileRealWebEntrypoint(relativePath) {
    const sourcePath = path.join(root, 'web', relativePath);
    const source = fs.readFileSync(sourcePath);
    const process = spawnSync(process.env.PHP_BINARY || 'php',
        [path.join(root,'web/tools/compile-web-public-entry.php'),relativePath],
        {cwd:root,input:source,encoding:null,windowsHide:true,
            maxBuffer:6 * 1024 * 1024,timeout:30000});
    if (process.error || process.status !== 0 || !Buffer.isBuffer(process.stdout)
        || process.stdout.length < source.length) {
        throw new Error('WEB real public PHP compiler rejected ' + relativePath);
    }
    return process.stdout;
}
// Web layout adapts the physical deployment without moving the canonical
// web/ sources: an endpoint executes from app/<same-relative-path>, so old
// __DIR__, dirname(__DIR__) and relative includes preserve their behavior.
// Only audited entrypoint wrappers and static resources are HTTP-visible.
function copyWebRuntime(file) {
    if (!webPublicLayout) {
        copySharedWebRuntime(file, 'web-dev/htdocs/' + file);
        return;
    }
    if (file === '.htaccess') return; // replaced by reviewed public/.htaccess
    const disposition = webLayout.classify(file);
    if (disposition.target === null
        || disposition.kind === 'UNCLASSIFIED'
        || disposition.kind === 'REPOSITORY_ONLY') {
        throw new Error('WEB public/private disposition not approved: ' + file);
    }
    if (disposition.kind === 'PUBLIC_HTTP_REVIEW') {
        // Publish the compiled REAL PHP page, with private magic-path bindings.
        // Keep the canonical byte-exact source privately for legacy includes.
        if (!file.endsWith('.php')) {
            throw new Error('Unsafe non-PHP WEB entrypoint: ' + file);
        }
        copySharedWebRuntime(file, 'web-dev/htdocs/app/' + file);
        copy('web/' + file, 'web-dev/htdocs/public/' + file,
            compileRealWebEntrypoint(file));
    } else {
        copySharedWebRuntime(file, 'web-dev/htdocs/' + disposition.target);
    }
}
for (const file of manifest.sifFiles) copy('sif/'+file,'pay-dev/htdocs/'+file);
if (webPublicLayout) {
    // Original WEB .htaccess remains intact for legacy/PAY consumers.
    copy('web/public/.htaccess','web-dev/htdocs/public/.htaccess');
    copy('web/app/WebPublicBootstrap.php',
        'web-dev/htdocs/app/WebPublicBootstrap.php');
}
for (const file of manifest.webFiles) {
    // The private PAY copy never becomes a public DocumentRoot.
    if (file !== '.htaccess') copy('web/'+file,'pay-dev/htdocs/private/checkout-release/'+file);
    if (!privatePackReturnDependencies.has(file) && !privateGroupReturnDependencies.has(file)) {
        copyWebRuntime(file);
    }
}
const privateCourseDependencies = new Set(['CourseCheckoutToken.php','CourseCheckoutPostGuard.php','SifRedsysCourseIntentClient.php','inc/JasomNovicePaymentGate.php']);
// A reviewed WEB helper may belong to both the catalog and PAY runtime
// inventories. Reuse only the SAME canonical source/destination pair; the
// strict copy() collision guard remains in force for every other collision.
function copySharedWebRuntime(file, destination) {
    const source = 'web/' + file;
    const existing = files.find(item => item.destination === destination);
    if (existing) {
        if (existing.source !== source) throw new Error('Different sources share release destination: ' + destination);
        return;
    }
    copy(source, destination);
}
for (const file of manifest.webRuntimeFiles || []) {
    copySharedWebRuntime(file,'pay-dev/htdocs/private/checkout-release/'+file);
    if (!privateCourseDependencies.has(file) && !privatePackReturnDependencies.has(file)
        && !privateGroupReturnDependencies.has(file)) {
        copyWebRuntime(file);
    }
}
copy('sif/config/pay-domain.development.runtime-secrets.example.ini','configuration/pay-domain.development.runtime-secrets.example.ini');
const payPrefix = 'pay-dev/htdocs/private/checkout-release/';
// Reviewed CURS return dependencies are PAY-only, never public WEB handlers.
// Keep the broad legacy manifest unchanged; final package hashes include this explicit delta.
const courseReturnFiles = [
    'inc/PayCourseReturnContext.php', 'inc/PayCourseStatusClient.php',
    'ajax/consultar_estat_pagament_curs.php', 'js1619773569/pay-course-return.js',
];
for (const file of courseReturnFiles) {
    if (!dependencies.includes(file)) throw new Error('Missing declared return dependency: ' + file);
    if (!destinations.has(payPrefix + file)) copy('web/' + file, payPrefix + file);
}
// Reviewed GRUP return is a PAY-only read path. It must not be copied as
// public web-dev AJAX/JS: only the server-side checkout on PAY may query SIF.
const groupReturnFiles = [
    'inc/GroupedPaymentAccessToken.php',
    'inc/GroupedPaymentLegacyCompatibility.php',
    'inc/GroupedPaymentTokenPolicy.php',
    'inc/RedsysGroupIntentSourceIdGuard.php',
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
];
for (const file of groupReturnFiles) {
    if (!dependencies.includes(file)) throw new Error('Missing declared group return dependency: ' + file);
    if (!destinations.has(payPrefix + file)) copy('web/' + file, payPrefix + file);
}
for (const file of packReturnFiles) {
    if (!dependencies.includes(file)) throw new Error('Missing declared PACK return dependency: ' + file);
    if (!destinations.has(payPrefix + file)) copy('web/' + file, payPrefix + file);
}
// Defense in depth against future broad-manifest promotion of sensitive GRUP readers.
for (const file of privateGroupReturnDependencies) {
    if (destinations.has('web-dev/htdocs/' + file)
        || destinations.has('pay-dev/htdocs/public/' + file)) {
        throw new Error('PAY GRUP return was copied outside private checkout: ' + file);
    }
}
const delivered = new Set(files.filter(file => file.destination.startsWith(payPrefix))
    .map(file => file.destination.slice(payPrefix.length)));
const missingRuntimeDependencies = dependencies.filter(file => !delivered.has(file));
fs.writeFileSync(path.join(output,payPrefix,'release-manifest.json'),JSON.stringify({
    environment:'development',files:files.filter(file=>file.destination.startsWith(payPrefix))
        .map(file=>({path:file.destination.slice(payPrefix.length),sha256:file.sha256}))
},null,2)+'\n');
let dependencyReport = null;
let coreReport = null;
if (process.argv.includes('--require-complete')) {
    const result = spawnSync(process.env.PHP_BINARY || 'php',
        [path.join(output,'pay-dev/htdocs/scripts/inspect-web-pay-release.php'),path.join(output,payPrefix)],
        {encoding:'utf8',windowsHide:true});
    if (result.error || !result.stdout) {
        dependencyReport = {code_dependencies_complete:false,error:'PHP_DEPENDENCY_INSPECTOR_NOT_AVAILABLE'};
    } else {
        try { dependencyReport = JSON.parse(result.stdout); }
        catch { dependencyReport = {code_dependencies_complete:false,error:'INVALID_DEPENDENCY_INSPECTION_RESULT'}; }
    }
    // A successful JSON claim never overrides a failed/killed inspector process.
    if (result.error || result.status !== 0) {
        dependencyReport = {...dependencyReport, code_dependencies_complete:false,
            inspector_execution_failed:true, inspector_exit_code:result.status,
            inspector_signal:result.signal || null};
    }
    fs.writeFileSync(path.join(output,'dependency-report.json'),JSON.stringify(dependencyReport,null,2)+'\n');
    const core = spawnSync(process.env.PHP_BINARY || 'php',
        [path.join(output,'pay-dev/htdocs/scripts/inspect-sif-code-release.php'),path.join(output,'pay-dev/htdocs')],
        {encoding:'utf8',windowsHide:true});
    try { coreReport = core.error ? null : JSON.parse(core.stdout); } catch { coreReport = null; }
    if (core.error || core.status !== 0) {
        coreReport = {...coreReport, code_dependencies_complete:false,
            inspector_execution_failed:true, inspector_exit_code:core.status,
            inspector_signal:core.signal || null};
    }
    fs.writeFileSync(path.join(output,'sif-code-report.json'),JSON.stringify(coreReport,null,2)+'\n');
}
fs.writeFileSync(path.join(output,'manifest.json'),JSON.stringify({
    environment:'development',hosts:['pay-dev.prisma.cat','web-dev.prisma.cat'],
    sourceCommit,
    sourceWorkingTreeModified,
    kind:manifest.kind || 'overlay_requires_existing_reviewed_release',readyToActivate:false,
    webPublicLayoutSelected:webPublicLayout,
    webDocumentRoot:webPublicLayout ? 'web-dev/htdocs/public' : 'web-dev/htdocs',
    webPublicEntrypointAdapterStaged:webPublicLayout,
    webRuntimePathsVerified:false,
    webLayoutHostingVerified:false,
    dependencyInventoryScope:'minimum_files_only_not_transitive_or_server_validation',
    codeDependenciesComplete:missingRuntimeDependencies.length === 0
        && dependencyReport?.code_dependencies_complete === true && coreReport?.code_dependencies_complete === true,
    missingRuntimeDependencies,files,releaseGuide
},null,2)+'\n');
fs.writeFileSync(path.join(output,releaseGuide.destination),releaseGuideBytes);
console.log(JSON.stringify({output,files:files.length,readyToActivate:false,containsSecrets:false,
    missingRuntimeDependencies}));
if (process.argv.includes('--require-complete') && (missingRuntimeDependencies.length !== 0
    || dependencyReport?.code_dependencies_complete !== true || coreReport?.code_dependencies_complete !== true)) process.exitCode = 1;
