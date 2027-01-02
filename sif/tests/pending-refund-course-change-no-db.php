<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCourseChange as Change;
require dirname(__DIR__).'/src/autoload.php';

$base=['price'=>8000,'fee'=>500,'paid'=>11000,'due'=>-2500];
$origin=['target_price_cents'=>8000,'origin_price_cents'=>11000,'origin_management_fee_cents'=>500,
    'projected_difference_without_fee_cents'=>-3000,'status'=>'ESTIMATE_ONLY'];
$file=dirname(__DIR__,2).'/intranet/app/IntranetCourseChangePreview.php';
if (is_file($file)) require_once $file;
foreach ([
    ['KEEP','reserva',0,0,2500,false],
    ['DECIDE_LATER','decisio-pendent',0,2500,0,true],
    ['REFUND_ALL','devolucio-total',2500,2500,0,false],
    ['REFUND_PART','devolucio-parcial',1000,1000,1500,false],
    ['LINK_HOLD','reserva-vinculada',0,2500,0,true],
    ['REFUND_PART_HOLD','parcial-pendent',1000,2500,0,true],
] as [$choice,$treatment,$refund,$reserved,$kept,$decision]) {
    $values=$base+['treatment'=>$treatment,'refund'=>$refund];
    if (is_file($file)) {
        $values=IntranetCourseChangePreview::amounts($origin,['kind'=>4,'reason'=>'Test','notes'=>'','skip'=>false,
            'price'=>null,'fee'=>null,'why'=>'','choice'=>$choice,'partial'=>in_array($choice,['REFUND_PART','REFUND_PART_HOLD'],true)?$refund:0,
            'expected'=>[8000,500,11000],'paid'=>11000]);
    }
    if (Change::split($values,true)!==compact('decision','reserved','kept') || Change::split($values,false)!==compact('decision','reserved','kept')) throw new RuntimeException($choice);
}
foreach ([['fee'=>0],['refund'=>2500],['treatment'=>'unknown'],['refund'=>'1000'],['due'=>-3000]] as $patch) {
    try { Change::split($patch+$base+['treatment'=>'devolucio-parcial','refund'=>1000],$patch!==[]); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid split accepted');
}
echo is_file($file)?"PASS #2112 amounts -> FAC044\n":"PASS FAC044 course change, #2112 unavailable\n";
