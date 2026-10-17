<?php
declare(strict_types=1);

/** UC-017/117 pure GIFT ISSUE proof, no connection and no fiscal writes. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\CommercialEntitlementReplayEvidence as Evidence;
use Prisma\Sif\Exception\SifException;

$id = '00000000-0000-4000-8000-000000000001';
$origin = '00000000-0000-4000-8000-000000000002';
$hash = hash('sha256', 'UC117-TEST-ISSUE');
$cause = 'GIFT|ENTITLEMENT|REGAL:500';
$issued = '2026-10-17 10:00:00';
$row = [
    'UUID_ENTITLEMENT'=>$id, 'ENTITLEMENT_TYPE'=>'GIFT',
    'CODE_HASH'=>$hash, 'ORIGIN_UUID_OPERATION'=>$origin,
    'IDEMPOTENCY_KEY'=>$cause, 'ISSUED_AT'=>$issued, 'STATUS'=>'ACTIVE',
];
$event = [
    'UUID_ENTITLEMENT'=>$id, 'ACTION'=>'ISSUE', 'RESULT'=>'SUCCESS',
    'FROM_STATUS'=>null, 'TO_STATUS'=>'ACTIVE', 'UUID_OPERATION'=>$origin,
    'ACTOR_TYPE'=>'SYSTEM', 'CAUSATION_ID'=>$cause,
    'REASON_CODE'=>'UC017_GIFT_PURCHASE', 'OCCURRED_AT'=>$issued,
    'CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED', 'code_hash'=>$hash,
    ], JSON_THROW_ON_ERROR),
];
$passed = 0;
$yes = static function (array $row, ?array $event, string $origin, string $cause)
    use (&$passed): void {
    Evidence::assertIssued($row, $event, $origin, $cause);
    $passed++;
};
$no = static function (array $row, ?array $event, string $origin, string $cause)
    use (&$passed): void {
    try { Evidence::assertIssued($row, $event, $origin, $cause); }
    catch (SifException $error) {
        if ($error->getCode() !== 409) throw $error;
        $passed++;
        return;
    }
    throw new RuntimeException('ISSUE accepted contradicting immutable proof');
};
$yes($row,$event,$origin,$cause);
$yes(array_replace($row,['STATUS'=>'CONSUMED']),$event,$origin,$cause);
foreach ([
    'UUID_ENTITLEMENT'=>'x','ENTITLEMENT_TYPE'=>'PROMO','CODE_HASH'=>null,
    'ORIGIN_UUID_OPERATION'=>'other','IDEMPOTENCY_KEY'=>'other','ISSUED_AT'=>null,
] as $field=>$value) {
    $no(array_replace($row,[$field=>$value]),$event,$origin,$cause);
}
$no($row,null,$origin,$cause);
$no($row,$event,'other',$cause);
$no($row,$event,$origin,'other');
foreach ([
    'UUID_ENTITLEMENT'=>'other','ACTION'=>'RESERVE','RESULT'=>'FAILED',
    'FROM_STATUS'=>'ISSUED','TO_STATUS'=>'CONSUMED','UUID_OPERATION'=>'other',
    'ACTOR_TYPE'=>'USER','CAUSATION_ID'=>'other','REASON_CODE'=>'OTHER',
    'OCCURRED_AT'=>'2026-10-17 10:00:01','CHANGESET_JSON'=>'{broken',
] as $field=>$value) {
    $no($row,array_replace($event,[$field=>$value]),$origin,$cause);
}
$no($row,array_replace($event,['CHANGESET_JSON'=>json_encode([
    'holder_state'=>'CLAIMED','code_hash'=>$hash,
])]),$origin,$cause);
$no($row,array_replace($event,['CHANGESET_JSON'=>json_encode([
    'holder_state'=>'UNCLAIMED','code_hash'=>hash('sha256','different'),
])]),$origin,$cause);
$no($row,array_replace($event,['CHANGESET_JSON'=>json_encode([
    'holder_state'=>'UNCLAIMED',
])]),$origin,$cause);
if ($passed !== 25) throw new RuntimeException('Incomplete expected ISSUE test coverage');
echo "UC117 original ISSUE pure proof: $passed/25 PASS (no database).\n";
