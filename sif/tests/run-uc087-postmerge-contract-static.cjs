'use strict';

/**
 * UC-087 post-#1179 regression tripwires for the canonical checkout.
 * Inspects only source wiring: not a substitute for PHP/HTTP/DB/Redsys/AEAT
 * tests or an authorization to enable IDOtro/multirecipient.
 *
 * Run after the explicitly deferred native-test gate is authorized:
 *   node sif/tests/run-uc087-postmerge-contract-static.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
let passed = 0;
function check(label, predicate) {
  assert.ok(predicate, 'UC-087 contract violated: ' + label);
  passed += 1;
  process.stdout.write('PASS UC-087 static: ' + label + '\n');
}
function before(source, earlier, later) {
  const first = source.indexOf(earlier);
  const last = source.indexOf(later);
  return first >= 0 && last >= 0 && first < last;
}

// Isolate issue-entry methods: a validation call in one entry must not
// hide a missing validation in another entry sharing the same source file.
function between(source, start, end) {
  const first = source.indexOf(start);
  const last = first < 0 ? -1 : source.indexOf(end, first + start.length);
  return first < 0 || last < 0 ? '' : source.slice(first, last);
}

const validator = read('sif/src/Service/InvoicePayloadValidator.php');
const invoiceService = read('sif/src/Service/InvoiceService.php');
const factory = read('sif/src/Aeat/FiscalSnapshotFactory.php');
const registration = read('sif/src/Aeat/RegistrationSnapshot.php');
const mapper = read('sif/src/Aeat/FiscalMapper.php');
const boundary = read('sif/src/Service/FiscalRecipientIdentificationBoundary.php');
const xml = read('sif/src/Service/FiscalTextXmlGuard.php');
const pdf = read('sif/src/Service/VerifactuFiscalPdfRenderer.php');
const web = read('web/inc/CourseBillingConfirmation.php');
const signed = read('sif/src/Service/CourseBillingConfirmationPolicy.php');
const course = read('web/pagina_confirmar_facturacio_automatic.php');
const group = read('web/pagina_confirmar_facturacio_grup.php');
const gift = read('web/pagina_confirmar_facturacio_regal.php');

check('WEB/SIF identification pure code stays byte-identical',
  boundary === read('web/inc/uc087/FiscalRecipientIdentificationBoundary.php'));
check('WEB/SIF country catalogue stays byte-identical',
  read('sif/src/Aeat/AeatRecipientCountryCatalog.php') === read('web/inc/uc087/AeatRecipientCountryCatalog.php'));
check('WEB/SIF exception contract stays byte-identical',
  read('sif/src/Exception/SifException.php') === read('web/inc/uc087/SifException.php'));
check('validator protects canonical identifier before readiness gate',
  before(validator, 'FiscalSnapshotFactory::assertCanonicalRecipientForDocument($payload)',
    'FiscalRecipientIdentificationBoundary::assertReadyToIssue($payload[\'billing\'])'));
const ordinaryIssue = between(invoiceService,
  'public function issueInvoice(', 'public function issueCourseInstallmentInvoice(');
const installmentIssue = between(invoiceService,
  'public function issueCourseInstallmentInvoice(',
  'public function settleSharedConfirmedReceipt(');
const sharedSettlement = between(invoiceService,
  'public function settleSharedConfirmedReceipt(',
  'private function sharedReceiptRelations(');
check('ordinary issuer validates before transaction',
  before(ordinaryIssue, '$payload = $this->validator->validate($payload);',
    'return $this->createOrReuseInvoice($payload, $beforeCommit);'));
check('course installment validates before its fiscal transaction',
  before(installmentIssue, '$payload = $this->validator->validate($payload);',
    'return $this->createOrReuseInvoice($payload, $beforeCommit, true);'));
check('shared settlement validates before fiscal sequence and graph',
  before(sharedSettlement, '$payload = $this->validator->validate($payload);',
    '$seq = $this->sequences->next('));
check('factory validates recipient before frozen invoice snapshot',
  before(factory, 'self::assertCompleteRecipientBeforeRegistration($payload);',
    "'invoice' => ["));
check('registration checks the frozen recipient before previous chain read',
  before(registration, 'FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration(',
    '$previous = $this->previous($db, $chain);'));
check('F2 postal exception retains AEAT name-length guard',
  factory.includes("in_array($type, ['F2', 'R5'], true)")
  && factory.includes('self::assertAeatRecipientNameLength($simplifiedName);'));
check('AEAT map uses 120 Unicode code points for fiscal name',
  mapper.includes("textLength($name, 120, 'billing name')"));
check('WEB and signed SIF agree on fiscal-recipient 120',
  web.includes("'name' => [2, 120]") && signed.includes("'name' => [2, 120]"));
check('payer declared separately remains at 150 on both sides',
  web.includes('$payerCharacters > 150') && signed.includes('$payerCharacters > 150'));
check('course, group and gift screens prevent an overlong fiscal name',
  course.includes('id="bill-name" maxlength="120"')
  && group.includes("$field === 'name' ? '120'")
  && gift.includes("$field === 'name' ? '120'"));
check('IDOtro fiscal issuance gate stays fail-closed without exact flag 1',
  boundary.includes("getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') !== '1'"));
check('XML 1.0 guard still excludes invisible format controls',
  xml.includes("preg_match('/\\p{Cf}/u', $value) !== 1")
  && xml.includes('hasMeaningfulXmlCharacters'));
check('PDF refuses a different mutable recipient versus fiscal snapshot',
  pdf.includes("$payload['fiscal_snapshot']['invoice']['billing']")
  && pdf.includes('PDF recipient differs from immutable fiscal snapshot')
  && pdf.includes('PDF requires one immutable AEAT recipient'));

console.log('UC-087 postmerge static contract: ' + passed + '/17 PASS; PHP/DB/HTTP/AEAT not executed.');
