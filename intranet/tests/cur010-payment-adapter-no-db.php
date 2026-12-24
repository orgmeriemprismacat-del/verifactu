<?php
declare(strict_types=1);
require __DIR__.'/../app/Cur010ActivationPaymentAdapter.php';
function check(bool $ok):void {if(!$ok) throw new LogicException('PAY adapter assertion');}
function reject(Closure $f):void {try{$f();}catch(DomainException $e){return;}throw new LogicException('Accepted invalid PAY evidence');}
putenv('SIF_ENV=development');
$event=str_repeat('a',32);
$read=['intent'=>['type'=>'STUDENT_ACTIVATED','target_state'=>'1','event_id'=>$event,
    'enrollment_id'=>17,'year'=>2026,'month'=>'12','course'=>'ABC'],
    'edition'=>['ANY'=>2026,'MES'=>'12','CURS'=>'ABC','ESTAT'=>'1'],
    'recipient'=>['ID'=>17,'IDPAG'=>73,'TIPUS_INSC'=>'I','CORREU'=>'student@example.invalid']];
$s=['operation_id'=>$event,'edition_id'=>'2026ABC12','enrollment_id'=>'17','idpag'=>'73',
    'enrollment_type'=>'I','paid_cents'=>4000,'total_cents'=>10000,'outstanding_cents'=>6000,
    'payment_method_label'=>'TARGETA'];
$scope=array_diff_key($s,['payment_method_label'=>true])+['student_email'=>'student@example.invalid'];
$result=['_http_status'=>200,'ok'=>true,'read_only'=>true,'result'=>['snapshot'=>$s,
    'recipient_sha256'=>hash('sha256','student@example.invalid'),'url'=>'https://pay-dev.prisma.cat/pagament/#fixture']];
$calls=0;
$p=new Cur010ActivationPaymentAdapter(function(array $req)use(&$calls,&$result,$event):array{
    ++$calls;
    check($req===['operation_id'=>$event,'year'=>'2026','month'=>'12','course_code'=>'ABC',
        'enrollment_id'=>'17','idpag'=>'73','recipient_sha256'=>hash('sha256','student@example.invalid')]);
    return $result;
});
check($p->read($read)===$s);
check($p->resolve($scope,'development')===$result['result']['url'] && $calls===1);
reject(fn()=>$p->resolve($scope,'development'));
$p->read($read);
reject(fn()=>$p->resolve(array_replace($scope,['idpag'=>'74']),'development'));
reject(fn()=>$p->resolve($scope,'development'));
$p->read($read);
$bad=$read;$bad['recipient']['ID']=18;
reject(fn()=>$p->read($bad));
reject(fn()=>$p->resolve($scope,'development'));
foreach(['idpag'=>'74','enrollment_type'=>'P','enrollment_id'=>'18','operation_id'=>str_repeat('b',32),
    'outstanding_cents'=>1000] as $k=>$v) {
    $result['result']['snapshot']=array_replace($s,[$k=>$v]);
    reject(fn()=>$p->read($read));
    reject(fn()=>$p->resolve($scope,'development'));
}
$result['result']['snapshot']=array_replace($s,['paid_cents'=>10000,'outstanding_cents'=>0]);
$result['result']['url']=null;
check($p->read($read)['outstanding_cents']===0);
reject(fn()=>$p->resolve($scope,'development'));
putenv('SIF_ENV=production');
reject(fn()=>$p->read($read));
echo "PASS CUR010 signed PAY response binding, one-use scoped link, full payment, mismatch and environment (no HTTP)\n";
require __DIR__.'/../app/SifInternalApiClient.php';
$clientSource=file_get_contents(__DIR__.'/../app/SifInternalApiClient.php');
check(str_contains($clientSource,"'/api/students/course-activation-notice.php'"));
check(str_contains($clientSource,"return \$this->requestTo(\$url,\$path,\$actorId,\$roles,\$request);"));
echo "PASS CUR010 fixed signed client contract (static, no HTTP)\n";
