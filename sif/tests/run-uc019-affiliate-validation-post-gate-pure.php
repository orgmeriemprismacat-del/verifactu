<?php
declare(strict_types=1);

require_once __DIR__ . '/../../web/inc/JasomNovicePaymentGate.php';

$passed=0;
$expect=static function(callable $run,bool $shouldAllow,string $label)use(&$passed):void{
    try {
        $result=$run();
        if(!$shouldAllow || !is_array($result) || $result['payment_amount']!=='50.00')
            throw new LogicException($label.': unexpected acceptance');
    } catch(RuntimeException $error) {
        if($shouldAllow || $error->getMessage()!=='PAYMENT_NOT_AVAILABLE')
            throw $error;
    }
    ++$passed;
};
$base=[
  'enrollment_id'=>901,'course_code'=>'EX','course_title'=>'Curs de prova',
  'course_price'=>'50.00','already_paid'=>'0.00','fractional'=>0,
  'discount_type'=>4,'discount_status'=>0,'novice_row_present'=>false,
];
$post=['idPag'=>'999','importPagare'=>'50.00','codiCurs'=>'EX'];
foreach([0,'0',2,'2',null,'UNKNOWN',true,'1junk',1.5,1,'1'] as $state){
    $row=$base;$row['discount_status']=$state;
    $expect(static fn()=>JasomNovicePaymentGate::authorizeEnrollment($row,$post),
        $state===1 || $state==='1',
        'USOC type4 requires explicit approval: '.json_encode($state));
}
foreach([5,6,7,8] as $type){
    foreach([0,2,1] as $state){
        $row=$base;$row['discount_type']=$type;$row['discount_status']=$state;
        $expect(static fn()=>JasomNovicePaymentGate::authorizeEnrollment($row,$post),
            $state===1, "UC116 type {$type} state {$state} preserved");
    }
}
$row=$base;$row['discount_type']=1;$row['discount_status']=2;
$expect(static fn()=>JasomNovicePaymentGate::authorizeEnrollment($row,$post),
    false,'ordinary AP denial still needs frozen offer');
$row=$base;$row['discount_type']=4;$row['discount_status']=1;
$bad=$post;$bad['idPag']='1000';
$expect(static fn()=>JasomNovicePaymentGate::authorizeEnrollment($row,$bad),
    true,'other valid positive ID at pure layer'); // caller validates actual DB id
echo "UC019/116 direct affiliate checkout guard: {$passed} PASS / 0 FAIL (pure policy; no SQL or payments)\n";
