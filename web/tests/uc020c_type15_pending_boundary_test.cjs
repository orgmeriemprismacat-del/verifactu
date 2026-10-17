'use strict';
// DOCUMENTED NO-GO regression for the unresolved TYPE=15 business rule.
// Never creates a new eligibility rule; records why owner #963 and #978
// cannot silently assume identical selection without a functional decision.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');

const preview = read('web/ajax/calcularPreu.php');
const guard = read('web/inc/CourseRegistrationPriceGuard.php');
const temporal = read('web/inc/CourseTemporalPromotionEnrollment.php');
const enrollment = read('web/ajax/enviarInscripcio.php');
let count = 0;
const check = (value, label) => { assert.ok(value, label); ++count; };

check(preview.includes("$descomptes[$pos][0] == 15") &&
    preview.includes('$checkFamNum == 1') &&
    preview.includes('$checkUSOC == 1'),
    'preview currently treats type 15 specially with documentary selections');
check(guard.includes('if ($type === 15)') &&
    guard.includes('COURSE_DISCOUNT_COMBINATION_INVALID'),
    'server rejects type 15 with an incompatible documentary selection');
check(temporal.includes('ORDER BY TIPUS DESC, ID ASC') &&
    temporal.includes('COURSE_TEMPORAL_PRECEDENCE_CHANGED'),
    'frozen selector still ranks all active types and rejects different selection');
check(!temporal.includes('$checkFamNum') && !temporal.includes('$checkUSOC'),
    'frozen selector does not independently infer documentary eligibility');
check(enrollment.includes('CourseRegistrationPriceGuard::validate(') &&
    enrollment.includes('CourseTemporalPromotionEnrollment::selectedProof('),
    'WEB enrollment uses authoritative price validation before freezing offer');
check(enrollment.includes('COURSE_TEMPORAL_RECONFIRM') &&
    enrollment.includes("($temporalPreviewProof['rule_fingerprint'] ?? '')"),
    'inconsistent selection or fingerprint forces reconfirmation');
check(!temporal.includes('FROM factura') && !temporal.includes('INSERT INTO factura'),
    'catalogue selector cannot silently write fiscal records');
console.log('UC-020c TYPE15 owner/preview known NO-GO boundary: ' +
    count + ' PASS (static; priority decision still pending)');
