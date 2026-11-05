'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

// Static contract over the exact mainline CURS writer. No DB, HTTP or SMTP.
const source = fs.readFileSync(path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8');
function phase(startMarker, endMarker) {
    const start = source.indexOf(startMarker);
    const end = source.indexOf(endMarker, start + startMarker.length);
    assert.ok(start >= 0 && end > start, 'Missing ordered stage: ' + startMarker);
    return source.slice(start, end);
}

// SQL INSERT does not return a cursor; fetch() after execute() is invalid.
const mailing = phase("$uc107SqlStage = 'POSTCOMMIT_MAILING_INSERT';", "$uc107SqlStage = 'POSTCOMMIT_POBLACIONS_SELECT';");
assert.match(mailing, /INSERT INTO mailing \(mail, nom, usuari\) VALUES/);
assert.match(mailing, /\$stmt->execute\(\);/);
assert.doesNotMatch(mailing, /\$stmt->fetch\(\);/);

const city = phase("$uc107SqlStage = 'POSTCOMMIT_POBLACIONS_INSERT';", "$uc107SqlStage = 'POSTCOMMIT_AUTH_SELECT';");
assert.match(city, /INSERT INTO poblacions_validar \(CP, POBLE\) VALUES/);
assert.match(city, /\$stmt->execute\(\);/);
assert.doesNotMatch(city, /\$stmt->fetch\(\);/);

// UC019 checks physical InnoDB requirements before reserving IDPAG or sending SMTP.
const pricing = phase('CourseRegistrationPriceGuard::validate(', '} catch (\\Throwable $priceError) {');
assert.match(pricing, /\(\$approvedPrice\['discount_type'\] \?\? null\) === 4/);
assert.match(pricing, /Uc019AffiliateEnrollmentPriceFreeze::assertInnoDb\(\$connexio->connexio\)/);
assert.ok(source.indexOf('Uc019AffiliateEnrollmentPriceFreeze::assertInnoDb') <
    source.indexOf("$uc107SqlStage = 'UC107_START_RECEIPT';"));
assert.ok(source.indexOf('Uc019AffiliateEnrollmentPriceFreeze::assertInnoDb') <
    source.indexOf("$uc107SqlStage = 'IDPAG_ALLOCATION';"));
assert.match(source, /\$unavailable = \$promotionEngineUnready \|\| \$usocStorageUnready/);
assert.match(source, /'USOC_AFFILIATE_REQUIRES_INNODB'/);

// The business transaction and committed enrollment token are unchanged.
assert.ok(source.includes('$connexio->commitTransaction();'));
assert.ok(source.includes("$uc107SqlStage = 'UC107_RECEIPT_COMPLETION';"));
assert.ok(source.includes('Uc106EnrollmentAttemptJournal::requireMailConfirmed($mailFeu)'));

// Snapshot diagnostics accept only fixed server-generated codes, not raw exceptions.
assert.match(source, /UC107_SNAPSHOT_FAILURE reason=/);
assert.match(source, /COURSE_\(\?:PROMOTION\|TEMPORAL\|STACKED\)/);
console.log('UC107 COURSE postcommit / UC019 preflight: static contract PASS (no MySQL/HTTP/SMTP)');
