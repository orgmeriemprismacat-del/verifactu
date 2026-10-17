'use strict';
// UC-020c release preflight. Static source-only test, no config changes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const web = fs.readFileSync(path.join(root,
    'web/inc/development-php-process.environment.example.txt'), 'utf8');
const sif = fs.readFileSync(path.join(root,
    'sif/config/environments/development.runtime-secrets.example.ini'), 'utf8');
const writer = fs.readFileSync(path.join(root, 'web/ajax/enviarInscripcio.php'), 'utf8');
const reader = fs.readFileSync(path.join(root,
    'sif/src/Repository/LegacyCourseSnapshotRepository.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(root,
    'sif/config/pay-domain-deployment.json'), 'utf8'));
let count = 0;
const check = (test, label) => { assert.ok(test, label); count++; };

for (const name of [
    'WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED',
    'WEB_COURSE_TEMPORAL_PROMOTION_ENABLED'
]) {
    check(web.split('\n').filter(x => x.trim() === name + '=0').length === 1,
        'WEB DEV example has one explicit OFF gate ' + name);
    check(writer.includes("getenv('" + name + "') !== '1'"),
        'WEB runtime refuses missing/zero gate ' + name);
}
for (const name of [
    'SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED',
    'SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED',
    'SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED'
]) {
    check(sif.split('\n').filter(x => x.trim() === name + '="0"').length === 1,
        'SIF DEV example has one explicit OFF gate ' + name);
    check(reader.includes("getenv('" + name + "') === '1'"),
        'SIF reader independently requires exact 1 for ' + name);
}
const fiscalGuard = fs.readFileSync(path.join(root,
    'sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php'), 'utf8');
check(fiscalGuard.includes("getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') !== '1'"),
    'SIF final invoice guard rejects composed discounts when flag is OFF');
check(manifest.sifFiles.includes('config/environments/development.runtime-secrets.example.ini'),
    'PAY bundle includes SIF DEV example with UC-020c OFF');
const ftp = fs.readFileSync(path.join(root, 'sif/scripts/build-web-pay-ftp.cjs'), 'utf8');
check(ftp.includes('web/inc/development-php-process.environment.example.txt'),
    'FTP builder creates WEB/PAY process template from the reviewed OFF example');
check(!web.includes('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=1'),
    'WEB template never enables automatic temporal promotion');
check(!sif.includes('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED="1"'),
    'SIF template never enables automatic temporal snapshot');
check(!sif.includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="1"'),
    'SIF template never enables stacked fiscal projection');
console.log('UC-020c DEV feature gates and released templates: ' + count +
    ' PASS (static only, flags unchanged on hosting)');
