'use strict';
// Structural shared-reader contract; PHP and database execution are separate.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../src/Repository/LegacyCourseSnapshotRepository.php'), 'utf8');
const lookup = source.slice(source.indexOf('private function findInscriptionByIdpag'), source.indexOf('private function findCourse'));
assert.match(lookup, /TIPUS_INSC IS NULL OR TIPUS_INSC <> \\\'T\\\'/);
assert.match(lookup, /NOT EXISTS\s*\(\s*SELECT 1 FROM inscripcions AS other/);
assert.match(lookup, /other.IDPAG = inscripcions.IDPAG/);
assert.match(lookup, /other.ID <> inscripcions.ID/);
assert.doesNotMatch(lookup, /other.\x60INSC CURS\x60/);
assert.match(source, /use Prisma\\Sif\\Domain\\DecimalAmount;/);
assert.match(source, /DecimalAmount::cents\(\$value\)/);
assert.match(source, /DecimalAmount::format\(\$cents\)/);
assert.doesNotMatch(source.slice(source.indexOf('private function money')), /\(float\)|number_format/);
for (const reader of ['UsocWebEnrollmentClassificationReader', 'UsocAffiliateDiscountSnapshotReader', 'UsocApprovedContractQuoteReader']) {
  assert.ok(source.includes('new ' + reader + '(') || source.includes('new ' + reader + ')'), reader + ' preserved');
}
assert.match(source, /USOC_PAYMENT_MODEL/);
assert.match(source, /AFFILIATE_DISCOUNT/);
assert.match(source, /ENTITY_FINANCING/);
assert.match(source, /usoc_approved_terms/);
assert.match(source, /USOC discount cannot silently stack with a promotion/);
console.log('PASS shared CURS reader: IDPAG, TALLER, DecimalAmount and USOC (structural)');
