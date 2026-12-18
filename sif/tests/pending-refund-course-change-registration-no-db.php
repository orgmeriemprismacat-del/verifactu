<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCourseChange as Change;
require dirname(__DIR__).'/src/autoload.php';

$event='11111111-1111-4111-8111-111111111111';
$id='22222222-2222-4222-8222-222222222222';
$one='33333333-3333-4333-8333-333333333333';
$two='44444444-4444-4444-8444-444444444444';
$base=['event'=>$event,'actor'=>'secretaria','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'origin'=>10,'destination'=>20,
    'case_id'=>$id,'actor_name'=>'Secretaria','display'=>['reference'=>'x','notes'=>'never copy',
        'kept_at_origin_cents'=>5000,'origin'=>'incoming','destination_enrollment_id'=>99],
    'grants'=>[['actor_id'=>'secretaria','manage'=>true,'decide'=>false]]];
$amounts=['price'=>8000,'fee'=>0,'paid'=>11000,'due'=>-3000];
$check=static function(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected FAC044 command');};
$reject=static function(array $a) use ($event):void {
    try { Change::beforeTransferCommand($event,'secretaria',$a); }
    catch (DomainException) { return; }
    throw new RuntimeException('Unsafe FAC044 command accepted');
};
foreach ([
    ['reserva',0,[],false],
    ['devolucio-total',3000,[$two=>1000,$one=>2000],false],
    ['devolucio-parcial',1000,[$one=>1000],false],
    ['decisio-pendent',0,[$two=>3000],true],
] as [$treatment,$refund,$parts,$decision]) {
    $a=$base+['amounts'=>$amounts+compact('treatment','refund'),'reserve_parts'=>$parts];
    $cmd=Change::beforeTransferCommand($event,'secretaria',$a);
    foreach ([true,false] as $legacy) $check(Change::beforeTransferCommand($event,'secretaria',$a+['consent'=>$legacy])===$cmd);
    if ($parts===[]) { $check($cmd===null);continue; }
    ksort($parts,SORT_STRING);
    $check($cmd['case_id']===$id && $cmd['origin_key']==='CANVI:'.$event && $cmd['decision']===$decision);
    $check($cmd['display']['origin']==='Canvi de curs' && $cmd['display']['destination_enrollment_id']===20
        && $cmd['display']['kept_at_origin_cents']===0 && !isset($cmd['display']['notes']));
    $check($cmd['lots']===array_map(static fn(int $n):array=>['enrollment_id'=>10,'cents'=>$n],$parts));
}
$partial=$base+['amounts'=>$amounts+['treatment'=>'devolucio-parcial','refund'=>1000],'reserve_parts'=>[$one=>1000]];
foreach ([
    ['event'=>$id],['actor'=>'other'],['origin_kind'=>'OTHER'],['approved'=>false],
    ['fiscal_resolved'=>false],['requires_invoice_scope'=>true],['destination'=>10],
    ['case_id'=>'bad'],['reserve_parts'=>[$one=>999]],['reserve_parts'=>[$one=>1001]],
    ['reserve_parts'=>['wrong'=>1000]],['reserve_parts'=>[$one=>'1000']],
    ['reserve_parts'=>[$one=>1000,$two=>0]],['consent'=>null],
    ['grants'=>[['actor_id'=>'other','manage'=>true,'decide'=>true]]],
    ['grants'=>[['actor_id'=>'secretaria','manage'=>false,'decide'=>false]]],
    ['grants'=>array_merge($base['grants'],$base['grants'])],
] as $patch) $reject(array_replace($partial,$patch));

// No excess and no case even for a settled ordinary price.
$check(Change::beforeTransferCommand($event,'secretaria',$base+['amounts'=>[
    'price'=>11000,'fee'=>0,'paid'=>11000,'due'=>0,'treatment'=>'','refund'=>0],'reserve_parts'=>[]])===null);
echo "PASS FAC044 pre-debit surplus command\n";
