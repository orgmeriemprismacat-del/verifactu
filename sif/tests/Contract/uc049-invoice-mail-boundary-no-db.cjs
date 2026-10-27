'use strict';

/** UC-049 static safety regression: no MySQL/SMTP/HTTP or mutating effects. */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const file = (name) => fs.readFileSync(path.join(root, name), 'utf8');
const p = file('sif/src/Service/Uc049InvoiceEmailPreflight.php');
const s = file('sif/src/Service/Uc049InvoiceMailInspectionService.php');
const cli = file('sif/scripts/inspect-uc049-invoice-email.php');
const test = file('sif/tests/run-uc049-invoice-mail-preflight-pure.php');
const frozenBridge = file('sif/tests/run-uc049-frozen-snapshot-bridge-no-db.php');
const contactEvidence = file('sif/src/Service/Uc049FiscalContactEvidenceReader.php');
const receiverTest = file('sif/tests/run-uc049-immutable-receiver-equality-pure.php');
let passed = 0;
let failed = 0;
function check(condition, label) {
  if (condition) {
    console.log('PASS ' + label);
    passed++;
  } else {
    console.error('FAIL ' + label);
    failed++;
  }
}
check(p.includes('assertInternalFullReader') && p.includes('INTERNAL_ROLE') && p.includes("'FULL'"), 'actor resolved FULL gate');
check(p.includes("preg_match('//u', $actorId)")
  && p.includes("preg_match_all('/./us', $actorId)")
  && p.includes('actorLength > 120')
  && test.includes('signed UTF-8 internal actor passes the canonical preview gate')
  && test.includes('zero width format')
  && test.includes('invalid UTF-8'),
  'signed UTF-8 operator accepted while unsafe controls are rejected');
check(p.includes('BILLING_EMAIL') && p.includes('requestedRecipient') && p.includes('hash_equals'), 'recipient pinned to persisted billing email');
check(p.includes('SOURCE_TYPE') && p.includes('VISIBLE_ALUMNE') && p.includes('COMPLEX_REVIEW_REQUIRED'), 'ambiguous group/enterprise scope is review-only');
check(p.includes("'ESTAT_FACTURA'") && p.includes("'ISSUED'"), 'issued invoice status required');
check(p.includes("'TIPUS'") && p.includes("'PDF'") && p.includes("'READY', 'ARCHIVED'"), 'only published PDF documents');
check(p.includes("'HASH_FITXER'") && p.includes("'%PDF-'") && p.includes("'%%EOF'") && p.includes('hash_equals'), 'PDF magic and hash validated');
check(p.includes("'send_allowed' => false") && p.includes("'outbox_queued' => false") && p.includes("'recipient_authorization' => 'NOT_PROVEN'"), 'never infer right to send');
check(!/NotificationOutboxRepository|\->enqueue\s*\(|\->send\s*\(|mail\s*\(|PHPMailer/.test(p + '\n' + s), 'preflight never produces or sends mail');
check(s.includes('PrivateDocumentStore') && s.includes('readVerified(') && s.includes('findById(') && s.includes('findByUuid(') && s.includes('findRelations('), 'actual repository and private bytes read');
check(s.includes('InvoiceDocumentSnapshotRepository') && s.includes('loadFrozen(') && s.includes("'ALTA'") && s.includes("['payload']['billing']['email']"), 'immutable ALTA and frozen email required');
check(s.indexOf('loadFrozen(') < s.indexOf('readVerified(') && s.indexOf('frozen fiscal invoice or recipient snapshot') < s.indexOf('readVerified('), 'frozen snapshot checked before private storage read');
check(s.indexOf('assertInternalFullReader(') < s.indexOf('findById('), 'actor rejected before SQL');
check(s.indexOf('UC049 document identity is inconsistent') < s.indexOf('readVerified(')
  && s.indexOf('UC049 invoice and document identity differ') < s.indexOf('readVerified(')
  && test.includes('invoice-document identity mismatch rejected before custody read')
  && test.includes('document lookup identity mismatch rejected before custody read')
  && test.includes('malformed document UUID rejected before custody read'),
  'document row and invoice identities must match before private PDF');
check(s.indexOf('readVerified(') < s.indexOf('->preflight->inspect('), 'readiness follows immutable custody verification');
check(s.indexOf("$invoiceStatus = $invoice['ESTAT_FACTURA'] ?? null;") >= 0
  && s.indexOf("$invoiceStatus = $invoice['ESTAT_FACTURA'] ?? null;") < s.indexOf('readVerified(')
  && s.indexOf('UC049 recipient differs from frozen billing mailbox') < s.indexOf('readVerified(')
  && s.indexOf('UC049 persisted PDF SHA-256 is invalid') < s.indexOf('readVerified('),
  'fiscal state, target mailbox and hash rejected before custody read');
check(s.includes('!is_string($frozenHash)')
  && s.includes('!is_string($frozenUuid)')
  && s.includes('!is_string($invoiceStatus)')
  && s.includes('!is_string($documentStatus)')
  && s.includes('!is_string($documentType)')
  && s.includes('!is_string($path)')
  && s.indexOf('UC049 document storage reference is invalid') < s.indexOf('readVerified('),
  'invalid typed DB rows fail closed before private custody');
check(test.includes('set_error_handler(') && test.includes('restore_error_handler()')
  && test.includes('malformed row fails without PHP warning or custody read: ')
  && test.includes('array frozen ALTA hash')
  && test.includes('array storage reference')
  && test.includes('array legacy path'),
  'malformed rows are tested with missing PDF and strict warnings');
check(test.includes('non-issued invoice rejected before private PDF access')
  && test.includes('recipient mismatch rejected before private PDF access')
  && test.includes('invalid persisted hash rejected before private PDF access'),
  'native regression removes custody bytes for invalid metadata');
check(p.includes('is_string($documentUuid)') && p.includes('is_string($hashRaw)')
  && p.includes('is_string($relationUuid)') && p.includes('is_string($relationSource)')
  && test.includes('pure preflight rejects malformed')
  && test.includes('pure preflight malformed'),
  'pure preflight rejects malformed fields and marks invalid relations review-only');
check(!/->commit\s*\(|->beginTransaction\s*\(|->execute\s*\(|UPDATE\s+|INSERT\s+|DELETE\s+/.test(s), 'read-only inspection service');
check(cli.includes('PHP_SAPI') && cli.includes("['development', 'test']") && cli.includes('SIF_UC049_INSPECTOR_ENABLED'), 'private disabled-by-default QA CLI');
check(cli.includes("'send_allowed' => false") && cli.includes("'outbox_queued' => false"), 'CLI cannot enable delivery');
check(!/->send\s*\(|->enqueue\s*\(|PHPMailer|->commit\s*\(|\bUPDATE\b|\bINSERT\b|\bDELETE\b/.test(cli), 'CLI has no sender or mutator');
check(!/class\s+\w+\s+extends\s+(?:DocumentAccessRepository|InvoiceReadRepository)\b/.test(test), 'no inheritance from final SIF repositories');
check(test.includes('class Uc049ReadOnlyFixturePdo extends PDO') && test.includes('class Uc049FixtureStatement extends PDOStatement'), 'PDO/PDOStatement synthetic fixture exercises real repository objects');
check(test.includes('new DocumentAccessRepository()') && test.includes('new InvoiceReadRepository()') && test.includes('real final repositories perform exactly three parameterized reads'), 'read-only integration test uses canonical final repositories');
check(test.includes('Write query attempted during UC049 read-only inspection') && test.includes('Unexpected bound parameter in UC049 read-only test'), 'synthetic test rejects writes or changed SQL bindings')
check(frozenBridge.includes('new Uc049InvoiceMailInspectionService(')
  && frozenBridge.includes('new HashCalculator())->calculate(')
  && frozenBridge.includes('real ALTA verifier and private PDF return review-only'),
  'native bridge explicitly tests canonical ALTA verifier and custody together');
check(frozenBridge.includes("['DOCUMENT', 'INVOICE', 'INVOICE', 'FROZEN_ALTA', 'RELATIONS', 'PROFILE']")
  && frozenBridge.includes('UC049 frozen bridge: mutating SQL is forbidden')
  && frozenBridge.includes('UC049 frozen bridge: unexpected bound SQL parameters'),
  'frozen bridge covers exact parameterized SQL reads with no writes');
check(frozenBridge.includes('tampered ALTA hash rejected before reading custody bytes')
  && frozenBridge.includes('missing fiscal ALTA rejected before reading custody bytes')
  && frozenBridge.includes('relational email differing from immutable ALTA rejected before private read')
  && frozenBridge.includes('ALTA duplicated fiscal billing disagreement rejected before private read')
  && frozenBridge.includes("unlink($root . '/invoice.pdf');"),
  'immutable ALTA corruption tests reject before physical private PDF bytes');
check(s.includes('Uc049FiscalContactEvidenceReader')
  && s.includes("'fiscal_contact_evidence'")
  && frozenBridge.includes('new Uc049FiscalContactEvidenceReader()'),
  'real inspection reads UC069 fiscal contact evidence before private PDF');
check(contactEvidence.includes('FROM billing_profile_history')
  && contactEvidence.includes('FROM sif_audit_event')
  && contactEvidence.includes('PayloadIdempotencyValidator')
  && contactEvidence.includes("'mailbox_authorization' => 'NOT_PROVEN'")
  && contactEvidence.includes("'send_allowed' => false"),
  'fiscal contact evidence requires invoice-bound snapshot plus audit and never grants delivery');
check(frozenBridge.includes('UC069 profile without matching approval event refused before private read')
  && frozenBridge.includes('UC069 contact evidence mismatch refused before private read')
  && frozenBridge.includes('UC069 fiscal confirmation exists but never grants email delivery'),
  'missing or conflicting UC069 evidence is covered by native fail-closed fixtures');
check(contactEvidence.includes('snapshotName')
  && contactEvidence.includes('snapshotNif')
  && contactEvidence.includes('frozenName')
  && contactEvidence.includes('frozenNif')
  && s.includes("Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen(")
  && frozenBridge.includes('confirmed ')
  && frozenBridge.includes(' differs from frozen fiscal receiver before PDF read'),
  'operator-confirmed email is also bound to frozen fiscal receiver name and NIF');
check(contactEvidence.includes('assertCurrentInvoiceMatchesFrozen(')
  && s.includes('Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen(')
  && s.indexOf('assertCurrentInvoiceMatchesFrozen(') < s.indexOf('readVerified('),
  'current mutable fiscal receiver is compared to frozen ALTA before private PDF');
check(receiverTest.includes('array current NIF denied')
  && receiverTest.includes('current invoice name changed')
  && receiverTest.includes('Unicode lookalike name denied')
  && receiverTest.includes("UC049 immutable fiscal receiver pure:"),
  'native PHP regressions require name and NIF equality with bad-type denials');
check(s.includes('Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen(')
  && !s.includes('if ($this->contactEvidenceReader !== null) {')
  && s.indexOf('assertCurrentInvoiceMatchesFrozen(') < s.indexOf('readVerified(')
  && test.includes('fiscal identity without history reader denied before custody:')
  && test.includes('fiscal ALTA without history reader denied before custody:'),
  'every UC049 entrypoint checks ALTA receiver even without optional UC069 reader');
console.log('UC049 static: ' + passed + ' PASS / ' + failed + ' FAIL');
process.exit(failed === 0 ? 0 : 1);
