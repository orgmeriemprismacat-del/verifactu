'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const journal = fs.readFileSync(sourcePath(path.join(root, 'web/inc/Uc091GroupTierQuoteJournal.php')), 'utf8');
const negative = fs.readFileSync(sourcePath(path.join(root, 'web/tests/uc091_group_journal_strict_fetch_fake_mysqli_no_db.php')), 'utf8');
const priceReader = fs.readFileSync(sourcePath(path.join(root, 'web/inc/Uc091GroupTierQuoteReader.php')), 'utf8');
const priceGuard = fs.readFileSync(sourcePath(path.join(root, 'web/inc/Uc118GroupCurrentPriceGuard.php')), 'utf8');
const dbOwner = fs.readFileSync(sourcePath(path.join(root, 'web/app/ConnexioBBDD_PreparedStatment.php')), 'utf8');
const fakeReader = fs.readFileSync(sourcePath(path.join(root, 'web/tests/uc091_group_tier_reader_fake_mysqli_no_db.php')), 'utf8');
const fakePrice = fs.readFileSync(sourcePath(path.join(root, 'web/tests/uc118_group_current_price_reader_fake_db.php')), 'utf8');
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
ok(tx.includes('$transactionOwner->assertActiveGroupTransaction($db)'),
  'transaction scope must require the managed WEB DB connection');
ok(tx.includes('UC091_GROUP_TRANSACTION_CONTEXT_INVALID'),
  'absence of a transaction owner must fail closed');
ok(!tx.includes('performance_schema'), 'journal cannot query privileged transaction instrumentation');
ok(dbOwner.includes('public function assertActiveGroupTransaction(mysqli $db)'),
  'connection wrapper must assert transaction ownership');
ok(dbOwner.includes('SELECT @@SESSION.transaction_isolation'),
  'normal session isolation read must replace performance_schema');
ok(dbOwner.includes('$this->transactionThreadId') && dbOwner.includes('$this->transactionActive'),
  'transaction check must bind the same still-active connection');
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
// The quote *reader* also runs before SMTP and must never mistake false
// (error) for null (clean EOF) at its transaction, clock, edition or tier reads.
ok(priceReader.includes('$transactionOwner->assertActiveGroupTransaction($db)'),
  'locked quote requires the same live WEB transaction owner');
ok(!priceReader.includes('performance_schema'), 'tier reader must not read MySQL instrumentation');
ok(priceReader.includes("$clockRow !== true || $query->errno !== 0"),
  'server database clock requires one verified row');
ok(priceReader.includes("$query->fetch() !== null || $query->errno !== 0"),
  'server database clock requires complete EOF');
ok(priceReader.includes("while (($fetched = $edition->fetch()) === true)"),
  'quote reader rejects failed edition reads');
ok(priceReader.includes("$fetched !== null || $edition->errno !== 0"),
  'quote reader edition read cannot silently truncate');
ok(priceReader.includes("while (($fetched = $tiers->fetch()) === true)"),
  'quote reader rejects failed scoped-tier reads');
ok(priceReader.includes("$fetched !== null || $tiers->errno !== 0"),
  'quote reader tier catalog cannot silently truncate');
ok(priceReader.includes("!$tiers->bind_result(") && priceReader.includes("!$edition->bind_result("),
  'both authoritative quote result bindings checked');
ok(!/while\s*\(\$(?:edition|tiers)->fetch\(\)\)/.test(priceReader),
  'legacy ambiguous quote read loops absent');
ok(priceGuard.includes("while (($fetched = $stmt->fetch()) === true)"),
  'UC118 locked tier recheck only accepts successful rows');
ok(priceGuard.includes("$fetched !== null || $stmt->errno !== 0"),
  'UC118 locked tier recheck rejects failed reads even with errno=0');
ok(fakeReader.includes("public function fetch(): ?bool") &&
  fakeReader.includes("public int $errno = 0"), 'UC091 fake reader models real null EOF');
ok(fakePrice.includes("public function fetch(): ?bool") &&
  fakePrice.includes("public int $errno = 0"), 'UC118 fake reader models real null EOF');

console.log('UC091 strict mysqli fetch source contract: ' + pass + ' PASS / 0 FAIL (no DB)');
