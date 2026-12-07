'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Source-level safety net for the real procedural writer. No DB/HTTP/SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
let passed = 0;
function check(truthy, reason) {
  assert.ok(truthy, reason);
  passed++;
}
const price = source.indexOf('PackEnrollmentMoneyAllocator::allocate(');
const idpag = source.indexOf('$connexio->reserveIdPag()');
const insert = source.indexOf('$insertBD =');
const commit = source.indexOf('$connexio->commitTransaction()');
const committed = source.indexOf('$packEnrollmentCommitted = true;');
const postMail = source.indexOf('PackEnrollmentPostCommitMailer::deliver(');
const hashBeforeDb = source.indexOf('$requestHash = uc015PackRequestHash($request);');
const dbConnect = source.indexOf('$connexio = new ConnexioBBDDSTMT();');
check(hashBeforeDb > 0 && hashBeforeDb < dbConnect && dbConnect < idpag,
  'Canonical request hash/shape checked before any DB or IDPAG');
check(source.includes('PackEnrollmentRequestFingerprint::hash($request)'),
  'Writer delegates to the pure immutable RID/RH1 fingerprint');
check(source.includes("require_once PrismaWebLayout::path('inc/PackEnrollmentRequestFingerprint.php');"),
  'Canonical fingerprint helper required by real writer');
check(source.includes("$e instanceof InvalidArgumentException && $e->getCode() === 422"),
  'Malformed nested POST returns a controlled 422 without exposing data');
check(source.includes('&& !isset($connexio) && !$idPagReserved && !$packTransactionStarted && !$uc107Attempted'),
  'Only pre-DB malformed fingerprints use the early owner rejection; academic admission cleanup remains reachable');
check(source.includes("is_string($request['requestId'] ?? null)"),
  'Malformed requestId arrays denied without ambiguous array-to-string conversion');
const committedReview = source.indexOf('if ($packEnrollmentCommitted && !$uc107Acknowledged)');
const precommitReview = source.indexOf('else if ($uc107Attempted && !$uc107Acknowledged)');
check(committedReview > 0 && committedReview < precommitReview,
  'Committed-but-unacknowledged batch is classified before true pre-commit errors');
check(source.includes('UC015_PACK_COMMITTED_RECEIPT_REVIEW'),
  'Postcommit UC107 anomaly is auditable without a second signup or hidden rollback');
const commitAttempt = source.indexOf('$packCommitAttempted = true;');
const uncertainCommit = source.indexOf('else if ($packCommitAttempted && !$packEnrollmentCommitted)');
check(source.includes('$packCommitAttempted = false;') && commitAttempt > 0 && commitAttempt < commit,
  'Explicit uncertain COMMIT tracking before DB commit invocation');
check(uncertainCommit > committedReview && uncertainCommit < precommitReview,
  'Unknown database commit outcome is reviewed before ordinary enrollment failure');
check(source.includes('UC015_PACK_COMMIT_OUTCOME_UNKNOWN'),
  'Unknown commit outcome is auditable without falsely denying persisted rows');


check(price >= 0 && price < idpag && idpag < insert, 'Exact price before IDPAG and INSERT');
check(insert < commit && commit < committed && committed < postMail, 'Postcommit gating order');
check(source.includes("require_once PrismaWebLayout::path('inc/PackEnrollmentMoneyAllocator.php');"), 'Allocator loaded');
check(source.includes("require_once PrismaWebLayout::path('inc/PackEnrollmentPostCommitMailer.php');"), 'Postcommit helper loaded');
check(source.includes("$preuPack = $packPriceAllocation['pack_amount'];"), 'Exact pack amount');
check(source.includes("$preuCursos = $packPriceAllocation['original_amount'];"), 'Exact original amount');
check(source.includes("$preuCurs = $priceLine['payable'];"), 'Exact line payable');
check(source.includes("$descompteCurs = $priceLine['discount'];"), 'Exact line discount');
check(source.includes("$descomptePct = $priceLine['discount_percent'];"), 'Deterministic percentage');
check(source.includes('$totalPackLinesCents !== $preuPackCents'), 'Cents conserved before commit');
check(source.includes('PACK_BASE|%s PACK_DISCOUNT|%s PACK_DISCOUNT_PCT|%s PACK_TOTAL|%s'), 'Frozen DECIMAL text');
check(source.includes('bind_param("dsssssssssssssdsdsssissss",'), 'Typed academic metadata and exact decimal/IDPAG bindings');
check(!source.includes('$aux = round((float) $preuPack'), 'No float-based greedy allocation');
check(!source.includes('$preuCursos += $preuCursServidor'), 'No floating-point component sum');
check((source.slice(0, commit).match(/new MailSMTPComvive\(/g) || []).length === 3, 'Three approved pre-INSERT recovery SMTP calls retained');
check(source.indexOf('DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01') < insert, 'Pre-INSERT SMTP decision documented');
check((source.slice(commit).match(/new MailSMTPComvive\(/g) || []).length === 1, 'All later SMTP calls through postcommit helper');
const mailing = source.indexOf("if ($mailingBD == '1')", committed);
const location = source.indexOf('$cnsPoble = "SELECT ID FROM poblacions', committed);
check(postMail < mailing && mailing < location, 'Confirmed notices run before optional mailing/location work');
const batchStart = source.indexOf('$packPostCommitMails = [', committed);
check(batchStart > committed && batchStart < postMail, 'All notices prepared only after commit');
check((source.slice(batchStart, postMail).match(/\[\$username, \$password, \$nameUser, \$username, \$nomCognoms, \$email,/g) || []).length === 3, 'Three original postcommit recipients/ordered message arrays preserved');
check(source.includes("'resguard.secretaria@formacio.prisma.cat'") && source.includes("'inscripcions.prisma@gmail.com'"), 'Updated resguard destination and unchanged internal Gmail archive');
check(source.includes('UC015_PACK_POSTCOMMIT_MAIL_REVIEW'), 'Review status without student data');
check(source.includes('UC015_PACK_PRICE_REVIEW_REQUIRED'), 'Invalid commercial price logged without PII');
// Assert that the money column is sent as a decimal text parameter
// while the two UC087 academic fields follow DNI in the merged writer.
const bindings = source.match(/bind_param\("([dsbi]+)"\s*,\s*\$anyEd,\s*\$mesEd,\s*\$codiCursEd,([\s\S]*?)\);/);
check(bindings !== null, 'Actual 25-column enrollment prepared statement found');
const params = ('$anyEd,$mesEd,$codiCursEd,' + bindings[2])
  .split(',').map(v => v.trim()).filter(Boolean);
check(params.length === 25 && bindings[1].length === params.length, 'Each of 25 MySQL columns retains one binding');
const expectedMoneyColumn = params.indexOf('$preuCurs');
check(expectedMoneyColumn === 18 && bindings[1][expectedMoneyColumn] === 's',
  '19th bound parameter A_PAGAR remains precise DECIMAL text');
const idpagColumn = params.indexOf('$idPag');
check(idpagColumn === 20 && bindings[1][idpagColumn] === 'i',
  '21st IDPAG bound as signed integer, never floating-point double');
check(params[7] === '$uc087StudentType' && params[8] === '$uc087Issuer'
  && bindings[1][7] === 's' && bindings[1][8] === 's'
  && params[19] === '$usuariBD' && bindings[1][19] === 's',
  'Academic classification and exact prevalidated legacy account retain string bindings');
check(!source.includes('bind_param("dsssssssssssdsdssddssss",'),
  'Former double binding for IDPAG cannot silently return');


console.log(`UC015 PACK writer static contract: ${passed} PASS / 0 FAIL (source-only, no PHP runtime)`);
