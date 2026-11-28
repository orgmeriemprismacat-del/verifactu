<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Service\GiftValidityPolicy as Validity;
use Prisma\Sif\Exception\SifException;

function checkGiftValidity(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$utc=new DateTimeZone('UTC');
foreach ([
    ['2026-11-28 15:30:00','2027-11-28 14:30:00','winter anniversary'],
    ['2026-07-14 10:00:00','2027-07-14 08:00:00','summer anniversary'],
    ['2028-02-29 12:00:00','2029-02-28 11:00:00','leap day clamps to February 28'],
    ['2025-10-25 02:30:00','2026-10-25 00:30:00','autumn overlap earlier instant'],
    ['2025-03-29 02:30:00','2026-03-29 01:30:00','spring gap normalized local time'],
    ['2026-11-28 15:30:00.123456','2027-11-28 14:30:00','subsecond conservative truncation'],
] as [$paid,$expiry,$label]) {
    checkGiftValidity(Validity::expiryFromMovement($paid)===$expiry,$label);
    checkGiftValidity(!Validity::isUnavailable($expiry,new DateTimeImmutable($expiry,$utc)->modify('-1 second')),$label.' before deadline');
    checkGiftValidity(Validity::isUnavailable($expiry,new DateTimeImmutable($expiry,$utc)),$label.' at deadline');
}
foreach ([null,'','2026-02-30 10:00:00','0000-00-00 00:00:00','2026-03-29 02:30:00','2026-11-28','now'] as $bad) {
    $rejected=false;
    try{Validity::expiryFromMovement($bad);}catch(SifException){$rejected=true;}
    checkGiftValidity($rejected,'missing or invalid movement date rejected');
}
foreach ([null,'','0000-00-00 00:00:00','2027-02-30 15:00:00','tomorrow'] as $bad)
    checkGiftValidity(Validity::isUnavailable($bad),'missing or invalid stored expiry blocked');

 // Signed receipt time, not the notification arrival time, is the purchase basis.
$receiptDate = new Prisma\Sif\Service\ConfirmedRedsysReceiptDate();
$encoded = base64_encode(json_encode(['Ds_Order'=>'1234ABC', 'Ds_Date'=>'28%2F11%2F2026', 'Ds_Hour'=>'15%3A30'], JSON_THROW_ON_ERROR));
$notification = [
    'DS_ORDER'=>'1234ABC', 'STATUS'=>'VALIDATED', 'SIGNATURE_VALID'=>1,
    'PAYLOAD_HASH'=>hash('sha256',$encoded),
    'RAW_PAYLOAD_JSON'=>json_encode(['redsys'=>['merchant_parameters'=>$encoded]], JSON_THROW_ON_ERROR),
    'CREATED_AT'=>'2026-11-29 16:00:00',
];
$verified = $receiptDate->fromNotification($notification);
checkGiftValidity($verified==='2026-11-28 15:30:00','bank receipt date precedes late callback');
checkGiftValidity(Validity::expiryFromMovement('2026-11-28 15:30:00.000000',$verified)==='2027-11-28 14:30:00','committed charge matches verified receipt');
$rejected=false;
try { Validity::expiryFromMovement($notification['CREATED_AT'],$verified); } catch (SifException) { $rejected=true; }
checkGiftValidity($rejected,'callback arrival date cannot extend validity');
$encoded = base64_encode(json_encode(['Ds_Order'=>'1234ABC'], JSON_THROW_ON_ERROR));
$notification['PAYLOAD_HASH'] = hash('sha256',$encoded);
$notification['RAW_PAYLOAD_JSON'] = json_encode(['redsys'=>['merchant_parameters'=>$encoded]], JSON_THROW_ON_ERROR);
checkGiftValidity($receiptDate->fromNotification($notification)===null,'missing bank date is not inferred from callback arrival');
