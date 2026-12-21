<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangePreview.php';

$p=['status'=>'ESTIMATE_ONLY','target_price_cents'=>8000,'origin_price_cents'=>8000,
    'origin_management_fee_cents'=>1500,'projected_difference_without_fee_cents'=>5000,'standard_cents'=>9000];
$d=['expected'=>[8000,1500,8000],'paid'=>3000,'kind'=>4,'reason'=>'Calendari','notes'=>'','skip'=>false,
    'price'=>8000,'fee'=>1500,'why'=>'','partial'=>0,'choice'=>'KEEP'];
$read=static fn(array $changes)=>IntranetCourseChangePreview::amounts($p,$changes+$d);
if ($read([])['due']!==6500) throw new RuntimeException('Fee');
foreach ([['paid'=>100],['expected'=>[8000,0,8000]],['price'=>7000],['price'=>9001,'why'=>'x'],
          ['price'=>-1],['price'=>10.5],['fee'=>-1],['skip'=>1],['reason'=>' '],['token'=>'test'],
          ['price'=>1000,'why'=>'x','choice'=>'REFUND_PART','partial'=>500] ] as $bad) {
    try { $read($bad); } catch (RuntimeException $e) { if ($e->getCode()===422) continue; throw $e; }
    throw new RuntimeException('Invalid draft accepted');
}
$keep=$read(['price'=>1000,'why'=>'Justificació']);
if ($keep['due']!==-500 || $keep['refund']!==0) throw new RuntimeException('Keep without payer consent');
$a=$read(['price'=>1000,'why'=>'Justificació','choice'=>'REFUND_PART','partial'=>200]);
if ($a['refund']!==200 || $a['due']!==-500 || $a['adjustment']!==7000) throw new RuntimeException('Partial');
foreach ([true,false,'true',1,null,[]] as $legacyConsent) {
    if ($read(['price'=>1000,'why'=>'Justificació','consent'=>$legacyConsent]) !== $keep) throw new RuntimeException('Legacy consent changed result');
}
// Consent regression matrix: all surplus decisions are independent of legacy consent.
foreach ([
    ['KEEP',0,'reserva',0],
    ['REFUND_ALL',0,'devolucio-total',500],
    ['REFUND_PART',200,'devolucio-parcial',200],
    ['DECIDE_LATER',0,'decisio-pendent',0],
] as [$choice,$partial,$treatment,$refund]) {
    $draft=['price'=>1000,'why'=>'Justificació','choice'=>$choice,'partial'=>$partial];
    $expected=$read($draft);
    if ($expected['due']!==-500 || $expected['treatment']!==$treatment || $expected['refund']!==$refund)
        throw new RuntimeException('Unexpected surplus decision: '.$choice);
    foreach ([true,false,'true',1,null,[]] as $consent) {
        if ($read($draft+['consent'=>$consent])!==$expected)
            throw new RuntimeException('Consent changed surplus decision: '.$choice);
    }
}
foreach ([
    ['consent'=>true,'price'=>1000,'why'=>''],
    ['consent'=>true,'price'=>1000,'why'=>'x','choice'=>'REFUND_PART','partial'=>501],
    ['consent'=>true,'paid'=>100],
] as $bad) {
    try { $read($bad); } catch (RuntimeException $e) { if ($e->getCode()===422) continue; throw $e; }
    throw new RuntimeException('Consent bypassed draft validation');
}
$old=['target_price_cents'=>9000,'origin_price_cents'=>1500,'projected_difference_without_fee_cents'=>7500]+$p;
$draft=['price'=>1500,'fee'=>0,'kind'=>2,'paid'=>1500,'why'=>'Preu anterior','expected'=>[9000,0,1500]]+$d;
$legacy=IntranetCourseChangePreview::amounts($old,$draft);
if ($legacy['due']!==0 || $legacy['adjustment']!==7500) throw new RuntimeException('Historical');

// A legacy consent flag cannot rescue stale or invalid economic input.
foreach ([true,false,null] as $consent) {
    foreach ([
        ['expected'=>[8000,0,8000]],
        ['price'=>9001,'why'=>'x'],
        ['fee'=>-1],
        ['reason'=>' '],
        ['price'=>1000,'why'=>'x','choice'=>'REFUND_PART','partial'=>501],
    ] as $invalid) {
        try { $read($invalid+['consent'=>$consent]); }
        catch (RuntimeException $e) { if ($e->getCode()===422) continue; throw $e; }
        throw new RuntimeException('Invalid economic input accepted with legacy consent');
    }
    if (IntranetCourseChangePreview::amounts($old,$draft+['consent'=>$consent])!==$legacy)
        throw new RuntimeException('Legacy consent changed historical pricing');
}
echo "PASS course-change-v9-no-db\n";
