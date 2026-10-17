<?php
declare(strict_types=1);

// PHP -n: fake the mysqli connection and UC020d/UC020c transaction endpoints,
// but execute the production pricing, ticket and immutable fiscal policies.
// No SQL, Redsys, SMTP, AEAT, actual claim or enrollment is performed.
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Run with php -n to isolate synthetic mysqli\n");
    exit(2);
}
final class mysqli {
    public array $events = [];
    public bool $inTransaction = true;
    public bool $claimed = false;
    public bool $failClaim = false;
    public bool $failSecondInsert = false;
    public bool $failPreflight = false;
    public bool $failClaimSchema = false;
}
// Simulate the strict class capability introduced by the UC020d owner #1052.
// It is NOT an alternative to the real SELECT FOR UPDATE + CAS implementation.
final class CoursePromotionClaimFingerprint {
    public static function matches(mixed $expected, array $lockedRow): bool {
        return is_string($expected) && preg_match('/^[a-f0-9]{64}$/D', $expected) === 1;
    }
}
final class CourseRegistrationPromotionGuard {
    public static function singleCodeAccumulation(mixed $value): int {
        if (!in_array($value, [0, 1, '0', '1'], true)) {
            throw new RuntimeException('BAD_ACUM');
        }
        return (int) $value;
    }
    public static function assertTransactionalTables(mysqli $db): void {
        $db->events[]='coupon_tables_preflight';
        if ($db->failClaimSchema) throw new RuntimeException('COUPON_SCHEMA_NOT_READY');
    }
    public static function claimUnique(mysqli $db, array $promotion): void {
        if (!$db->inTransaction) throw new RuntimeException('UC107_OUTER_TX_REQUIRED');
        $db->events[] = 'claim';
        if ($db->failClaim) throw new RuntimeException('UC020D_CAS_FAILED');
        $db->claimed = true;
    }
}
final class CourseTemporalPromotionEnrollment {
    public static function assertAvailable(mysqli $db): void {
        $db->events[]='temporal_preflight';
        if ($db->failPreflight) throw new RuntimeException('TEMPORAL_SCHEMA_NOT_READY');
    }
}
final class CourseTemporalStackedSnapshotEnrollment {
    public static function assertAvailable(mysqli $db): void {
        $db->events[]='stacked_preflight';
    }
    public static function insertPair(
        mysqli $db, array $temporal, array $row, int $idInsc, int $idpag
    ): void {
        if (!$db->inTransaction || !$db->claimed) {
            throw new RuntimeException('UNCLAIMED_SNAPSHOT');
        }
        $db->events[] = 'temporal_insert';
        if ($db->failSecondInsert) {
            $db->events[] = 'stacked_failed';
            throw new RuntimeException('SECOND_INSERT_FAILED');
        }
        $db->events[] = 'stacked_insert';
    }
}

require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionProof.php';
require_once dirname(__DIR__) . '/inc/CourseTemporalStackedClaimTicket.php';
require_once dirname(__DIR__, 2) . '/sif/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/sif/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php';

use Prisma\Sif\Repository\TemporalCourseStackedSnapshotPolicy;

$checks = 0;
$pass = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new LogicException('FAIL '.$label);
    ++$checks;
};
$reject = static function (callable $cb, string $expected) use (&$checks): void {
    try { $cb(); }
    catch (RuntimeException $e) {
        if ($e->getMessage() !== $expected) {
            throw new LogicException('Unexpected exception '.$e->getMessage().' expected '.$expected,0,$e);
        }
        ++$checks;
        return;
    }
    throw new LogicException('Expected fail closed: '.$expected);
};
$rule=['ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00','START_EPOCH'=>'100','END_EPOCH'=>'300'];
$proof=CourseTemporalPromotionProof::fromSelectedRow(
    $rule,4,'ABC','30','OCT','100.00',200
);
$promotion=[
    'kind'=>'UNIQUE','acum'=>1,'id'=>42,'code'=>'AUTUMN10',
    'row_fingerprint'=>str_repeat('a',64),'base_price_proof'=>str_repeat('b',64),
    'base_price_id'=>4,'base_price_cents'=>10000,
    'mode'=>'PERCENT','pct'=>10,'net_cents'=>9000
];
$firstRow=[
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT',
    'ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'30',
    'ENROLLMENT_EDITION'=>'OCT','RULE_VALID_FROM_EPOCH'=>'100',
    'RULE_VALID_TO_EPOCH'=>'300','RULE_EVALUATED_AT_EPOCH'=>'200',
    'PERCENTATGE'=>'20','BASE_AMOUNT'=>'100.00',
    'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'RULE_FINGERPRINT'=>$proof['rule_fingerprint']
];
// Read-only preflight must be completed before IDPAG or mail reservation.
$db=new mysqli(); $db->failClaimSchema=true;
$reject(static fn()=>CourseTemporalStackedClaimTicket::assertBeforeReservation($db),
    'COUPON_SCHEMA_NOT_READY');
$pass($db->events===['coupon_tables_preflight'] && !$db->claimed,
    'UC020d schema failure blocks both snapshots before side effects');
$db=new mysqli();
CourseTemporalStackedClaimTicket::assertBeforeReservation($db);
$pass($db->events===['coupon_tables_preflight','temporal_preflight','stacked_preflight']
    && !$db->claimed,'both immutable schemas preflighted before side effects');
$db=new mysqli(); $db->failPreflight=true;
$reject(static fn()=>CourseTemporalStackedClaimTicket::assertBeforeReservation($db),
    'TEMPORAL_SCHEMA_NOT_READY');
$pass($db->events===['coupon_tables_preflight','temporal_preflight']
    && !$db->claimed,
    'schema absence blocks all further work');
foreach ([
    ['mode'=>'PERCENT','pct'=>10,'solo'=>9000,'final'=>'72.00','cut'=>'8.00'],
    ['mode'=>'AMOUNT','pct'=>null,'solo'=>9500,'final'=>'75.00','cut'=>'5.00'],
    ['mode'=>'FIXED','pct'=>null,'solo'=>7000,'final'=>'70.00','cut'=>'10.00'],
] as $variant) {
    $db=new mysqli();
    $p=array_replace($promotion,['mode'=>$variant['mode'],
        'pct'=>$variant['pct'],'net_cents'=>$variant['solo']]);
    $ticket=CourseTemporalStackedClaimTicket::claim($db,$p,$proof,$variant['final']);
    $pass($db->events===['claim'] && $db->claimed, 'UC020d claims before writes');
    $reject(static fn()=> $ticket->assertPairWritten(),'COURSE_STACKED_PAIR_NOT_WRITTEN');
    // Outside this unit, UC107 inserts the actual enrollment row here.
    $db->events[]='enrollment_insert';
    $row=$ticket->insertPair($db,91,8123,$variant['final']);
    $pass($db->events===['claim','enrollment_insert','temporal_insert','stacked_insert'],
        'claim/enrollment/both proofs are in strict order');
    $pass($row['FINAL_NET_AMOUNT']===$variant['final']
        && $row['COUPON_DISCOUNT_AMOUNT']===$variant['cut'],
        'final net and second reduction frozen exactly');
    $fiscal=TemporalCourseStackedSnapshotPolicy::fromRows($row,$firstRow,
        ['ID'=>91,'CURS'=>'ABC','MES'=>'OCT','TIPUS_DESC'=>20,
            'A_PAGAR'=>$variant['final']],[],8123);
    $pass(count($fiscal['components'])===2
        && $fiscal['components'][1]['amount']===$variant['cut'],
        'SIF verifies same immutable components');
    $ticket->assertPairWritten(); $pass(true,'commit guard accepts completed writer');
    $reject(static fn()=> $ticket->insertPair($db,91,8123,$variant['final']),
        'COURSE_STACKED_TICKET_ALREADY_USED');
}
// No CAS when the confirmed price or provenance is stale.
foreach ([
    ['promotion'=>[], 'net'=>'80.00','error'=>'COURSE_STACKED_PRICE_RECONFIRM'],
    ['promotion'=>['acum'=>0], 'net'=>'72.00',
        'error'=>'COURSE_STACKED_VALIDATED_SOURCE_REQUIRED'],
    ['promotion'=>['base_price_cents'=>20000], 'net'=>'72.00',
        'error'=>'COURSE_STACKED_VALIDATED_PRICE_MISMATCH'],
    ['promotion'=>['row_fingerprint'=>'not-a-sha'], 'net'=>'72.00',
        'error'=>'COURSE_STACKED_VALIDATED_SOURCE_REQUIRED'],
    ['promotion'=>[], 'net'=>'72.0', 'error'=>'COURSE_STACKED_MONEY_INVALID'],
] as $bad) {
    $db=new mysqli();
    $p=array_replace($promotion,$bad['promotion']);
    $reject(static fn()=>CourseTemporalStackedClaimTicket::claim(
        $db,$p,$proof,$bad['net']),$bad['error']);
    $pass($db->events===[], 'bad quote does not consume a coupon');
}
// Owner CAS failure never creates a ticket; UC107 rollback is mandatory.
$db=new mysqli(); $db->failClaim=true;
$reject(static fn()=>CourseTemporalStackedClaimTicket::claim(
    $db,$promotion,$proof,'72.00'), 'UC020D_CAS_FAILED');
$pass($db->events===['claim']&&!$db->claimed,'CAS error cannot freeze commercial rows');
// The owner CAS must refuse a missing UC107 transaction (fake assertion).
$db=new mysqli(); $db->inTransaction=false;
$reject(static fn()=>CourseTemporalStackedClaimTicket::claim(
    $db,$promotion,$proof,'72.00'), 'UC107_OUTER_TX_REQUIRED');
$pass($db->events===[] && !$db->claimed,
    'claim cannot proceed outside the owner transaction');
// Enrollment and payment IDs must be positive; no pair can be written.
foreach ([[0,8123],[91,0]] as [$insc,$idpag]) {
    $db=new mysqli();
    $ticket=CourseTemporalStackedClaimTicket::claim(
        $db,$promotion,$proof,'72.00');
    $reject(static fn()=> $ticket->insertPair($db,$insc,$idpag,'72.00'),
        'COURSE_STACKED_TRANSACTION_CONTEXT_CHANGED');
    $pass($db->events===['claim'], 'invalid enrollment/IDPAG never writes proofs');
}
// A ticket is tied to the very same connection, cannot be reused or replayed.
$db=new mysqli(); $ticket=CourseTemporalStackedClaimTicket::claim(
    $db,$promotion,$proof,'72.00');
$other=new mysqli();
$reject(static fn()=> $ticket->insertPair($other,91,8123,'72.00'),
    'COURSE_STACKED_TRANSACTION_CONTEXT_CHANGED');
$reject(static fn()=> $ticket->insertPair($db,91,8123,'72.00'),
    'COURSE_STACKED_TICKET_ALREADY_USED');
$pass($db->events===['claim'] && $other->events===[],
    'wrong connection cannot write; ticket cannot be retried');
// Price change detected after UC107 enrollment creation; no evidence written.
$db=new mysqli(); $ticket=CourseTemporalStackedClaimTicket::claim(
    $db,$promotion,$proof,'72.00');
$reject(static fn()=> $ticket->insertPair($db,91,8123,'71.00'),
    'COURSE_STACKED_ENROLLMENT_NET_CHANGED');
$reject(static fn()=> $ticket->assertPairWritten(),
    'COURSE_STACKED_PAIR_NOT_WRITTEN');
$pass($db->events===['claim'],'wrong net never attempts a snapshot insert');
// Second insert failure is never swallowed; outer UC107 must roll back.
$db=new mysqli(); $db->failSecondInsert=true;
$ticket=CourseTemporalStackedClaimTicket::claim(
    $db,$promotion,$proof,'72.00');
$reject(static fn()=> $ticket->insertPair($db,91,8123,'72.00'),
    'SECOND_INSERT_FAILED');
$reject(static fn()=> $ticket->assertPairWritten(),
    'COURSE_STACKED_PAIR_NOT_WRITTEN');
$reject(static fn()=> $ticket->insertPair($db,91,8123,'72.00'),
    'COURSE_STACKED_TICKET_ALREADY_USED');
$pass($db->events===['claim','temporal_insert','stacked_failed'],
    'partial writer error propagates and requires outer rollback');
// Explicitly simulate that outer UC107 rollback clears both side effects.
$db->events[]='rollback';$db->claimed=false;$db->inTransaction=false;
$pass(!$db->claimed && end($db->events)==='rollback',
    'caller-simulated rollback leaves no coupon claim');
echo "UC-020c stacked claim ticket orchestration: {$checks} PASS (synthetic, no MySQL)\n";
