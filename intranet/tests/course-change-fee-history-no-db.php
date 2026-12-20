<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeFeeHistory.php';
require_once dirname(__DIR__).'/app/IntranetCourseChangePreview.php';
require_once dirname(__DIR__).'/app/IntranetCourseChangeCommand.php';

function check(bool $valid,string $label):void { if (!$valid) throw new RuntimeException($label); }
function reject(callable $f,string $label):void {
    try { $f(); } catch (RuntimeException $e) { if (in_array($e->getCode(),[409,422],true)) return; throw $e; }
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
function row(int $origin,int $target,int $sourceTotal,int $course,int $prior,int $increment):array {
    $old=1000+$origin;$new=1000+$target;$fee=$prior+$increment;
    $d=['expected'=>[$course,$fee,$sourceTotal],'fee'=>$fee,'price'=>$course,'paid'=>0,
        'kind'=>4,'reason'=>'Prova','notes'=>'','skip'=>true,'why'=>'','partial'=>0,'choice'=>'NONE','version'=>str_repeat('a',64)];
    ksort($d,SORT_STRING);
    $i=['target'=>['year'=>2027,'month'=>'01','course'=>'AC'],'draft'=>$d];
    $hash=hash('sha256',json_encode(['UC071_REQUEST_V1','sec',$origin,$old,$i],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $money=static fn(int $n):string=>sprintf('%d.%02d',intdiv($n,100),$n%100);
    return ['source_id'=>$origin,'target_id'=>$target,'old_idpag'=>$old,'new_idpag'=>$new,
        'phase'=>'COMPLETE','source_state'=>'C','source_ok'=>1,'target_ok'=>1,'actor'=>'sec','request_actor'=>'sec',
        'source_idpag'=>$old,'target_year'=>2027,'target_month'=>'01','target_course'=>'AC','origin_notes'=>null,
        'source_price'=>$money($sourceTotal),'target_price'=>$money($course+$fee),'input_hash'=>$hash,
        'reviewed_input'=>json_encode($i,JSON_THROW_ON_ERROR),
        'reviewed_amounts'=>json_encode(['price'=>$course,'fee'=>$fee]+($fee?['fee_prior'=>$prior,'fee_increment'=>$increment]:[]),JSON_THROW_ON_ERROR)];
}
$first=row(1,2,10000,10000,0,1500);
$second=row(2,3,11500,9000,1500,1000);
$third=row(3,4,11500,10000,2500,0);
$set=[2=>[$first],3=>[$second],4=>[$third]];
$history=static fn(array $rows,int $id=4,int $total=12500,?string $notes=null)=>IntranetCourseChangeFeeHistory::chain(
    $id,1000+$id,$total,$notes,static fn(int $target)=>$rows[$target]??[]);
check($history($set)['cents']===2500,'Accumulated and unchanged after free change');
check($history($set,3,11500)['cents']===2500,'Two different fees');
check($history($set,2,11500)['cents']===1500,'First fee');
check($history([],8,10000)['cents']===0,'Fresh enrollment');
check($history($set)===$history($set),'Replay stable and no duplicate');
reject(fn()=>$history([],8,10000,'(Ve de ...). DESPESES GESTIÓ'),'Unquantified legacy fee');
foreach ([
    ['phase'=>'MOODLE_PENDING'],['source_ok'=>0],['target_ok'=>0],['source_state'=>'X'],['new_idpag'=>99],
    ['source_idpag'=>99],['request_actor'=>'other'],['input_hash'=>str_repeat('0',64)],
    ['target_price'=>'125.01'],['origin_notes'=>'DESPESES GESTIÓ'],
    ['reviewed_amounts'=>'{"price":10000,"fee":2500}'],
    ['reviewed_amounts'=>'{"price":10000,"fee":2500,"fee_prior":1500,"fee_increment":1000}'],
] as $mutated) {
    // Root legacy marker must occur on the oldest origin, not a verified intermediate.
    $bad=$set;
    if (isset($mutated['origin_notes'])) $bad[2]=[$mutated+$first];
    else $bad[4]=[$mutated+$third];
    reject(fn()=>$history($bad),json_encode($mutated));
}
$bad=$set;$bad[4]=[$third,$third];
reject(fn()=>$history($bad),'Ambiguous predecessor');
$bad=$set;unset($bad[3]);
reject(fn()=>$history($bad),'Missing prior link');
$bad=$set;$bad[2]=[row(4,2,12500,10000,0,1500)];
reject(fn()=>$history($bad),'Cycle');
$zero=row(6,7,10000,9000,0,0);
check($history([7=>[$zero]],7,9000)['cents']===0,'Existing zero-fee request');

$p=['status'=>'ESTIMATE_ONLY','target_price_cents'=>10000,'origin_price_cents'=>11500,
    'origin_course_price_cents'=>10000,'origin_accumulated_fee_cents'=>1500,
    'origin_fee_history_sha256'=>str_repeat('a',64),'origin_management_fee_cents'=>1000,
    'projected_difference_without_fee_cents'=>-1500,'standard_cents'=>10000];
$d=['expected'=>[10000,2500,11500],'paid'=>11500,'kind'=>4,'reason'=>'Prova','notes'=>'','skip'=>false,
    'price'=>10000,'fee'=>2500,'why'=>'','partial'=>0,'choice'=>'KEEP'];
$read=static fn(array $changes=[],array $commercial=[])=>IntranetCourseChangePreview::amounts($commercial+$p,$changes+$d);
$a=$read();
check($a['fee_prior']===1500&&$a['fee_increment']===1000&&$a['fee']===2500&&$a['due']===1000,'Already paid 115; charge only 10');
check(IntranetCourseChangeCommand::recordAmounts($a)===$a,'Store separate fee components');
$free=$read(['kind'=>1,'expected'=>[10000,1500,11500],'fee'=>1500]);
check($free['due']===0&&$free['fee_increment']===0,'Free change does not erase historical charges');
$partial=$read(['paid'=>6000],['projected_difference_without_fee_cents'=>4000]);
check($partial['pending']===6500,'Partial payment');
$unpaid=$read(['paid'=>0],['projected_difference_without_fee_cents'=>10000]);
check($unpaid['pending']===12500,'No payment');
$lower=$read(['price'=>8000,'why'=>'Preu menor','choice'=>'REFUND_ALL']);
check($lower['refund']===1000&&$lower['destination_paid']===10500,'Lower course refunds only real excess');
$custom=$read(['fee'=>3000,'why'=>'Ajust de despesa']);
check($custom['fee_increment']===1500&&$custom['due']===1500,'Manual increment');
$waived=$read(['fee'=>1500,'why'=>'Excepció comercial']);
check($waived['fee_prior']===1500&&$waived['fee_increment']===0&&$waived['due']===0,'Waive only the new fee');
foreach ([3000,1500] as $manual) {
    reject(fn()=>$read(['fee'=>$manual]),'Manual fee requires reason');
    reject(fn()=>$read(['fee'=>$manual,'why'=>'  ']),'Whitespace does not justify manual fee');
}
$freeManual=$read(['kind'=>1,'expected'=>[10000,1500,11500],'fee'=>1700,'why'=>'Excepció']);
check($freeManual['fee_increment']===200,'Manual surcharge justified');
reject(fn()=>$read(['kind'=>1,'expected'=>[10000,1500,11500],'fee'=>1700]),'Manual fee even on optional type');
foreach ([['fee'=>1499],['expected'=>[10000,1000,11500]],['fee'=>9999999999]] as $invalid)
    reject(fn()=>$read($invalid),'Cannot erase or overflow accumulated fee');
reject(fn()=>$read([],['origin_fee_history_sha256'=>'invalid']),'Missing prior digest');
reject(fn()=>IntranetCourseChangeCommand::recordAmounts(['fee_prior'=>0]+$a),'Tampered breakdown');
echo "PASS fee history, chain scope and commercial partitions (no DB)\n";
