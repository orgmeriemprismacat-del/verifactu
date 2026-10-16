'use strict';
// UC-020d: structural contract for rechecking the WEB base tariff under
// the same InnoDB transaction as claim and enrollment-price snapshot.
// This is NOT an integration test of MySQL locks.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const price = read('web/inc/CourseRegistrationPriceGuard.php');
const promotion = read('web/inc/CourseRegistrationPromotionGuard.php');
const mysql = read('web/tests/course_registration_promotion_mysql_test.php');
const concurrency = read('web/tests/uc020d_claim_two_connections_mysql_test.php');

const checks = [
  ['promotion POST fields require strings rather than coercion',
    price.includes('!is_string($unique) || !is_string($meeting)')
      && price.includes('COURSE_PROMOTION_INPUT_INVALID')],
  ['promotion validation actually consumes typed claims',
    price.includes('[$uniqueClaim, $meetingClaim] = self::promotionClaims($posted);')],
  ['preu amount and validity read at initial pricing',
    price.includes('SELECT IMPORT, DATAI, DATAF FROM preu WHERE ID = ?')],
  ['proof stays server-side and includes ID/cents/window',
    price.includes("base_price_id'] = $idPrice")
      && price.includes("base_price_cents'] = $baseCents")
      && price.includes("base_price_proof'] = self::baseTariffProof(")],
  ['proof canonicalizes cents without browser arithmetic',
    price.includes('self::cents($rawAmount)')],
  ['preu is required to be InnoDB',
    promotion.includes("'course_enrollment_pricing_snapshot', 'preu'")],
  ['preu rechecked and locked with MySQL FOR SHARE',
    promotion.includes('FROM preu WHERE ID = ? FOR SHARE')],
  ['base price expiration is checked with MySQL time',
    promotion.includes('DATAI <= CURRENT_TIMESTAMP')
      && promotion.includes('DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP')],
  ['claim locks base tariff before unique coupon',
    (() => {
      const c = promotion.indexOf('public static function claimUnique(');
      const t = promotion.indexOf('self::lockBaseTariff($db, $promotion);', c);
      const u = promotion.indexOf('FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE', c);
      return c >= 0 && t > c && u > t;
    })()],
  ['meeting and unique snapshots recheck base tariff',
    (() => {
      const c = promotion.indexOf('public static function insertPriceSnapshot(');
      const e = promotion.indexOf('public static function claimUnique(', c);
      return c >= 0 && e > c
        && promotion.slice(c, e).includes('self::lockBaseTariff($db, $promotion);');
    })()],
  ['fail closed if base proof missing or altered',
    promotion.includes('COURSE_BASE_TARIFF_PROOF_REQUIRED')
      && promotion.includes('COURSE_BASE_PRICE_CHANGED_RECONFIRM')],
  ['MySQL fixtures cover stale amount/window and meeting',
    mysql.includes('changed base tariff blocked:')
      && mysql.includes('reusable meeting snapshot rejects changed base tariff')],
  ['two-session fixture includes base price table and shared lock checks',
    concurrency.includes('CREATE TABLE preu (')
      && concurrency.includes('base tariff edit blocks on the shared lock')],
  ['two-session checkout receives price from authoritative guard',
    concurrency.includes('CourseRegistrationPriceGuard::validate(')],
];
for (const [label, passed] of checks) assert.ok(passed, label);
console.log('UC020dBaseTariffWiring: ' + checks.length + ' structural PASS; MySQL NOT EXECUTED');
