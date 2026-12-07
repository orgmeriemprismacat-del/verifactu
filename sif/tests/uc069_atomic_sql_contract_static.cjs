'use strict';

const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

const migration = read('sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
const writer = read('sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php');
const transaction = read('sif/src/Database/TransactionRunner.php');
const issuer = read('sif/src/Service/InvoiceService.php');
const replay = read('sif/tests/run-uc069-persistence-no-db.php');
const auth = read('sif/src/Service/InternalApiAuthenticator.php');
const invoiceGraph = read('sif/src/Repository/InvoiceRepository.php');
const mapper = read('sif/src/Aeat/FiscalMapper.php');

const assertions = [
  ['HMAC actor length has no hard mbstring dependency',
    auth.includes("function_exists('mb_strlen')") && auth.includes("preg_match_all('/./us', $actorId)")],
  ['fiscal registration correlation has a UTF-8 fallback',
    invoiceGraph.includes("function_exists('mb_substr')") && invoiceGraph.includes("array_slice($characters[0], 0, 120)")],
  ['AEAT mapper text length handles UTF-8 without mbstring',
    mapper.includes("function_exists('mb_strlen')") && mapper.includes("preg_match_all('/./us', $value)")],
  ['AEAT no-mbstring native runner exists',
    read('sif/tests/run-uc069-aeat-unicode-no-mbstring.php').includes("ReflectionMethod(FiscalMapper::class, 'textLength')")],

  ['profile history declared in main migration', migration.includes('CREATE TABLE IF NOT EXISTS billing_profile_history (')],
  ['profile has unique subject/version evidence', migration.includes('UNIQUE KEY uq_billing_profile_version (SUBJECT_TYPE, SUBJECT_ID, VERSION_NO)')],
  ['audit event table declared in main migration', migration.includes('CREATE TABLE IF NOT EXISTS sif_audit_event (')],
  ['audit event has immutable SHA-256 field', migration.includes('AFTER_HASH CHAR(64) NULL')],
  ['writer rechecks latest profile with row lock', writer.includes('ORDER BY VERSION_NO DESC LIMIT 1 FOR UPDATE')],
  ['writer demands exactly one matching audit', writer.includes('SELECT COUNT(*) FROM sif_audit_event') && writer.includes('!== 1')],
  ['replay lacking evidence fails closed', writer.includes('UC069 previous invoice has no fiscal confirmation evidence')],
  ['production transaction runner rolls back on Throwable', transaction.includes('catch (\\Throwable $exception)') && transaction.includes('$this->db->rollBack()')],
  ['shared InvoiceService keeps callback inside transaction', issuer.includes('$this->transactions->run(function (\\PDO $db)') && issuer.includes('$this->runBeforeCommit($beforeCommit, $db, $result);')],
  ['real TransactionRunner regression has 23 cases', replay.includes('new \\Prisma\\Sif\\Database\\TransactionRunner($db)') && replay.includes('$tests === 23')],
  ['fake PDO exposes real inTransaction contract', replay.includes('public function inTransaction(): bool')],
];
let failures = 0;
for (const [label, ok] of assertions) {
  console.log((ok ? 'PASS ' : 'FAIL ') + label);
  if (!ok) failures += 1;
}
console.log(`${assertions.length - failures}/${assertions.length} STATIC checks passed; NO SQL/PHP execution`);
process.exitCode = failures === 0 ? 0 : 1;
