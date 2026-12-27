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
const webLayout = require('../../web/tools/audit-public-private-layout.cjs');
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

// Mandatory offline syntax gate for EVERY SIF PHP file in the FTP inventory.
// Stop before creating/copying any transfer package. A missing PHP executable
// is a blocked release, not a reason to skip the check.
const sifPhpFiles = manifest.sifFiles.filter(file => file.endsWith('.php'))
    .map(file => 'sif/' + file);
const syntaxGate = spawnSync(process.env.PHP_BINARY || 'php', [
    path.join(root, 'sif/tools/validate-release-php-syntax.php'),
], {
    cwd:root, input:JSON.stringify(sifPhpFiles), encoding:'utf8',
    windowsHide:true, maxBuffer:1024*1024,
});
if (syntaxGate.error || syntaxGate.status !== 0) {
    const stderr = (syntaxGate.stderr || '').trim();
    // Only validator-generated fixed codes and safe repository paths escape.
    const parts = stderr.split(' ');
    const allowedCode = ['PAY_DEV_PHP_SYNTAX_INVALID',
        'PAY_DEV_PHP_SOURCE_UNAVAILABLE', 'PAY_DEV_PHP_SOURCE_UNREADABLE'];
    const safe = (stderr === 'PAY_DEV_PHP_SYNTAX_GATE_FAILED'
        || (parts.length === 2 && allowedCode.includes(parts[0])
            && sifPhpFiles.includes(parts[1])))
        ? stderr : 'PAY_DEV_PHP_SYNTAX_GATE_UNAVAILABLE';
    throw new Error('PAY-DEV bundle blocked by PHP syntax validation: ' + safe);
}
let syntaxReport;
try { syntaxReport = JSON.parse(syntaxGate.stdout); }
catch { throw new Error('PAY-DEV bundle blocked by invalid PHP syntax gate result'); }
if (syntaxReport.ok !== true || syntaxReport.checked !== sifPhpFiles.length) {
    throw new Error('PAY-DEV bundle blocked: incomplete PHP syntax validation');
}

const output = path.resolve(process.argv[2] || path.join(root,'.codex-temp/pay-dev-overlay'));
// This gate describes source-literal resources only. Dynamic/CMS resources and
// hosting readiness remain independent, even when every literal is present.
const webAssetReport = require('../../web/tools/inspect-public-assets.cjs').inspect(path.join(root, 'web'));
if (webAssetReport?.ok !== true || !Array.isArray(webAssetReport.missingPaths)
    || !Array.isArray(webAssetReport.presentPaths)
    || webAssetReport.complete !== (webAssetReport.missingPaths.length === 0)
    || webAssetReport.scope !== 'STATIC_PUBLIC_LITERAL_ASSETS_ONLY'
    || webAssetReport.dynamicAssetsVerified !== false) {
    throw new Error('Invalid static WEB public resource inspection');
}
if (process.argv.includes('--require-public-assets') && !webAssetReport.complete) {
    throw new Error('Missing literal WEB public resources: ' + webAssetReport.missingPaths.join(', '));
}
const webAssetReportBytes = Buffer.from(JSON.stringify(webAssetReport,null,2)+'\n');
const webAssetReportSha256 = crypto.createHash('sha256').update(webAssetReportBytes).digest('hex');
// A closed PHP include graph does not supply the legacy newsletter confirmation
// source. Record its absence independently; never create a fake handler.
const webIntegrationReport = require('../../web/tools/inspect-web-runtime-integrations.cjs')
    .inspect(path.join(root, 'web'));
if (webIntegrationReport?.ok !== true
    || webIntegrationReport.scope !== 'LOCAL_INTEGRATION_SOURCE_PRESENCE_ONLY'
    || !Array.isArray(webIntegrationReport.missingSources)
    || webIntegrationReport.complete !== (webIntegrationReport.missingSources.length === 0)
    || webIntegrationReport.newsletterConfirmation?.handlerSemanticsVerified !== false
    || webIntegrationReport.newsletterConfirmation?.subscriptionConfirmed !== false) {
    throw new Error('Invalid WEB runtime integration source inspection');
}
if (process.argv.includes('--require-integration-sources') && !webIntegrationReport.complete) {
    throw new Error('Missing WEB runtime integration source: ' + webIntegrationReport.missingSources.join(', '));
}
const webIntegrationReportBytes = Buffer.from(JSON.stringify(webIntegrationReport,null,2)+'\n');
const webIntegrationReportSha256 = crypto.createHash('sha256').update(webIntegrationReportBytes).digest('hex');
const revision = spawnSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8',windowsHide:true});
const sourceCommit = revision.status === 0 ? revision.stdout.trim() : null;
const status = spawnSync('git',['status','--porcelain'],{cwd:root,encoding:'utf8',windowsHide:true});
const sourceWorkingTreeModified = status.status !== 0 || status.stdout.trim() !== '';
if (fs.existsSync(output)) throw new Error('Output already exists; use a fresh directory.');
const files = [];
const destinations = new Set();
// These canonical migration filenames predate the numeric sequence naming
// convention; renaming them would break the immutable migration ledger.
const historicalMigration = new Set([
    'sif/database/migrations/2026_12_12_pending_refund_2178.sql',
    'sif/database/migrations/2026_12_14_course_payer_v2.sql',
    'sif/database/migrations/2026_12_18_course_payer_events.sql',
    'sif/database/migrations/2026_12_20_course_payer_withdrawal.sql',
    'sif/database/migrations/2026_12_27_uc071_multi_fiscal_effect_document.sql',
]);
function copy(source, destination) {
    // The manifest's logical paths are also PAY's private checkout contract.
    // Read each file from its single, physically separated WEB source.
    if (source.startsWith('web/')) source = 'web/' + webLayout.sourcePath(source.slice(4));
    const versionedMigration = historicalMigration.has(source)
        || /^sif\/database\/migrations\/\d{4}_\d{2}_\d{2}_\d+_[A-Za-z0-9_]+\.sql$/.test(source);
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
    const bytes = fs.readFileSync(sourcePath);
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
const privateGiftReturnDependencies = new Set([
    'inc/PayGiftReturnContext.php', 'inc/PayGiftStatusClient.php',
    'ajax/consultar_estat_pagament_regal.php', 'js1619773569/pay-gift-return.js',
]);
// GRUP status and return capabilities are PAY-session-only: never place in WEB public.
const privateGroupReturnDependencies = new Set([
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
]);
// UC-088 receipt capabilities are scoped to the PAY host/session as well.
// Keep the shared recipient checkout classes in WEB; only these HTTP/JS
// consumers belong exclusively to PAY's existing private checkout.
const privateRecipientReturnDependencies = new Set([
    'ajax/consultar_estat_pagament_receptor.php',
    'respostaPagamentReceptor.php',
    'js1619773569/pay-recipient-return.js',
]);
// WEB copies the real implementations from the canonical public/app/vendor
// tree. PAY retains its existing flat private checkout contract, using the
// same source bytes and the private layout helper's explicit flat fallback.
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
    copySharedWebRuntime(file, 'web-dev/htdocs/' + disposition.target);
}
for (const file of manifest.sifFiles) copy('sif/'+file,'pay-dev/htdocs/'+file);
if (webPublicLayout) {
    // Original WEB .htaccess remains intact for legacy/PAY consumers.
    copy('web/public/.htaccess','web-dev/htdocs/public/.htaccess');
}
for (const file of manifest.webFiles) {
    // The private PAY copy never becomes a public DocumentRoot.
    if (file !== '.htaccess') copy('web/'+file,'pay-dev/htdocs/private/checkout-release/'+file);
    if (!privatePackReturnDependencies.has(file) && !privateGroupReturnDependencies.has(file)
        && !privateRecipientReturnDependencies.has(file) && !privateGiftReturnDependencies.has(file)) {
        copyWebRuntime(file);
    }
}
const privateCourseDependencies = new Set(['CourseCheckoutToken.php','CourseCheckoutPostGuard.php','SifRedsysCourseIntentClient.php','inc/JasomNovicePaymentGate.php']);
// A reviewed WEB helper may belong to both the catalog and PAY runtime
// inventories. Reuse only the SAME canonical source/destination pair; the
// strict copy() collision guard remains in force for every other collision.
function copySharedWebRuntime(file, destination) {
    const source = 'web/' + webLayout.sourcePath(file);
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
        && !privateGroupReturnDependencies.has(file) && !privateRecipientReturnDependencies.has(file) && !privateGiftReturnDependencies.has(file)) {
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
for (const file of privateGiftReturnDependencies) {
    if (!dependencies.includes(file)) throw new Error('Missing declared REGAL return dependency: ' + file);
    if (!destinations.has(payPrefix + file)) copy('web/' + file, payPrefix + file);
}
for (const file of privateRecipientReturnDependencies) {
    if ((manifest.webFiles.includes(file) || (manifest.webRuntimeFiles || []).includes(file))
        && !destinations.has(payPrefix + file)) {
        throw new Error('Missing private PAY recipient return consumer: ' + file);
    }
}
// Defense in depth for both WEB layouts, even after future manifest changes.
for (const file of new Set([...privatePackReturnDependencies,
    ...privateGroupReturnDependencies, ...privateRecipientReturnDependencies, ...privateGiftReturnDependencies,
    ...courseReturnFiles])) {
    if (destinations.has('web-dev/htdocs/' + file)
        || destinations.has('web-dev/htdocs/public/' + file)
        || destinations.has('web-dev/htdocs/app/' + file)
        || destinations.has('pay-dev/htdocs/public/' + file)) {
        throw new Error('PAY return was copied outside private checkout: ' + file);
    }
}
const delivered = new Set(files.filter(file => file.destination.startsWith(payPrefix))
    .map(file => file.destination.slice(payPrefix.length)));
const missingRuntimeDependencies = dependencies.filter(file => !delivered.has(file));
// Store the single inspected snapshot outside both host-transfer trees.
fs.writeFileSync(path.join(output,'web-public-assets-report.json'),webAssetReportBytes);
fs.writeFileSync(path.join(output,'web-runtime-integrations-report.json'),webIntegrationReportBytes);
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
    webPublicEntrypointAdapterStaged:false,
    webPublicImplementationsStaged:webPublicLayout,
    webRuntimePathsVerified:false,
    webLayoutHostingVerified:false,
    webPublicAssetsComplete:webAssetReport.complete,
    webMissingPublicAssetPaths:webAssetReport.missingPaths,
    webPublicAssetScope:webAssetReport.scope,
    webPublicAssetsReportSha256:webAssetReportSha256,
    webDynamicAssetsVerified:false,
    webIntegrationSourcesComplete:webIntegrationReport.complete,
    webMissingIntegrationSources:webIntegrationReport.missingSources,
    webIntegrationSourceScope:webIntegrationReport.scope,
    webIntegrationSourcesReportSha256:webIntegrationReportSha256,
    webNewsletterConfirmationSemanticsVerified:false,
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
