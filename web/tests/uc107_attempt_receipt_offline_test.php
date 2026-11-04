<?php
declare(strict_types=1);
// PENDENT FINAL. Deterministic mysqli model, NOT a SQL/MySQL/concurrency test.
if (extension_loaded('mysqli')) {
    echo "UC107 receipt model SKIP: run with php -n, then run the separate MySQL package\n";
    exit(0);
}
require_once __DIR__ . '/fixtures/uc107_receipt_mysqli_model.php';
require_once __DIR__ . '/../app/inc/Uc107EnrollmentReceipt.php';
$n = 0;
$check = static function(bool $ok, string $label) use (&$n): void {
    ++$n; if (!$ok) throw new LogicException($label);
};
$expect = static function(callable $action, string $code) use ($check): void {
    try { $action(); } catch (RuntimeException $e) { $check($e->getMessage() === $code, $code); return; }
    throw new LogicException('missing refusal');
};
$db = new mysqli();
$identity = ['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10'];
$request = ['dni'=>'X123A','codiCurs'=>'TEA','any'=>'2026','edicio'=>'10','requestToken'=>str_repeat('a',64)];
$make = static fn(array $r) => new Uc107EnrollmentReceipt($db, 'web_dev', $identity, 'CURS', $r);
$db->operationalJournalPresent = false;
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_JOURNAL_SCHEMA_REQUIRED');
$expect(fn() => $make($request)->start(), 'UC107_JOURNAL_SCHEMA_REQUIRED');
$check($db->writes === 0, 'missing UC106 operational journal refuses before durable UC107 claim');
$db->operationalJournalPresent = true;
// A missing/nontransactional or uninitialized IDPAG sequence must be denied
// BEFORE a durable UC107 STARTED claim or UC106 operational attempt.
$db->sequenceEngine=null;
$expect(fn() => $make($request)->begin('synthetic-key'),
    'UC107_JOURNAL_SCHEMA_REQUIRED');
$db->sequenceEngine='MyISAM';
$expect(fn() => $make($request)->start(),
    'UC107_INNODB_REQUIRED');
$db->sequenceEngine='InnoDB';
$db->sequenceInitialized=false;
$expect(fn() => $make($request)->start(),
    'UC107_IDPAG_SEQUENCE_NOT_INITIALIZED');
$check($db->writes===0, 'unsafe IDPAG sequence never creates a STARTED claim');
$db->sequenceInitialized=true;
// A direct start() cannot bypass the same durable context required by begin().
$db->receiptEngine='MyISAM';
$expect(fn() => $make($request)->start(), 'UC107_INNODB_REQUIRED');
$db->receiptEngine='InnoDB';
$db->autocommitFlag=0;
$expect(fn() => $make($request)->start(), 'UC107_JOURNAL_REQUIRES_AUTOCOMMIT');
$check($db->writes===0, 'direct STARTED claim forbidden without durable context');
$db->autocommitFlag=1;
$attempt = $make($request);
// A logically scoped academic key must match DATABASE() on the actual
// mysqli connection; a same-handle schema switch is not a valid request.
$db->selectedDatabase = 'web_pre';
$expect(fn() => $make($request)->begin('synthetic-key'),
    'UC107_DATABASE_SCOPE_CHANGED');
$expect(fn() => $attempt->start(), 'UC107_DATABASE_SCOPE_CHANGED');
$check($db->writes === 0, 'wrong selected WEB database cannot claim STARTED');
$db->selectedDatabase = 'web_dev';
$academicLock=Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($identity),'web_dev');
$foreignSession=new mysqli();
$foreignSession->ownedLocks[$academicLock]=true;
$expect(fn() => $attempt->begin('synthetic-key'), 'UC107_LOCK_OWNERSHIP_LOST');
$expect(fn() => $attempt->start(), 'UC107_LOCK_OWNERSHIP_LOST');
$check($foreignSession->ownedLocks[$academicLock]===true,
    'mutex owned by another mysqli session does not authorize this receipt');
$check($db->writes===0, 'missing academic lock cannot inspect or claim a receipt');
$db->ownedLocks[$academicLock]=true;
$check($attempt->begin('synthetic-key') === null && $db->writes === 0, 'inspection does not claim before price guards');
$attempt->start();
unset($db->ownedLocks[$academicLock]);
$expect(fn() => $attempt->recordIdpag(17), 'UC107_LOCK_OWNERSHIP_LOST');
$check($db->writes===1, 'lost mutex cannot reserve a durable IDPAG');
$db->ownedLocks[$academicLock]=true;
$db->autocommitFlag=0;
$expect(fn() => $attempt->recordIdpag(17), 'UC107_JOURNAL_REQUIRES_AUTOCOMMIT');
$check($db->writes===1, 'IDPAG checkpoint never attempted under disabled autocommit');
$db->autocommitFlag=1;
$attempt->recordIdpag(17);
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$check($db->writes === 2, 'uncertain attempt never reserves or sends again');
$other = array_replace($request, ['requestToken'=>str_repeat('b',64)]);
$expect(fn() => $make($other)->start(), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$changed = array_replace($request, ['codiCurs'=>'OTHER']);
$expect(fn() => $make($changed)->begin('synthetic-key'), 'UC107_REQUEST_PAYLOAD_CONFLICT');
$db->enrollments[] = ['id'=>91,'idpag'=>17,'dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10','state'=>'0'];
$db->selectedDatabase='web_pre';
$expect(fn() => $attempt->complete(17,91,'synthetic-key'),
    'UC107_DATABASE_SCOPE_CHANGED');
$expect(fn() => $attempt->recordIdpag(19), 'UC107_DATABASE_SCOPE_CHANGED');
$check($db->attempts[hash('sha256', $request['requestToken'])]['status']==='ID_RESERVED',
    'wrong WEB database cannot mutate a reserved enrollment receipt');
$db->selectedDatabase='web_dev';
unset($db->ownedLocks[$academicLock]);
$expect(fn() => $attempt->complete(17,91,'synthetic-key'),
    'UC107_LOCK_OWNERSHIP_LOST');
$check($db->attempts[hash('sha256', $request['requestToken'])]['status']==='ID_RESERVED',
    'lost mutex cannot complete a matching individual receipt');
$db->ownedLocks[$academicLock]=true;
$expect(fn() => $attempt->complete(17, 999, 'synthetic-key'),
    'UC107_RECEIPT_ENROLLMENT_MISMATCH');
$expect(fn() => $attempt->complete(18, 91, 'synthetic-key'),
    'UC107_RECEIPT_ENROLLMENT_MISMATCH');
$check($db->attempts[hash('sha256', $request['requestToken'])]['status'] === 'ID_RESERVED',
    'mismatched enrollment or IDPAG does not commit a receipt');
// Simulate another legacy path inserting the same active academic key under
// a DIFFERENT IDPAG, without using the UC107 named mutex.
$db->enrollments[]=['id'=>99,'idpag'=>99,'dni'=>'X123A','curs'=>'TEA',
    'any'=>2026,'mes'=>'10','state'=>'0'];
$expect(fn() => $attempt->complete(17,91,'synthetic-key'),
    'UC107_RECEIPT_ENROLLMENT_MISMATCH');
$check($db->attempts[hash('sha256', $request['requestToken'])]['status'] === 'ID_RESERVED',
    'different-IDPAG academic duplicate is never acknowledged');
array_pop($db->enrollments);
$expect(fn() => $attempt->completeComponent(17, 91),
    'UC107_INDIVIDUAL_RECEIPT_REQUIRES_TOKEN');
$check($db->attempts[hash('sha256', $request['requestToken'])]['status'] === 'ID_RESERVED',
    'individual writer cannot commit a tokenless component receipt');
$token = $attempt->complete(17, 91, 'synthetic-key');
$writes = $db->writes;
$check($make($request)->begin('synthetic-key') === $token && $db->writes === $writes, 'same committed receipt, no new effects');
unset($db->ownedLocks[$academicLock]);
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_LOCK_OWNERSHIP_LOST');
$check($db->writes===$writes, 'original token cannot replay without session-owned academic lock');
$db->ownedLocks[$academicLock]=true;
// A second active academic row on ANOTHER IDPAG prevents replay of even
// the original token until the conflicting academic state is reconciled.
$db->enrollments[]=['id'=>99,'idpag'=>99,'dni'=>'X123A','curs'=>'TEA',
    'any'=>2026,'mes'=>'10','state'=>'1'];
$expect(fn() => $make($request)->begin('synthetic-key'),
    'UC107_ATTEMPT_REVIEW_REQUIRED');
$check($db->writes === $writes, 'different-IDPAG duplicate cannot mint or rewrite V2 on replay');
array_pop($db->enrollments);
$check($make($request)->begin('synthetic-key') === $token,
    'original confirmed token remains reusable after explicit academic conflict resolution');
$expect(fn() => $make($other)->start(), 'UC107_EXISTING_ACTIVE_ENROLLMENT');
$encoded = json_encode($db->attempts);
$check(!str_contains($encoded, $request['requestToken']) && !str_contains($encoded, 'X123A'), 'no raw capability or identity in journal');
$db->enrollments[] = ['id'=>92,'idpag'=>17,'dni'=>'Y456B','curs'=>'TEA','any'=>2026,'mes'=>'10','state'=>'0'];
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$db->enrollments = [];
$db->attempts[hash('sha256', $request['requestToken'])]['status'] = 'RECONCILED_ABORTED';
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_RECONCILED_REQUEST_RETIRED');
$fresh = $make($other);
$check($fresh->begin('synthetic-key') === null, 'new capability can be inspected after explicit reconciliation');
$fresh->start();
$check(count($db->attempts) === 2, 'reconciled history preserved instead of deletion');
echo "UC107 receipt model: {$n} checks PASS (synthetic only)\n";
