'use strict';

// Pure read-only release inspection. No external requests, DB, emails or deployment.
// The shared manifest belongs to release/integration fronts; this inspector
// reports omissions without editing it or creating competing release wiring.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const coreSif = [
    'src/Repository/UsocAffiliateDiscountSnapshotReader.php',
    'src/Repository/UsocApprovedContractQuoteReader.php',
    'src/Repository/UsocWebEnrollmentClassificationReader.php',
    'src/Repository/LegacyCourseSnapshotRepository.php',
    'src/Service/UsocCheckoutModelPolicy.php',
    'src/Service/UsocFundedCourseAmounts.php',
];
const coreWeb = [
    'ajax/enviarInscripcio.php',
    'ajax/enviarInscripcioAfiliat.php',
    'inc/UsocFinancingTariff.php',
];
const secretarySif = [
    'scripts/process-usoc-secretary-notifications.php',
    'src/Service/UsocSecretaryValidationService.php',
    'src/Service/UsocSecretaryLegacyWriter.php',
    'src/Service/UsocSecretaryDenialOffer.php',
    'src/Service/UsocSecretaryNotificationPlan.php',
    'src/Service/UsocSecretaryNotificationService.php',
    'src/Service/UsocSecretaryNoticeDeliverySource.php',
    'src/Service/UsocSecretaryPaymentAccessService.php',
];

function inspect(root, secretaryRequired = false) {
    const base = path.resolve(root);
    const manifestPath = path.join(base, 'sif/config/pay-domain-deployment.json');
    const raw = fs.readFileSync(manifestPath);
    const manifest = JSON.parse(raw.toString('utf8'));
    if (!Array.isArray(manifest.sifFiles) || !Array.isArray(manifest.webFiles)
        || !Array.isArray(manifest.webRuntimeFiles)) {
        throw new Error('Invalid PAY/WEB release manifest format');
    }
    const sifDeclared = new Set(manifest.sifFiles);
    const webDeclared = new Set([...manifest.webFiles, ...manifest.webRuntimeFiles]);
    const rows = [];
    const check = (group, channel, relative, required) => {
        const source = path.join(base, channel, relative);
        const exists = fs.existsSync(source) && fs.lstatSync(source).isFile() && !fs.lstatSync(source).isSymbolicLink();
        const declared = (channel === 'sif' ? sifDeclared : webDeclared).has(relative);
        rows.push({group, path: channel + '/' + relative, source_exists: exists,
            manifest_declared: declared, required,
            status: !exists ? (required ? 'MISSING_SOURCE' : 'NOT_IN_MAIN')
                : !declared ? 'MISSING_MANIFEST' : 'READY_IN_SOURCE'});
    };
    for (const f of coreSif) check('core', 'sif', f, true);
    for (const f of coreWeb) check('core', 'web', f, true);
    for (const f of secretarySif) check('secretary_staged', 'sif', f, secretaryRequired);
    const failures = rows.filter(x => x.required && x.status !== 'READY_IN_SOURCE');
    const stagedUnpackaged = rows.filter(x => !x.required && x.status === 'MISSING_MANIFEST');
    return {
        uc: 'UC-019', kind: 'READ_ONLY_CODE_RELEASE_PREFLIGHT',
        manifest_sha256: crypto.createHash('sha256').update(raw).digest('hex'),
        checked: rows.length, core_ready: failures.length === 0,
        secretary_ready: secretaryRequired && stagedUnpackaged.length === 0 && failures.length === 0,
        required_failures: failures, staged_unpacked: stagedUnpackaged,
        entries: rows,
        operational_go: false, environmental_checks_executed: false,
    };
}

if (require.main === module) {
    const args = process.argv.slice(2);
    const index = args.indexOf('--root');
    if (index >= 0 && !args[index + 1]) {
        process.stderr.write('Missing --root value\n');
        process.exitCode = 2;
    } else {
        try {
            const root = index < 0 ? path.resolve(__dirname, '../..') : args[index + 1];
            const secretary = args.includes('--require-secretary');
            const result = inspect(root, secretary);
            process.stdout.write(JSON.stringify(result, null, 2) + '\n');
            if (args.includes('--strict') && result.required_failures.length !== 0) process.exitCode = 1;
        } catch (error) {
            process.stderr.write('UC019_RELEASE_PREFLIGHT_FAILED: ' + error.message + '\n');
            process.exitCode = 2;
        }
    }
}

module.exports = {inspect, coreSif, coreWeb, secretarySif};
