'use strict';
// UC-020d reusable meeting promotion: structural contract only.
// Guards against losing revalidation, row locks or InnoDB in future edits.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const guard = read('web/inc/CourseRegistrationPromotionGuard.php');
const mysqlTest = read('web/tests/course_registration_promotion_mysql_test.php');
const concurrent = read('web/tests/uc020d_claim_two_connections_mysql_test.php');
const preflight = read('web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql');
const runner = read('web/tests/run-uc020d-pure.php');

const checks = [
  ['initial meeting validation captures active status',
    guard.includes('SELECT ID, CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI, ESTAT')],
  ['initial server decision contains row proof',
    guard.includes("'meeting_row_fingerprint' => self::meetingRowFingerprint(")],
  ['meeting source includes InnoDB precondition',
    guard.includes("'course_enrollment_pricing_snapshot', 'preu', 'trobades'")],
  ['meeting shared-locks active matching prefixes to permit concurrent reuse',
    guard.includes("SUBSTRING_INDEX(CODI_DESCOMPTE, '|', 1) = ? FOR SHARE")],
  ['unique row required at claim time',
    guard.includes('COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM')
      && guard.includes('if ($stmt->num_rows !== 1)')],
  ['snapshot revalidates meeting row',
    (() => {
      const start = guard.indexOf('public static function insertPriceSnapshot(');
      const end = guard.indexOf('public static function claimUnique(', start);
      return start >= 0 && end > start
        && guard.slice(start, end).includes('self::lockMeetingRow($db, $promotion)');
    })()],
  ['session isolation is checked for meeting and unique',
    guard.includes('SELECT @@session.transaction_isolation')
      && guard.includes('self::assertUniqueClaimIsolation($isolation)')],
  ['strict calendar window revalidated inside lock',
    guard.includes('self::assertMeetingWindow((string) $raw, $starts);')],
  ['MySQL test rejects modified and duplicated meeting source',
    mysqlTest.includes('meeting duplicate introduced')
      && mysqlTest.includes('COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM')],
  ['MySQL concurrency test covers matching prefix insertion',
    concurrent.includes('meeting duplicate insertion blocked')],
  ['read-only preflight inspects meeting index and duplicate groups',
    preflight.includes("TABLE_NAME = 'trobades'")
      && preflight.includes('duplicate_active_meeting_code_prefix_groups')],
  ['offline runner includes meeting proof/window tests',
    runner.includes("'uc020d_meeting_claim_guard_pure_test.php' => 19")],
];
for (const [label, ok] of checks) assert.ok(ok, label);
console.log('UC020dMeetingSnapshotContract: ' + checks.length + ' structural PASS; MySQL NOT EXECUTED');
