<?php
declare(strict_types=1);

use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Service\PendingRefundCases as Cases;

require dirname(__DIR__).'/src/autoload.php';
// Before branch integration pass the original #2182 and #2181 PHP files.
if (!class_exists(Availability::class) && isset($argv[1])) require $argv[1];
if (!class_exists(Cases::class) && isset($argv[2])) require $argv[2];
if (!class_exists(Availability::class) || !class_exists(Cases::class)) {
    throw new LogicException('Original #2182 and #2181 classes required');
}

// Contract boundary only: these are synthetic snapshot outputs, not proof
// from actual receipt readers. The real snapshot must supply these fields.
$lot='11111111-1111-1111-1111-111111111111';
$other='22222222-2222-2222-2222-222222222222';
$base=['ledger_cents'=>5000,'web_cents'=>5000,'protected_cents'=>0,
    'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$lot=>5000]];
$n=0;
$check=static function(bool $ok)use(&$n):void {
    if (!$ok) throw new RuntimeException('FAC044 ownership boundary assertion '.($n+1));
    ++$n;
};
$view=Cases::availabilityForLots($base,[]);
$check($view['status']==='CALCULATED'&&$view['available_cents']===5000&&$view['available_by_lot']===[$lot=>5000]);
$view=Cases::availabilityForLots($base,[$lot=>2000]);
$check($view['status']==='CALCULATED'&&$view['reserved_cents']===2000&&$view['available_cents']===3000&&$view['available_by_lot']===[$lot=>3000]);
foreach ([['owner_verified'=>false],['owner_verified'=>null],['receipts_verified'=>false],
    ['protected_cents'=>null],['web_cents'=>4999]] as $change) {
    foreach ([[],[$lot=>2000]] as $held) {
        $view=Cases::availabilityForLots($change+$base,$held);
        $check($view['status']==='REVIEW'&&$view['available_cents']===0&&$view['available_by_lot']===[]);
    }
}
$view=Cases::availabilityForLots(['protected_cents'=>2000]+$base,[$lot=>1000]);
$check($view['status']==='CALCULATED'&&$view['available_cents']===2000&&$view['available_by_lot']===[$lot=>2000]);
$view=Cases::availabilityForLots(['protected_cents'=>4000]+$base,[$lot=>2000]);
$check($view['status']==='REVIEW'&&$view['reason']==='RESERVATION_EXCEEDS_RELEASED_FUNDS'&&$view['available_by_lot']===[]);
$view=Cases::availabilityForLots($base,[$other=>2000]);
$check($view['status']==='REVIEW'&&$view['reason']==='UNRECONCILED_LOT_RESERVATIONS'&&$view['available_cents']===0);
$view=Cases::availabilityForLots(['eligible_lots'=>[$lot=>3000,$other=>2000]]+$base,[$lot=>3000]);
$check($view['status']==='CALCULATED'&&$view['available_cents']===2000&&$view['available_by_lot']===[$lot=>0,$other=>2000]);
// The result is a cap, not evidence that the actual payee is entitled.
echo "FAC044 ownership availability boundary: $n assertions PASS\n";
