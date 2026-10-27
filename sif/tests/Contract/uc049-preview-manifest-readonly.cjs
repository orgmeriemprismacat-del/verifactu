'use strict';

// UC-049 PAY deployment inventory, never modifies manifest or release.
// Default reports missing paths as NO-GO but exits 0 so the owner of the
// shared release manifest can add them during authorized consolidation.
// --strict is an explicit release-blocking check to use AFTER that promotion.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const argv = process.argv.slice(2);
if (argv.length > 1 || argv.some((arg) => arg !== '--strict')) {
    console.error('Usage: node uc049-preview-manifest-readonly.cjs [--strict]');
    process.exit(2);
}
const strict = argv.includes('--strict');
const required = [
    'src/Service/Uc049InvoiceEmailPreflight.php',
    'src/Service/Uc049InvoiceMailInspectionService.php',
    'src/Service/Uc049PreviewRequest.php',
    'src/Service/Uc049PreviewAuditService.php',
    'src/Service/Uc049FiscalContactEvidenceReader.php',
    'src/Service/Uc049FiscalAttachmentRecipientGuard.php',
    'src/Service/Uc049QaDeliveryStatusService.php',
    'public/api/notifications/uc049-status-dev.php',
    'src/Service/Uc049PreviewSummaryPolicy.php',
    'scripts/inspect-uc049-invoice-email.php',
    'public/api/notifications/uc049-preview.php',
];
const manifest = JSON.parse(fs.readFileSync(
    path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'
));
if (!Array.isArray(manifest.sifFiles)
    || manifest.sifFiles.some((entry) => typeof entry !== 'string')
) {
    console.error('FAIL UC049: PAY manifest schema is invalid');
    process.exit(1);
}
const paths = new Set(manifest.sifFiles);
const duplicated = manifest.sifFiles.length - paths.size;
if (duplicated > 0) {
    console.error('FAIL UC049: PAY manifest has duplicate entries');
    process.exit(1);
}
for (const p of required) {
    if (!fs.existsSync(path.join(root, 'sif', p))) {
        console.error('FAIL UC049: required runtime file not in canonical sif/: ' + p);
        process.exit(1);
    }
}
const missing = required.filter((item) => !paths.has(item));
if (missing.length) {
    console.warn('NO-GO UC049 PAY manifest: ' + missing.length + '/' + required.length + ' runtime paths absent (owner-managed)');
    for (const entry of missing) console.warn('  - ' + entry);
    if (strict) process.exit(1);
} else {
    console.log('PASS UC049 PAY runtime manifest: ' + required.length + '/' + required.length);
}
console.log('UC049 manifest checked read-only; no file/package/flags changed');
