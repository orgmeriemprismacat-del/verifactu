'use strict';

// Source-level safety net for the real procedural writer. No DB/HTTP/SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php'), 'utf8');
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
check(price >= 0 && price < idpag && idpag < insert, 'Exact price before IDPAG and INSERT');
check(insert < commit && commit < committed && committed < postMail, 'Postcommit gating order');
check(source.includes("require_once __DIR__ . '/../inc/PackEnrollmentMoneyAllocator.php';"), 'Allocator loaded');
check(source.includes("require_once __DIR__ . '/../inc/PackEnrollmentPostCommitMailer.php';"), 'Postcommit helper loaded');
check(source.includes("$preuPack = $packPriceAllocation['pack_amount'];"), 'Exact pack amount');
check(source.includes("$preuCursos = $packPriceAllocation['original_amount'];"), 'Exact original amount');
check(source.includes("$preuCurs = $priceLine['payable'];"), 'Exact line payable');
check(source.includes("$descompteCurs = $priceLine['discount'];"), 'Exact line discount');
check(source.includes("$descomptePct = $priceLine['discount_percent'];"), 'Deterministic percentage');
check(source.includes('$totalPackLinesCents !== $preuPackCents'), 'Cents conserved before commit');
check(source.includes('PACK_BASE|%s PACK_DISCOUNT|%s PACK_DISCOUNT_PCT|%s PACK_TOTAL|%s'), 'Frozen DECIMAL text');
check(source.includes('bind_param("dsssssssssssdsdssddssss",'), 'Payable bound as a decimal string');
check(!source.includes('$aux = round((float) $preuPack'), 'No float-based greedy allocation');
check(!source.includes('$preuCursos += $preuCursServidor'), 'No floating-point component sum');
check((source.slice(0, commit).match(/new MailSMTPComvive\(/g) || []).length === 3, 'Three approved pre-INSERT recovery SMTP calls retained');
check(source.indexOf('DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01') < insert, 'Pre-INSERT SMTP decision documented');
check((source.slice(commit).match(/new MailSMTPComvive\(/g) || []).length === 1, 'All later SMTP calls through postcommit helper');
check((source.match(/\$packPostCommitMails\[\] =/g) || []).length === 3, 'Three original postcommit messages preserved');
check(source.includes('UC015_PACK_POSTCOMMIT_MAIL_REVIEW'), 'Review status without student data');
check(source.includes('UC015_PACK_PRICE_REVIEW_REQUIRED'), 'Invalid commercial price logged without PII');

console.log(`UC015 PACK writer static contract: ${passed} PASS / 0 FAIL (source-only, no PHP runtime)`);
