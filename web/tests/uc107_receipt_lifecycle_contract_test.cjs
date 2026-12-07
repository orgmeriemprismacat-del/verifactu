'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-107 · PENDENT FINAL. Structural contract ONLY, no PHP execution/DB/network.
// Execute alongside the deferred PHP/MySQL/E2E suite at the end of development.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '..');
const get = (relative) => fs.readFileSync(sourcePath(path.join(root, relative)), 'utf8');
const receipt = get('inc/Uc107EnrollmentReceipt.php');
const batch = get('inc/Uc107EnrollmentBatchScope.php');
let checked = 0;

function check(label, assertion) {
    assertion();
    checked += 1;
}
function method(source, declaration) {
    const start = source.indexOf(declaration);
    assert.notEqual(start, -1, 'method missing: ' + declaration);
    const next = /\n    (?:public|private) (?:static )?function /g;
    next.lastIndex = start + declaration.length;
    const following = next.exec(source);
    return source.slice(start, following ? following.index : source.length);
}
function contains(label, text, expected) {
    check(label, () => assert.ok(text.includes(expected), 'missing: ' + expected));
}
function ordered(label, text, ...steps) {
    check(label, () => {
        let position = -1;
        for (const step of steps) {
            const next = text.indexOf(step, position + 1);
            assert.ok(next > position, 'expected in order: ' + step);
            position = next;
        }
    });
}

const begin = method(receipt, 'public function begin(');
const start = method(receipt, 'public function start():');
const startBatch = method(receipt, 'public static function startBatch(');
const startAllowed = method(receipt, 'public function assertStartAllowed():');
const reserve = method(receipt, 'public function recordIdpag(');
const complete = method(receipt, 'public function complete(');
const component = method(receipt, 'public function completeComponent(');
const exact = method(receipt, 'private function assertExactEnrollment(');
const durable = method(receipt, 'private function assertDurableJournalContext(');
const auto = method(receipt, 'private function assertAutocommit(');
const selected = method(receipt, 'private function assertSelectedDatabase(');
const lockProof = method(receipt, 'private function assertAcademicMutexOwned(');

ordered('begin preflight before reading durable attempt', begin,
    '$this->assertDurableJournalContext();',
    '$this->assertAcademicMutexOwned();', 'SELECT ACADEMIC_KEY');
contains('academic replay matches any IDPAG', begin, '$this->matching(null)');
contains('academic replay requires exact reserved IDPAG', begin,
    "(int) ($matches[0]['idpag'] ?? 0) !== $idpag");
contains('batch component never replays individual V2', begin,
    'UC107_BATCH_REVIEW_REQUIRED');
ordered('individual STARTED preflight before write', start,
    'UC107_BATCH_ATOMIC_CLAIM_REQUIRED', '$this->assertDurableJournalContext();',
    '$this->assertStartAllowed();', 'INSERT INTO uc107_enrollment_receipt');
ordered('direct PACK/GRUP bulk claims preflight before durable INSERT', startBatch,
    "$first->begin('')", '$receipt->assertStartAllowed();',
    'INSERT INTO uc107_enrollment_receipt');
contains('batch rejects foreign/mixed WEB scope', startBatch,
    '$receipt->database !== $first->database');
contains('batch members must have one immutable product payload', startBatch,
    'hash_equals($first->payloadHash, $receipt->payloadHash)');
contains('batch requires same mysqli handle', startBatch,
    '$receipt->db !== $db');
contains('batch rejects different channel', startBatch,
    '$channel !== $receipt->channel');
contains('batch refuses repeated academic component', startBatch,
    'isset($seen[$receipt->academicKey])');
ordered('precheck requires schema and held academic mutex', startAllowed,
    '$this->assertSelectedDatabase();', '$this->assertAcademicMutexOwned();',
    '$this->matching(null)');
ordered('reserved IDPAG requires academic mutex and autocommit', reserve,
    '$this->assertSelectedDatabase();', '$this->assertAcademicMutexOwned();',
    '$this->assertAutocommit();', 'UPDATE uc107_enrollment_receipt');
ordered('individual completion requires held academic mutex and exact row', complete,
    '$this->assertSelectedDatabase();', '$this->assertAcademicMutexOwned();',
    'UC107_BATCH_COMPONENT_TOKEN_FORBIDDEN',
    '$this->assertExactEnrollment($idpag, $id);',
    'self::confirmationToken(', '$this->saveReceipt(');
ordered('batch completion writes no per-member token', component,
    '$this->assertSelectedDatabase();', '$this->assertAcademicMutexOwned();',
    'UC107_INDIVIDUAL_RECEIPT_REQUIRES_TOKEN',
    '$this->assertExactEnrollment($idpag, $id);',
    '$this->saveReceipt($idpag, $id, null)');
contains('exact identity reads entire active academic key', exact,
    '$this->matching(null)');
contains('exact identity refuses conflicting row', exact,
    'UC107_RECEIPT_ENROLLMENT_MISMATCH');
ordered('durable context enforces same schema, autocommit and InnoDB', durable,
    '$this->assertSelectedDatabase();', '$this->assertAutocommit();',
    'information_schema.TABLES', 'UC107_INNODB_REQUIRED');
contains('durable context validates persistent IDPAG allocator engine', durable,
    "'inscripcions','uc107_enrollment_receipt','idpag_sequence'");
contains('durable context checks presence of singleton sequence row', durable,
    'SELECT EXISTS(SELECT 1 FROM idpag_sequence WHERE ID=1)');
contains('durable context rejects an uninitialized allocator', durable,
    'UC107_IDPAG_SEQUENCE_NOT_INITIALIZED');
contains('autocommit preflight must be exact', auto,
    "count($rows) !== 1 || (int) ($rows[0]['enabled'] ?? 0) !== 1");
contains('selected database uses the actual mysqli session', selected,
    "SELECT DATABASE()");
contains('schema mismatch rejects before effects', selected,
    'UC107_DATABASE_SCOPE_CHANGED');
contains('lock proof uses server-side IS_USED_LOCK', lockProof,
    'SELECT COALESCE(IS_USED_LOCK(?), 0) = CONNECTION_ID()');
contains('lock proof uses the exact academic mutex name', lockProof,
    "[$this->academicKey], ['owned']");
contains('lost/foreign lock denies any receipt action', lockProof,
    'UC107_LOCK_OWNERSHIP_LOST');

const receiptBatch = method(batch, 'public function startReceipts(');
const batchCompletion = method(batch, 'public function completeReceipt(');
const ack = method(batch, 'public function confirmPersisted(');
ordered('batch first proves same DB handle then starts receipts', receiptBatch,
    '$this->store->assertSameConnection($db);',
    'Uc107EnrollmentReceipt::startBatch(');
ordered('batch rejects reused ID before journal update', batchCompletion,
    'in_array($id, $this->completed, true)',
    '$this->receipts[$name]->completeComponent(');
contains('batch acknowledges unique enrollment IDs', ack,
    'array_unique($ids, SORT_NUMERIC)');
contains('batch acknowledges only the final persisted ID', ack,
    '($ids[count($ids) - 1] ?? null) !== $lastId');
ordered('batch keeps mutex until ACK', ack, '$this->assertOwned();', '$this->release();');

for (const [name, file, completeCall, ackCall] of [
    ['CURS', 'ajax/enviarInscripcio.php',
        '$uc107Attempt->complete(', '$uc107Scope->confirmPersisted('],
    ['USOC', 'ajax/enviarInscripcioAfiliat.php',
        '$uc107Attempt->complete(', '$uc107Scope->confirmPersisted('],
    ['TALLER', 'ajax/enviarInscripcioTaller.php',
        '$uc107Attempt->complete(', '$uc107Scope->confirmPersisted('],
    ['PACK', 'ajax/enviarInscripcioPack.php',
        '$uc107Batch->completeReceipt(', '$uc107Batch->confirmPersisted('],
    ['GRUP', 'DescompteGrup.php',
        '$uc107GroupBatch->completeReceipt(', '$uc107GroupBatch->confirmPersisted(']
]) {
    const writer = get(file);
    const receiptPosition = writer.lastIndexOf(completeCall);
    const commitPosition = writer.indexOf('$connexio->commitTransaction()', receiptPosition);
    const ackPosition = writer.indexOf(ackCall, commitPosition);
    check(name + ': receipt → business COMMIT → ACK', () => {
        assert.ok(receiptPosition >= 0 && commitPosition > receiptPosition
            && ackPosition > commitPosition);
    });
}
console.log('UC107 receipt lifecycle contract: ' + checked
    + ' structural checks PASS (NO PHP/DB/E2E execution)');
