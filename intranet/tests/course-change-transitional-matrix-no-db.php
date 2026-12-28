<?php
declare(strict_types=1);
// No database: compare the actual read-only preview to FAC044's pure existing split.
require_once dirname(__DIR__).'/app/IntranetCourseChangePreview.php';
require_once dirname(__DIR__,2).'/sif/src/Service/PendingRefundCourseChange.php';

use Prisma\Sif\Service\PendingRefundCourseChange;

$n=0;
foreach ([0,3000,6000,8000] as $paid) {
    foreach ([2000,3000,4000,6000,9000] as $target) {
        foreach ([0,1500] as $fee) {
            $p=['status'=>'ESTIMATE_ONLY','origin_price_cents'=>6000,'target_price_cents'=>$target,
                'standard_cents'=>$target,'origin_management_fee_cents'=>1500,
                'projected_difference_without_fee_cents'=>$target-$paid];
            $surplus=max(0,$paid-$target-$fee);
            $choices=$surplus>0?['KEEP','REFUND_ALL','DECIDE_LATER','REFUND_PART']:['KEEP'];
            foreach ($choices as $choice) {
                $part=$choice==='REFUND_PART'?intdiv($surplus,2):0;
                $draft=['kind'=>$fee?4:1,'reason'=>'Calendari','notes'=>'','skip'=>false,
                    'price'=>$target,'fee'=>$fee,'why'=>'','choice'=>$choice,'partial'=>$part,
                    'expected'=>[$target,$fee,6000],'paid'=>$paid];
                $view=IntranetCourseChangePreview::amounts($p,$draft);
                $canonical=PendingRefundCourseChange::split($view);
                if ($view['due']!==$target+$fee-$paid
                    ||$view['destination_paid']+$view['reserved_at_origin']!==$paid
                    ||$view['pending']!==max(0,$target+$fee-$paid)
                    ||$view['reserved_at_origin']!==$canonical['reserved']
                    ||$view['kept_at_destination']!==$canonical['kept']
                    ||$view['excess']!==$surplus)
                    throw new RuntimeException('Unexpected split: '.json_encode([$draft,$view,$canonical]));
                foreach ([null,false,true] as $consent) {
                    if ($view!==IntranetCourseChangePreview::amounts($p,$draft+['consent'=>$consent]))
                        throw new RuntimeException('Obsolete consent changed preview');
                }
                ++$n;
            }
        }
    }
}
echo "PASS $n transitional preview partitions against FAC044 pure split\n";
