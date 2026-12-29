<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/EnrollmentCancellationWebApproval.php';
use Prisma\Sif\Service\EnrollmentCancellationWebApproval as Approval;

function check(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected intent digest result'); }
$intent=['reason'=>'Baixa','notes'=>'Acord de retenció','skip'=>false,'choice'=>'REFUND_PARTIAL',
    'paid'=>9000,'refund'=>3000,'keep'=>6000,'hold'=>0,'notices'=>['tutor_hash'=>null],
    'mail'=>['student_hash'=>str_repeat('c',64),'author'=>'QA','department'=>'Secretaria',
        'course'=>['TITOL'=>'Prova','DATAI'=>'2026-01-08'],'more'=>false]];
$sort=static function(array $a) use (&$sort): array {
    ksort($a); foreach ($a as &$v) if (is_array($v)) $v=$sort($v); return $a;
};
foreach ([false,true] as $tutor) {
    $i=$intent;
    if ($tutor) {
        $i['notices']['tutor_hash']=str_repeat('d',64);
        $i['mail']['course']['TUTOR_NOM']='Tutoria';
    }
    $digest=hash('sha256',json_encode($i,JSON_THROW_ON_ERROR));
    check(Approval::matchesIntentDigest($i,$digest));
    check(Approval::matchesIntentDigest($sort($i),$digest));
    foreach ([['notes'=>''],['refund'=>1000],['skip'=>true],['mail'=>[]],['notices'=>[]],['extra'=>true]] as $delta) {
        check(!Approval::matchesIntentDigest($delta+$i,$digest));
    }
    check(!Approval::matchesIntentDigest($i,str_repeat('f',64)));
}
echo "OK cancellation WEB intent digest\n";

require_once __DIR__.'/../src/Service/EnrollmentCancellationRouteAuthority.php';
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Route;
$request='CANCEL-'.str_repeat('a',32);
$status=['action'=>'status','request_id'=>$request,'id_insc'=>17];
$preview=['action'=>'preview','reason_code'=>'ADMIN_CANCELLATION']+$status;
$journal=['actor'=>'editor','request_id'=>$request,'enrollment_id'=>'17','TIPUS_INSC'=>'I','phase'=>'PREPARING','state'=>'0'];
$plain=$intent;
unset($plain['mail'],$plain['notices']);
foreach ([$intent,$plain] as $entry) {
    $row=$journal+['decision_json'=>json_encode($sort($entry)),'input_hash'=>hash('sha256',json_encode($entry))];
    check(Route::matchesPreparation($status,$row,'editor'));
    check(Route::matchesPreparation($preview,$row,'editor'));
    check(!Route::matchesPreparation($status,$row,'other'));
    foreach ([['TIPUS_INSC'=>'P'],['request_id'=>'other'],['input_hash'=>'wrong'],['enrollment_id'=>18],
        ['decision_json'=>'{}'],['decision_json'=>json_encode(['course_cancellation'=>[]]+$entry)],
        ['decision_json'=>json_encode(['final_ticket'=>str_repeat('a',64)]+$entry)]] as $delta)
        check(!Route::matchesPreparation($status,$delta+$row,'editor'));
    foreach (['execute','academic','communicate','finalize','apply_operator','apply_signed','specialist_preview'] as $action)
        check(!Route::matchesPreparation(['action'=>$action]+$status,$row,'editor'));
    check(!Route::matchesPreparation($preview,['state'=>'X']+$row,'editor'));
    check(!Route::matchesPreparation(['reason_code'=>'UC012_FINAL']+$preview,$row,'editor'));
    check(!Route::matchesPreparation($status+['decision'=>[]],$row,'editor'));
}
echo "OK individual preparation scope and journal binding\n";
