'use strict';
// UC-020d: structural guard for the checkout's existing InnoDB boundary.
// This does not prove real MySQL/SMTP/HTTP behaviour or authorize a cutover.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const code = fs.readFileSync(path.resolve(__dirname, '../ajax/enviarInscripcio.php'), 'utf8');
const connection = fs.readFileSync(path.resolve(__dirname, '../ConnexioBBDD_PreparedStatment.php'), 'utf8');

const occurrences = needle => code.split(needle).length - 1;
const first = needle => code.indexOf(needle);
const validate = first('CourseRegistrationPriceGuard::validate(');
const idpag = first('$connexio->reserveIdPag();');
const begin = first('$connexio->beginTransaction();');
const claim = first('CourseRegistrationPromotionGuard::claimUnique(');
const snapshot = first('CourseRegistrationPromotionGuard::insertPriceSnapshot(');
const commit = first('$connexio->commitTransaction();');
const rollback = first('$connexio->rollbackTransaction();');
const mailed = first('new MailSMTPComvive(');
const ack = first('echo $hashIdInserit;');
const academic = first('CourseRegistrationPromotionGuard::assertCourseTariffBinding(');
const promoRollbackGate = first('CourseRegistrationDevActivation::promoBlockedByPricingRollback(');
const check = [
  ['promo rollback is rejected before IDPAG', promoRollbackGate >= 0 && promoRollbackGate < idpag],
  ['academic tariff locked inside transaction before coupon claim',
    academic > begin && academic < claim],
  ['connection wrapper opens an actual mysqli transaction',
    connection.includes('$this->connexio->begin_transaction()')],
  ['checkout and wrapper do not locally override session transaction isolation',
    !/\\bSET\\s+(?:SESSION\\s+)?TRANSACTION\\s+ISOLATION\\s+LEVEL\\b/i.test(code + connection)],
  ['a single checkout price validator call', occurrences('CourseRegistrationPriceGuard::validate(') === 1],
  ['server price checked before allocating IDPAG', validate >= 0 && idpag > validate],
  ['internal recoverability SMTP happens after price check', mailed > validate],
  ['one explicit transaction on this writer', occurrences('$connexio->beginTransaction();') === 1],
  ['begin transaction before claiming unique coupon', begin >= 0 && claim > begin],
  ['snapshot persists in same transaction after claim', snapshot > claim],
  ['commit after snapshot insertion', commit > snapshot],
  ['rollback of transaction is coded', rollback > commit],
  ['no SMTP inside the transaction window', !code.slice(begin, commit).includes('new MailSMTPComvive(')],
  ['coupon claim only within promotional guard', code.slice(Math.max(0, begin - 400), claim).includes('if ($hasPromotion)')],
  ['snapshot is conditional on promotional enrollment', code.slice(claim, snapshot).includes('if ($hasPromotion)')],
  ['enrollment acknowledgement follows the commit', ack > commit],
];
for (const [label, passed] of check) assert.ok(passed, label);
console.log('UC020dEnrollmentTransactionWiring: ' + check.length +
  ' structural PASS; MySQL/SMTP/E2E NOT EXECUTED');
