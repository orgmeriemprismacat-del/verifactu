<?php
declare(strict_types=1);
// PENDENT FINAL. Simulated two-component receipt lifecycle, not MySQL.
if (extension_loaded('mysqli')) { echo "UC107 batch model SKIP: native mysqli enabled\n"; exit(0); }
require_once __DIR__ . '/fixtures/uc107_receipt_mysqli_model.php';
require_once __DIR__ . '/../app/inc/Uc107EnrollmentBatchScope.php';
final class BatchReceiptStore implements Uc107EnrollmentConnectionBoundStore
{
    public array $locks = [];
    public function __construct(private mysqli $db) {}
    public function databaseScope(): string { return 'web_dev'; }
    public function assertSameConnection(mysqli $db): void
    {
        if ($this->db !== $db) throw new RuntimeException('UC107_WRITE_CONNECTION_CHANGED');
    }
    public function acquire(string $name, int $seconds): bool
    {
        if (isset($this->locks[$name])) return false;
        $this->locks[$name] = true;
        $this->db->ownedLocks[$name] = true;
        return true;
    }
    public function assertOwned(string $name): void
    { if (!isset($this->locks[$name])) throw new RuntimeException('LOST'); }
    public function hasMatchingEnrollment(array $key): bool
    {
        foreach ($this->db->enrollments as $r) {
            if ([$r['dni'],$r['curs'],$r['any'],$r['mes']] === array_values($key)
                && in_array($r['state'], ['0','1'], true)) return true;
        }
        return false;
    }
    public function release(string $name): void
    {
        unset($this->locks[$name], $this->db->ownedLocks[$name]);
    }
}
$n = 0;
$check = static function(bool $ok, string $label) use (&$n): void { ++$n; if (!$ok) throw new LogicException($label); };
$a = ['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10'];
$b = array_replace($a,['curs'=>'TDAH']);
// A product batch must claim all participant STARTED receipts atomically.
$isolatedDb = new mysqli();
$isolated = new Uc107EnrollmentReceipt($isolatedDb,'web_dev',$a,'PACK',[
    'payloadHash'=>str_repeat('c',64), 'requestToken'=>str_repeat('f',64)
]);
try {
    $isolated->start();
    throw new LogicException('non-atomic PACK STARTED');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_BATCH_ATOMIC_CLAIM_REQUIRED',
        'standalone product receipt may not skip atomic batch claim');
}
$check($isolatedDb->attempts === [] && $isolatedDb->writes === 0,
    'forbidden product start() leaves no orphan durable claim');
// Calling static startBatch directly must also fail closed if its durable
// statement would otherwise run on a nontransactional/missing schema.
$firstClaim=new Uc107EnrollmentReceipt($isolatedDb,'web_dev',$a,'PACK',[
    'payloadHash'=>str_repeat('d',64),'requestToken'=>str_repeat('e',64)
]);
$isolatedDb->autocommitFlag=0;
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch STARTED allowed without autocommit');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_JOURNAL_REQUIRES_AUTOCOMMIT',
        'direct atomic batch validates autocommit preflight');
}
$isolatedDb->autocommitFlag=1;
$isolatedDb->receiptEngine='MyISAM';
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch STARTED allowed MyISAM');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_INNODB_REQUIRED',
        'direct atomic batch rejects nontransactional receipt table');
}
$isolatedDb->receiptEngine=null;
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch STARTED allowed missing receipt table');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_JOURNAL_SCHEMA_REQUIRED',
        'direct atomic batch rejects missing receipt table');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'unsafe direct batch preflight leaves no orphan STARTED');
// A different selected schema, even on the same mysqli object, must fail
// before any product claim, and mixed component schema scopes are forbidden.
$isolatedDb->receiptEngine='InnoDB';
// A product must refuse durable batch STARTED for a missing/MyISAM or
// uninitialized global IDPAG allocator, before any component can be claimed.
$isolatedDb->sequenceEngine=null;
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch allowed missing IDPAG sequence');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_JOURNAL_SCHEMA_REQUIRED',
        'batch preflight rejects missing allocator');
}
$isolatedDb->sequenceEngine='MyISAM';
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch allowed MyISAM IDPAG allocator');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_INNODB_REQUIRED',
        'batch preflight rejects nontransactional allocator');
}
$isolatedDb->sequenceEngine='InnoDB';
$isolatedDb->sequenceInitialized=false;
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('batch allowed uninitialized IDPAG allocator');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_IDPAG_SEQUENCE_NOT_INITIALIZED',
        'batch preflight rejects missing singleton sequence row');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'allocator failure cannot leave partial PACK/GRUP STARTED');
$isolatedDb->sequenceInitialized=true;
$isolatedDb->selectedDatabase='web_pre';
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('wrong selected schema allowed batch claim');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_DATABASE_SCOPE_CHANGED',
        'direct batch start respects selected WEB schema');
}
$isolatedDb->selectedDatabase='web_dev';
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim]);
    throw new LogicException('product STARTED accepted without academic GET_LOCK');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_LOCK_OWNERSHIP_LOST',
        'direct batch preflight requires first component named mutex');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'missing product mutex leaves no STARTED claim');
$firstLock=Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($a),'web_dev');
$isolatedDb->ownedLocks[$firstLock]=true;
$mixedSchemaComponent=new Uc107EnrollmentReceipt($isolatedDb,'web_pre',$b,'PACK',[
    'payloadHash'=>str_repeat('d',64),'requestToken'=>str_repeat('b',64)
]);
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim,$mixedSchemaComponent]);
    throw new LogicException('mixed WEB scopes allowed one batch statement');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_INVALID_BATCH_RECEIPT',
        'same session cannot mix academic mutexes of two WEB schemas');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'mixed-schema product batch leaves no partial STARTED claims');
// Even with one session, one schema and the same channel, two product
// payloads are not one academic batch; refuse before any durable write.
$otherPayloadComponent=new Uc107EnrollmentReceipt($isolatedDb,'web_dev',$b,'PACK',[
    'payloadHash'=>str_repeat('0',64),'requestToken'=>str_repeat('9',64)
]);
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim,$otherPayloadComponent]);
    throw new LogicException('different product payloads accepted as one batch');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_INVALID_BATCH_RECEIPT',
        'mixed-product payloads cannot share one atomic receipt batch');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'mixed-product refusal leaves no partial STARTED claims');
// Holding the FIRST participant lock is not proof for a later participant.
$secondWithoutLock=new Uc107EnrollmentReceipt($isolatedDb,'web_dev',$b,'PACK',[
    'payloadHash'=>str_repeat('d',64),'requestToken'=>str_repeat('1',64)
]);
try {
    Uc107EnrollmentReceipt::startBatch($isolatedDb,[$firstClaim,$secondWithoutLock]);
    throw new LogicException('product STARTED allowed with missing second academic lock');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_LOCK_OWNERSHIP_LOST',
        'atomic batch requires same-session GET_LOCK for every member');
}
$check($isolatedDb->attempts===[] && $isolatedDb->writes===0,
    'loss of a later component mutex does not strand first STARTED claim');



$db = new mysqli(); $store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
$batch->startReceipts($db, 'PACK', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', str_repeat('c',64));
$check(count($db->attempts) === 2, 'durable claim for every component before allocation');
$heldLocks=$db->ownedLocks;
$db->ownedLocks=[];
try {
    $batch->recordIdpag(17);
    throw new LogicException('batch reserved IDPAG after losing academic locks');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_LOCK_OWNERSHIP_LOST',
        'batch reservation requires actual server-side mutex ownership');
}
$check(count(array_filter($db->attempts,
    static fn(array $row): bool => $row['status']==='ID_RESERVED'))===0,
    'lost mutex cannot checkpoint even one batch member');
$db->ownedLocks=$heldLocks;
$db->autocommitFlag=0;
try {
    $batch->recordIdpag(17);
    throw new LogicException('batch recorded IDPAG under disabled autocommit');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_JOURNAL_REQUIRES_AUTOCOMMIT',
        'batch component reservation rejects disabled autocommit');
}
$check(count(array_filter($db->attempts,
    static fn(array $row): bool => $row['status']==='ID_RESERVED'))===0,
    'no participant reservation partially written on autocommit failure');
$db->autocommitFlag=1;
$db->selectedDatabase='web_pre';
try {
    $batch->recordIdpag(17);
    throw new LogicException('wrong selected WEB schema reserved IDPAG');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_DATABASE_SCOPE_CHANGED',
        'batch cannot reserve an IDPAG after a schema switch');
}
$check(count(array_filter($db->attempts, static fn(array $r): bool => $r['status']==='ID_RESERVED'))===0,
    'wrong-schema reservation does not change any batch component');
$db->selectedDatabase='web_dev';
$batch->recordIdpag(17);
foreach ($db->attempts as $r) $check($r['status'] === 'ID_RESERVED' && $r['idpag'] === 17, 'shared IDPAG checkpoint');
foreach ([$a,$b] as $i=>$key) {
    $db->enrollments[] = $key+['id'=>91+$i,'idpag'=>17,'state'=>'0'];
    $batch->completeReceipt($key, 91+$i);
}
foreach ($db->attempts as $r) $check($r['status'] === 'COMMITTED' && $r['token'] === null, 'no alternate component token');
$batch->confirmPersisted(92);
$check($store->locks === [], 'successful receipt batch unlocks all keys');
// Even when a valid key is provided accidentally, an existing PACK
// component cannot be recovered as an individual COURSE V2 token.
$componentLock=Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($a),'web_dev');
$productRequestKey='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$db->ownedLocks[$componentLock]=true;
$componentReplay=new Uc107EnrollmentReceipt($db,'web_dev',$a,'PACK',[
    'payloadHash'=>str_repeat('c',64),
    'requestToken'=>hash('sha256',$productRequestKey.'|'.$componentLock),
]);
$beforeComponentReplayWrites=$db->writes;
try {
    $componentReplay->begin('synthetic-valid-master-key');
    throw new LogicException('PACK component reissued a COURSE bearer');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_BATCH_REVIEW_REQUIRED',
        'PACK member cannot reissue individual confirmation even with key');
}
$check($db->writes===$beforeComponentReplayWrites,
    'failed component recovery makes no additional durable write');
unset($db->ownedLocks[$componentLock]);

// A one-person GRUP has an IDPAG with exactly one academic row. Before the
// channel guard, begin(validKey) could incorrectly create an individual V2
// because the generic individual replay recovery saw a unique enrollment.
$singleDb=new mysqli(); $singleStore=new BatchReceiptStore($singleDb);
$singleKey=str_repeat('g',32);
$single=Uc107EnrollmentBatchScope::begin($singleStore,[$a]);
$single->startReceipts($singleDb,'GRUP',$singleKey,str_repeat('d',64));
$single->recordIdpag(200);
$singleDb->enrollments[]=$a+['id'=>201,'idpag'=>200,'state'=>'0'];
$single->completeReceipt($a,201);
$single->confirmPersisted(201);
$oneLock=Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($a),'web_dev');
$singleDb->ownedLocks[$oneLock]=true;
$oneReplay=new Uc107EnrollmentReceipt($singleDb,'web_dev',$a,'GRUP',[
    'payloadHash'=>str_repeat('d',64),
    'requestToken'=>hash('sha256',$singleKey.'|'.$oneLock),
]);
$singleBefore=$singleDb->writes;
try {
    $oneReplay->complete(200,201,'synthetic-valid-master-key');
    throw new LogicException('GRUP component minted individual token via complete');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_BATCH_COMPONENT_TOKEN_FORBIDDEN',
        'GRUP component cannot use individual receipt completion');
}
try {
    $oneReplay->begin('synthetic-valid-master-key');
    throw new LogicException('single-member GRUP minted individual V2');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_BATCH_REVIEW_REQUIRED',
        'single-member GRUP cannot be mistaken for individual COURSE replay');
}
$check($singleDb->writes===$singleBefore,
    'single-member GRUP replay does not rewrite component receipt');
unset($singleDb->ownedLocks[$oneLock]);

try { Uc107EnrollmentBatchScope::begin($store, [$a,$b]); throw new LogicException('missing duplicate'); }
catch (RuntimeException $e) { $check($e->getMessage() === 'UC107_EXISTING_ACTIVE_ENROLLMENT', 'new product request cannot duplicate active components'); }

$db = new mysqli(); $store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
$batch->startReceipts($db, 'GRUP', str_repeat('a',32), str_repeat('c',64));
$batch->recordIdpag(18);
$batch->release(new RuntimeException('SYNTHETIC_SMTP_UNCERTAIN'));
$writes = $db->writes;
$retry = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
try {
    $retry->startReceipts($db,'GRUP',str_repeat('b',32),str_repeat('c',64));
    throw new LogicException('missing uncertain-attempt refusal');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_ATTEMPT_REVIEW_REQUIRED', 'different request key cannot bypass uncertain participant');
} finally { $retry->release(); }
$check($db->writes === $writes && count($db->attempts) === 2, 'no second allocation claim or SMTP authorization');
$check($store->locks === [], 'refusal path releases all locks');
// PENDENT FINAL: arbitrary/duplicate IDs are not proof of a committed batch.
// These synthetics do not replace the product COMMIT or MySQL two-session test.
$db = new mysqli(); $store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
$batch->startReceipts($db,'PACK',str_repeat('e',32),str_repeat('c',64));
$batch->recordIdpag(19);
$db->enrollments[]=$a+['id'=>101,'idpag'=>19,'state'=>'0'];
// A scope-held lock is not sufficient if the physical session loses GET_LOCK.
$keyA=Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($a),'web_dev');
unset($db->ownedLocks[$keyA]);
try {
    $batch->completeReceipt($a,101);
    throw new LogicException('batch completed receipt after losing academic lock');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_LOCK_OWNERSHIP_LOST',
        'batch component complete requires ownership on same mysqli');
}
$db->ownedLocks[$keyA]=true;
// Competing legacy enrollment bypasses UC107 lock with another IDPAG:
// do not commit the otherwise matching member's receipt.
$db->enrollments[]=$a+['id'=>909,'idpag'=>909,'state'=>'0'];
try {
    $batch->completeReceipt($a,101);
    throw new LogicException('different-IDPAG academic duplicate acknowledged');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_RECEIPT_ENROLLMENT_MISMATCH',
        'batch refuses active academic duplicate on another IDPAG');
}
array_pop($db->enrollments);
try {
    $batch->completeReceipt($a,999);
    throw new LogicException('component receipt bound to unrelated ID');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_RECEIPT_ENROLLMENT_MISMATCH',
        'component must match the original academic row and IDPAG');
}
$batch->completeReceipt($a,101);
try {
    $batch->completeReceipt($b,101);
    throw new LogicException('duplicate participant enrollment id accepted');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_INVALID_BATCH_RECEIPT',
        'two academic components cannot reuse the same ID_INSC');
}
$check(count(array_filter($db->attempts,static fn($x)=>$x['status']==='COMMITTED'))===1,
    'duplicate ID rejected before second receipt mutation');
try {
    $batch->confirmPersisted(101);
    throw new LogicException('incomplete batch acknowledged');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='UC107_BATCH_RECEIPT_INCOMPLETE',
        'one committed component never acknowledges two');
}
$db->enrollments[]=$b+['id'=>102,'idpag'=>19,'state'=>'0'];
$batch->completeReceipt($b,102);
foreach ([999,101] as $wrongLast) {
    try {
        $batch->confirmPersisted($wrongLast);
        throw new LogicException('unrelated/older last insert ID accepted');
    } catch (RuntimeException $e) {
        $check($e->getMessage()==='UC107_BATCH_RECEIPT_INCOMPLETE',
            'acknowledgment requires the final completed component ID');
    }
}
$check(count($store->locks)===2,'incorrect final acknowledgment retains locks');
$batch->confirmPersisted(102);
$check($store->locks===[],'correct last component ID releases all locks');

// PENDENT FINAL: a second-component INSERT failure must roll back BOTH
// STARTED claims before any IDPAG/SMTP, without an orphan pending receipt.
$db = new mysqli();
$db->failBatchComponent = 2;
$store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
try {
    $batch->startReceipts($db, 'PACK', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', str_repeat('c',64));
    throw new LogicException('missing failed atomic claim');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_JOURNAL_WRITE_FAILED',
        'failed second claim refuses the whole batch');
} finally { $batch->release(); }
$check($db->attempts === [] && $db->writes === 0,
    'no first-component STARTED claim survives a failed second component');
$check($store->locks === [], 'failed atomic claim releases all academic locks');
// PENDENT FINAL: a second (same-schema) connection MUST NOT write receipts
// while the academic named locks belong to the first MySQL session.
$db = new mysqli();
$store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
$foreign = new mysqli();
try {
    $batch->startReceipts($foreign, 'PACK', str_repeat('a',32), str_repeat('c',64));
    throw new LogicException('missing connection mismatch refusal');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_WRITE_CONNECTION_CHANGED',
        'second mysqli session cannot borrow the academic locks');
} finally { $batch->release(); }
$check($db->writes === 0 && $foreign->writes === 0
    && $db->attempts === [] && $foreign->attempts === [],
    'no durable receipt claim on either connection');
$check($store->locks === [], 'second-session refusal unlocks all components');

// A positive last insert ID is not sufficient to acknowledge a batch that
// has not claimed and committed EVERY component.
$db = new mysqli();
$store = new BatchReceiptStore($db);
$batch = Uc107EnrollmentBatchScope::begin($store, [$a,$b]);
try {
    $batch->confirmPersisted(99);
    throw new LogicException('missing empty-batch refusal');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_BATCH_RECEIPT_INCOMPLETE',
        'cannot acknowledge an empty batch with an arbitrary insert ID');
} finally { $batch->release(); }
$check($store->locks === [] && $db->writes === 0,
    'empty-batch acknowledgment refusal leaves no side effects');
echo "UC107 batch receipt model: {$n} checks PASS (synthetic only)\n";
