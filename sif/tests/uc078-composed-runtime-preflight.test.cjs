'use strict';

// Composed UC-078 release contract: READ-ONLY filesystem/source checks.
// It never opens a DB, issues invoices, sends email/AEAT, or deploys files.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const exists = (relative) => fs.statSync(path.join(root, relative)).isFile();
const src = (relative) => read('sif/' + relative);
let passed = 0;
let failed = 0;
function check(label, test) {
  try {
    if (!test()) throw new Error('Contract not met');
    console.log('[PASS] ' + label);
    passed += 1;
  } catch (error) {
    console.error('[FAIL] ' + label + ': ' + error.message);
    failed += 1;
  }
}
function order(text, before, after) {
  const i = text.indexOf(before);
  const j = text.indexOf(after);
  return i !== -1 && j !== -1 && i < j;
}
const manifest = JSON.parse(src('config/pay-domain-deployment.json'));
const files = manifest.sifFiles;
const store = src('src/Service/PrivateDocumentStore.php');
const documents = src('src/Repository/DocumentRepository.php');
const jobs = src('src/Repository/DocumentJobRepository.php');
const id = src('src/Service/DocumentDownloadId.php');
const endpoint = src('public/api/documents/download.php');
const access = src('src/Service/InvoiceDocumentAccessService.php');
const writer = src('src/Service/PrivateDocumentWriter.php');
const worker = src('scripts/run-document-worker.php');
const processor = src('src/Service/FiscalDocumentJobProcessor.php');
const pdf = src('src/Service/VerifactuFiscalPdfRenderer.php');
const backfill = src('src/Service/InvoicePdfJobRecoveryService.php');
const requiredRelease = [
  'scripts/run-document-worker.php',
  'public/api/documents/download.php',
  'src/Repository/DocumentRepository.php',
  'src/Repository/DocumentJobRepository.php',
  'src/Service/DocumentDownloadId.php',
  'src/Service/PrivateDocumentStore.php',
  'src/Service/PrivateDocumentWriter.php',
  'src/Service/FiscalDocumentJobProcessor.php',
  'src/Service/InvoiceDocumentAccessService.php',
  'src/Service/VerifactuFiscalPdfRenderer.php',
  'src/Service/InvoicePdfJobRecoveryService.php'
];
for (const entry of requiredRelease) {
  check('PAY release includes and contains ' + entry,
    () => files.includes(entry) && exists('sif/' + entry));
}
check('PAY allowlist has no duplicate entries', () => new Set(files).size === files.length);
check('reader checks lexical symlink before and after read', () =>
  (store.match(/assertNoSymlinkedPath\(\$candidate\)/g) || []).length >= 2);
check('reader blocks symlinked ancestors', () => store.includes('is_link($cursor)'));
check('reader validates exact SHA-256', () =>
  store.includes("hash_equals($expectedHash, hash('sha256', $bytes))"));
check('document metadata rejects zero bytes', () => documents.includes("if ($contents === '')"));
check('document metadata checks PDO failures', () =>
  documents.includes('$statement === false || !$statement->execute') &&
  documents.includes('Document metadata could not be persisted'));
check('document metadata checks resulting identifier', () =>
  documents.includes('FILTER_VALIDATE_INT') && documents.includes("'min_range' => 1"));
check('document queue checks idempotent identity', () =>
  jobs.includes('assertMatchingIdempotentJob'));
check('signed endpoint authenticates before parsing ID', () =>
  order(endpoint, '->authenticate(', 'DocumentDownloadId::fromJson'));
check('signed endpoint uses resolved roles and invoice access service', () =>
  endpoint.includes('InternalInvoiceScopeResolver') &&
  endpoint.includes('InvoiceDocumentAccessService'));
check('document IDs are bounded strict decimal JSON', () =>
  id.includes('public static function fromJson') && id.includes('2147483647') &&
  id.includes('preg_match'));
check('download returns only READY / ARCHIVED documents', () =>
  access.includes("['READY', 'ARCHIVED']") &&
  !access.includes("['CREATED', 'READY', 'ARCHIVED']"));
check('unauthorized object is rejected before storage read', () =>
  order(access, "'DENIED', 'INVOICE_SCOPE'", '$this->store->readVerified('));
check('writer validates private root against HTTP public root', () =>
  writer.includes('publicRoot') && writer.includes('$privatePrefix'));
check('writer checks ancestors before mkdir', () =>
  order(writer, 'assertNoSymlinkedAncestors($target)', 'ensureDirectory($parent)'));
check('worker validates private custody before SQL', () =>
  order(worker, '$storage = new PrivateDocumentWriter(', 'ConnectionFactory::make('));
check('worker is limited to PDF jobs', () =>
  worker.includes("documentTypeFilter: 'PDF'"));
check('worker reuses previously published verified bytes', () =>
  processor.includes('readVerifiedIfExists') && processor.includes('verifiedRecoveredBytes'));
check('worker verifies terminal PDF trailer', () =>
  processor.includes("preg_match('/%%EOF"));
check('renderer validates immutable fiscal recipient', () =>
  pdf.includes('immutableRecipientIdentifier'));
check('renderer verifies terminal PDF trailer', () =>
  pdf.includes("preg_match('/%%EOF"));
check('PDF job backfill locks and rechecks eligibility', () =>
  backfill.includes('FOR UPDATE') &&
  backfill.includes("AND ESTAT_FACTURA <> 'HISTORICAL'") &&
  backfill.includes("AND ESTAT_AEAT <> 'NO_VERIFACTU'") &&
  backfill.includes("UPPER(SOURCE_CHANNEL) NOT IN ('MIGRACIO', 'MIGRATION')"));
const upstreamTests = [
  'run-uc007-private-store-symlink-no-db.php',
  'run-uc055-document-metadata-no-db.php',
  'run-uc055-document-queue-no-db.php',
  'run-uc055-invoice-queue-no-db.php',
  'run-uc036-document-id-pure.php',
  'run-uc036-signed-download-boundary-no-db.php',
  'run-uc036-download-body-http-no-db.php',
  'uc036-manifest-coverage.test.cjs'
];
check('all eight owner-side regression suites included', () =>
  upstreamTests.every(name => exists('sif/tests/' + name)));
// Make the release gate self-auditing: a future workflow edit must not
// silently drop an offline regression, stop watching one of the production
// dependencies, or add a migration/operational script to these safe jobs.
const offlineWorkflow = read('.github/workflows/uc078-composed-offline.yml');
const runnerCalls = [...offlineWorkflow.matchAll(
  /^\s*(?:run:\s*)?php(?:\s+-n)?\s+(sif\/tests\/run-[a-z0-9-]+\.php)\s*$/gm
)].map(match => match[1]);
check('composed CI invokes 18 distinct PHP no-DB runners', () =>
  runnerCalls.length === 18
  && new Set(runnerCalls).size === runnerCalls.length
  && runnerCalls.includes('sif/tests/run-uc078-download-composed-no-db.php'));
check('every CI PHP runner is a checked-in file', () =>
  runnerCalls.every(file => exists(file)));
const syntaxBegin = offlineWorkflow.indexOf('      - name: Syntax check all 18 isolated PHP runners');
const syntaxEnd = offlineWorkflow.indexOf('      - name: Composed strict document ID', syntaxBegin);
const syntaxSection = syntaxBegin < 0 || syntaxEnd < 0
  ? ''
  : offlineWorkflow.slice(syntaxBegin, syntaxEnd);
check('every CI PHP runner is included in syntax verification', () =>
  runnerCalls.every(file => syntaxSection.includes(file))
  && syntaxSection.includes('php -l "$test"'));
check('all eleven runtime dependencies trigger the offline workflow', () =>
  requiredRelease.every(file =>
    offlineWorkflow.includes("      - 'sif/" + file + "'")));
check('offline workflow cannot invoke destructive project commands', () =>
  !/(?:sif\/tests\/run-tests\.php|--apply\b|\b(?:mysql|mysqldump|migrate|ftp)\s)/i.test(offlineWorkflow));

check('preflight negative controls remain scheduled', () =>
  exists('sif/tests/uc078-composed-preflight-mutations.test.cjs')
  && offlineWorkflow.includes('run: node sif/tests/uc078-composed-preflight-mutations.test.cjs'));

console.log(`UC-078 composed static preflight: ${passed} PASS, ${failed} FAIL`);
process.exit(failed === 0 && passed === 40 ? 0 : 1);
