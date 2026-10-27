'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const journal = fs.readFileSync(path.join(root, 'web/inc/Uc091GroupTierQuoteJournal.php'), 'utf8');
const negative = fs.readFileSync(path.join(root, 'web/tests/uc091_group_journal_strict_fetch_fake_mysqli_no_db.php'), 'utf8');
let pass = 0;
const ok = (v, label) => { assert.ok(v,label); ++pass; };
const section = (start, next) => {
  const i=journal.indexOf(start), j=journal.indexOf(next,i+1);
  ok(i>=0 && j>i, 'real UC091 journal section exists: '+start);
  return journal.slice(i,j);
};
const tx = section('private static function requireTransaction(', 'private static function lockEnrollmentRequest(');
const req = section('private static function lockEnrollmentRequest(', 'private static function lockAndCheckMembers(');
const members = section('private static function lockAndCheckMembers(', 'private static function exactMoney(');
const find = journal.slice(journal.indexOf('private static function findInitialForUpdate('));
ok(/\$first\s*=\s*\$stmt->fetch\(\)/.test(tx), 'transaction fetch state captured');
ok(tx.includes('$first !== true || $stmt->errno !== 0'), 'transaction query errors fail closed');
ok(tx.includes('$stmt->fetch() !== null || $stmt->errno !== 0'), 'transaction clean singleton EOF');
ok(tx.includes('!$stmt->bind_result('), 'transaction bound-result failure rejected');
ok(req.includes('LIMIT 2 FOR UPDATE'), 'enrollment request read bounded');
ok(req.includes('$first !== true || $stmt->errno !== 0'), 'enrollment read explicit first row');
ok(req.includes('$stmt->fetch() !== null || $stmt->errno !== 0'), 'enrollment read full EOF');
ok(req.includes('!$stmt->bind_result('), 'enrollment bind failure rejected');
ok(members.includes('while (($fetched = $stmt->fetch()) === true)'),
  'members accept only confirmed rows, never false EOF');
ok(members.includes('$fetched !== null || $stmt->errno !== 0'),
  'members require clean terminal EOF');
ok(members.includes('count($ids) >= 500'), 'writer UC107 batch maximum preserved');
ok(members.includes('ORDER BY ID FOR UPDATE'), 'member list locked before sealing');
ok(find.includes('LIMIT 2 FOR UPDATE'), 'quote revision lookup bounded');
ok(find.includes('$first === null && $stmt->errno === 0'), 'no quote only on proven clean EOF');
ok(find.includes('$first !== true || $stmt->errno !== 0'), 'quote first row failed read not absent');
ok(find.includes('$stmt->fetch() !== null || $stmt->errno !== 0'), 'quote full singleton EOF');
ok(find.includes('UC-091 incomplete or ambiguous quote journal'), 'quote corruption distinct from no record');
ok(!/while\s*\(\$stmt->fetch\(\)\)/.test(journal), 'no ambiguous fetch loops remain');
ok(!/if\s*\(!\$stmt->fetch\(\)\)/.test(journal), 'no ambiguous false-vs-null reads remain');
ok(negative.includes("fetch_false_at") && negative.includes("false_errno") &&
  negative.includes("post-row-false-errno-zero"), 'fake mysqli covers error without errno');
ok(negative.includes("eof_errno") && negative.includes("post-row-null-with-errno"),
  'fake mysqli covers null EOF with real SQL error code');
ok(negative.includes("quote-duplicate") && negative.includes("journal-duplicate"),
  'fake mysqli covers duplicate singleton sources');
ok(negative.includes("members-incomplete-clean-eof") &&
  negative.includes("members-extra-row"), 'fake mysqli covers missing/extra enrollment rows');
ok(!/new MailSMTPComvive|reserveIdPag\(|commitTransaction\(/.test(journal),
  'UC091 journal never performs irreversible financial or messaging effects');
console.log('UC091 strict mysqli fetch source contract: ' + pass + ' PASS / 0 FAIL (no DB)');
