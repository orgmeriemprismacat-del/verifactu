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
