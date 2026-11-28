<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader as Reader;
$hash = hash('sha256','synthetic');
$row = ['ENTITLEMENT_TYPE'=>'GIFT','CODE_HASH'=>$hash,'RIGHT_STATUS'=>'CONSUMED',
    'CONSUMED_AT'=>'2026-11-28 00:00:00','PURCHASE_TYPE'=>'GIFT_PURCHASE','PURCHASE_SOURCE'=>'REGAL',
    'PURCHASE_ID'=>'10','PURCHASE_STATUS'=>'PAID','DEST_TYPE'=>'ENROLLMENT','DEST_SOURCE'=>'INSCRIPCIO',
    'DEST_ID'=>'20','DEST_STATUS'=>'COMPLETED','DEST_CLASS'=>'NON_BILLABLE','DEST_REASON'=>'GIFT_REDEMPTION',
    'PARTY_COUNT'=>1,'HOLDER_MATCH'=>1,'CONSUME_COUNT'=>1];
$n=0;
$check = static function (array $rows, int $dest, string $expected, int $purchase = 1) use ($hash,&$n): void {
    if (Reader::classify($rows,$dest,10,20,$hash,$purchase) !== $expected) throw new RuntimeException('Unexpected gift evidence');
    ++$n;
};
$check([$row],1,Reader::VERIFIED);
$check([],0,Reader::HISTORICAL,0);
$check([],0,Reader::REVIEW,1);
$check([$row],1,Reader::REVIEW,0);
$check([$row],1,Reader::REVIEW,2);
$check([],1,Reader::REVIEW);
$check([$row,$row],1,Reader::REVIEW);
$check([$row],2,Reader::REVIEW);
foreach (['CODE_HASH'=>'wrong','RIGHT_STATUS'=>'ACTIVE','PURCHASE_ID'=>'99','DEST_ID'=>'99',
    'DEST_STATUS'=>'RESERVED','DEST_REASON'=>'OTHER','PARTY_COUNT'=>2,'HOLDER_MATCH'=>0,'CONSUME_COUNT'=>0,
    'CONSUMED_AT'=>null] as $field=>$value) {
    $check([array_replace($row,[$field=>$value])],1,Reader::REVIEW);
}
$event = ['SOURCE_ENROLLMENT_ID'=>10,'STATUS'=>'COMPLETED','ACADEMIC_COMPLETED_AT'=>'2026-11-28 00:00:00'];
if (Reader::changePredecessor([$event],[20=>true]) !== 10) throw new RuntimeException('Completed predecessor rejected');
++$n;
foreach ([[],[$event,$event],[array_replace($event,['STATUS'=>'ACADEMIC_PENDING'])],
    [array_replace($event,['ACADEMIC_COMPLETED_AT'=>null])],[array_replace($event,['SOURCE_ENROLLMENT_ID'=>20])]] as $events) {
    if (Reader::changePredecessor($events,[20=>true]) !== null) throw new RuntimeException('Unsafe predecessor accepted');
    ++$n;
}
echo 'GIFT_REDEMPTION_EVIDENCE: '.$n.' PASS (pure classification only)'.PHP_EOL;
