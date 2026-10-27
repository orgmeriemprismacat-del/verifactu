'use strict';

// UC049 scoped runtime inventories. Read-only: no release/flag/package changes.
// Default reports missing inventory entries; --strict makes them blocking.
// The Intranet manifest is additive and cannot certify its common UC001 release.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const argv = process.argv.slice(2);
if (argv.length > 1 || argv.some((arg) => arg !== '--strict')) {
    console.error('Usage: node uc049-preview-manifest-readonly.cjs [--strict]');
    process.exit(2);
}
const strict = argv.includes('--strict');
const requiredPay = [
    'src/Service/InternalInvoiceIssueScopeResolver.php',
    'src/Service/InternalInvoiceScopeResolver.php',
    'src/Service/Uc049InvoiceMailScope.php',
    'src/Service/Uc049InvoiceEmailPreflight.php',
    'src/Service/Uc049InvoiceMailInspectionService.php',
    'src/Service/Uc049PreviewRequest.php',
    'src/Service/Uc049PreviewAuditService.php',
    'src/Service/Uc049FiscalContactEvidenceReader.php',
    'src/Service/Uc049FiscalAttachmentRecipientGuard.php',
    'src/Service/Uc049FiscalMailRecipientResolver.php',
    'src/Service/Uc049FiscalInvoiceMailTemplate.php',
    'src/Service/Uc049DevQaInvoiceMailTemplate.php',
    'src/Service/Uc049DevQaInvoiceMailComposer.php',
    'src/Service/Uc049DevQaSendRequest.php',
    'src/Service/Uc049DevQaSendService.php',
    'src/Service/Uc049QaDeliveryStatusService.php',
    'src/Service/Uc049QaCancellationService.php',
    'src/Service/Uc049PreviewSummaryPolicy.php',
    'src/Service/NotificationMailComposer.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'scripts/run-payment-notifications.php',
    'scripts/inspect-uc049-invoice-email.php',
    'public/api/notifications/uc049-preview.php',
    'public/api/notifications/uc049-preview-fiscal.php',
    'public/api/notifications/uc049-send-dev.php',
    'public/api/notifications/uc049-send-fiscal.php',
    'public/api/notifications/uc049-status-dev.php',
    'public/api/notifications/uc049-status-fiscal.php',
    'public/api/notifications/uc049-cancel-dev.php',
    'public/api/notifications/uc049-cancel-fiscal.php',
];
const requiredIntranet = [
    'SifInternalApiClient.php',
    'Uc001InvoicePageCutoverGate.php',
    'Uc049InvoiceMailPageConfig.php',
    'Uc049InvoiceMailPreview.php',
    'ajax/alumnes/sifUc049InvoiceCancel.php',
    'ajax/alumnes/sifUc049InvoicePreview.php',
    'ajax/alumnes/sifUc049InvoiceSend.php',
    'ajax/alumnes/sifUc049InvoiceStatus.php',
    'ajax/alumnes/sifUc049QaCancel.php',
    'ajax/alumnes/sifUc049QaPreview.php',
    'ajax/alumnes/sifUc049QaSend.php',
    'ajax/alumnes/sifUc049QaStatus.php',
    'alumnes-factura.php',
    'config/uc049-invoice-mail-deployment.json',
    'css/uc049-invoice-mail.css',
    'js/uc049-invoice-mail.js',
];

function fail(message) {
    console.error('FAIL UC049: ' + message);
    process.exit(1);
}
function readJson(relative) {
    try { return JSON.parse(fs.readFileSync(path.join(root, relative), 'utf8')); }
    catch { fail('missing or invalid JSON inventory ' + relative); }
}
function validPath(value) {
    return typeof value === 'string' && value !== '' && !value.includes('\\')
        && !path.posix.isAbsolute(value) && path.posix.normalize(value) === value
        && !value.split('/').includes('..');
}
function validatePaths(entries, label) {
    if (!Array.isArray(entries) || entries.length === 0 || entries.some((p) => !validPath(p))) {
        fail(label + ' path schema is invalid');
    }
    if (new Set(entries).size !== entries.length) fail(label + ' has duplicate entries');
    return new Set(entries);
}
let missingEntries = 0;
function inspectManifest(entries, required, channel) {
    const paths = validatePaths(entries, channel + ' manifest');
    for (const p of required) {
        if (!fs.existsSync(path.join(root, channel, p))) {
            fail('required runtime file not in canonical ' + channel + '/: ' + p);
        }
    }
    const missing = required.filter((p) => !paths.has(p));
    missingEntries += missing.length;
    if (missing.length) {
        console.warn('NO-GO UC049 ' + channel + ' manifest: ' + missing.length + ' runtime paths absent');
        for (const p of missing) console.warn('  - ' + p);
    } else {
        console.log('PASS UC049 ' + channel + ' runtime inventory: ' + required.length + '/' + required.length);
    }
}

const pay = readJson('sif/config/pay-domain-deployment.json');
inspectManifest(pay.sifFiles, requiredPay, 'sif');
const intranet = readJson('intranet/config/uc049-invoice-mail-deployment.json');
if (intranet.schemaVersion !== 1 || intranet.useCase !== 'UC-049'
    || intranet.kind !== 'additive_intranet_invoice_mail_extension'
    || intranet.sourceRoot !== 'intranet' || intranet.standalone !== false
    || intranet.completeIntranetRelease !== false || intranet.safeToDeploy !== false
    || intranet.payManifest !== 'sif/config/pay-domain-deployment.json'
    || JSON.stringify(intranet.deliveryScopes) !== JSON.stringify(['CONFIRMED_FISCAL_CONTACT', 'DEV_QA_REDIRECT_ONLY'])
    || intranet.privateEnvironment?.source !== 'SIF_ENV'
    || intranet.privateEnvironment?.qaEnvironment !== 'development'
    || intranet.privateEnvironment?.testTransportAllowed !== false
    || intranet.privateEnvironment?.developmentRedirectRequired !== true
    || intranet.privateEnvironment?.uc005FeatureFlagRequired !== false
    || !Array.isArray(intranet.releasePrerequisites) || intranet.releasePrerequisites.length < 1) {
    fail('Intranet extension must preserve additive scope, private environment and explicit release prerequisites');
}
inspectManifest(intranet.intranetFiles, requiredIntranet, 'intranet');
const common = validatePaths(intranet.requiredExistingFiles, 'Intranet common prerequisites');
for (const p of ['LegacyInvoiceReadContext.php', 'LegacyInvoiceMutationAuthorization.php',
    'SifAuthenticatedActor.php', 'SifRectificationAccess.php',
    'inc/comprovarSessio.php', 'js/alumnes-factura.js', 'js/uc001-read-ui.js']) {
    if (!common.has(p)) fail('common dependency absent from additive manifest: ' + p);
}
const shared = validatePaths(intranet.reviewedSharedFiles, 'Intranet reviewed shared files');
for (const p of ['SifInternalApiClient.php', 'Uc001InvoicePageCutoverGate.php', 'alumnes-factura.php']) {
    if (!shared.has(p) || !intranet.intranetFiles.includes(p)) fail('reviewed common file not packaged: ' + p);
}
if (!Array.isArray(intranet.privateSettingsToReview)
    || !intranet.privateSettingsToReview.includes('SIF_INVOICE_ISSUE_WRITE_ROLES')
    || !intranet.privateSettingsToReview.includes('SIF_INVOICE_FULL_READ_ROLES')
    || !intranet.privateSettingsToReview.includes('SIF_DEV_SMTP_TEST_RECIPIENT')) {
    fail('existing read/write roles and DEV redirect must be declared as private prerequisites');
}
if (intranet.intranetFiles.some((p) => p.startsWith('tests/'))) {
    fail('test fixtures must not be deployed as Intranet runtime');
}

// A newly added UC049 offline test must not silently miss the native CI runner.
// Parse only the explicit path arrays; never import or execute the aggregate.
const runner = fs.readFileSync(path.join(root, 'sif/tests/run-uc049-offline-suite.cjs'), 'utf8');
function runnerPaths(name) {
    const block = runner.match(new RegExp('const ' + name + ' = \\[([\\s\\S]*?)\\];'));
    if (!block) fail('runner array absent: ' + name);
    return validatePaths([...block[1].matchAll(/'([^']+)'/g)].map((m) => m[1]), 'runner ' + name);
}
const phpTests = runnerPaths('phpTests');
const nodeTests = runnerPaths('nodeTests');
const phpSources = runnerPaths('phpSources');
const nodeSources = runnerPaths('nodeSources');
const discovered = [
    ...fs.readdirSync(path.join(root, 'sif/tests')).filter((p) => /^run-uc049-.*\.php$/.test(p)).map((p) => 'sif/tests/' + p),
    ...fs.readdirSync(path.join(root, 'sif/tests/Contract')).filter((p) => /^uc049-.*\.cjs$/.test(p)).map((p) => 'sif/tests/Contract/' + p),
    ...fs.readdirSync(path.join(root, 'intranet/tests')).filter((p) => /^uc049-.*\.(?:php|cjs)$/.test(p)).map((p) => 'intranet/tests/' + p),
    'intranet/tests/test-uc001-invoice-page-cutover.php',
];
for (const p of discovered) {
    if (!(p.endsWith('.php') ? phpTests : nodeTests).has(p)) fail('native runner omits test: ' + p);
}
for (const p of [...phpTests, ...nodeTests, ...phpSources, ...nodeSources]) {
    if (!fs.existsSync(path.join(root, p))) fail('runner references missing canonical file: ' + p);
}
for (const p of [...requiredPay.map((p) => 'sif/' + p), ...requiredIntranet.map((p) => 'intranet/' + p)]) {
    if (p.endsWith('.php') && !phpSources.has(p)) fail('native lint omits scoped runtime: ' + p);
    if (p.endsWith('.js') && !nodeSources.has(p)) fail('Node syntax check omits UI runtime: ' + p);
}
console.log('PASS UC049 native runner inventory: ' + phpTests.size + ' PHP + ' + nodeTests.size + ' Node tests');
console.log('UC049 inventories checked read-only; common UC001 release, hosting and transport remain separate.');
if (strict && missingEntries !== 0) process.exit(1);
