<?php
declare(strict_types=1);
use Prisma\Sif\Service\{CoursePayerV2,CourseTermsSharedChecks,CourseTermsFundEvidence as Funds};
require dirname(__DIR__).'/src/autoload.php';

function checkPayer(bool $condition): void {
    if (!$condition) throw new RuntimeException('Unexpected decision');
}
function rejectPayer(Closure $operation): void {
    try { $operation(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Expected REVIEW');
}
$view=['ledger_cents'=>400,'web_cents'=>400,'protected_cents'=>900,'receipts_verified'=>true,'owner_verified'=>true];
$proof=Funds::bind(['authorized'=>true],$view,400,900);
checkPayer($proof['authorized']&&$proof['confirmed_cents']===400);
foreach (['owner_verified'=>false,'receipts_verified'=>false,'web_cents'=>399,'ledger_cents'=>401,'protected_cents'=>null] as $k=>$v) {
    rejectPayer(fn()=>Funds::bind([],[$k=>$v]+$view,400,900));
}
rejectPayer(fn()=>Funds::bind(['confirmed_cents'=>0],$view,400,900));
if (class_exists(Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability::class)) {
    checkPayer(CourseTermsSharedChecks::reconcile($proof,[],400,400)===400);
    rejectPayer(fn()=>CourseTermsSharedChecks::reconcile($proof,['reserved'=>10],400,400));
    echo "Shared policy OK\n";
}
$key=str_repeat('a',32);
$args=[$key,'user@example.org','Curs','Missatge'];
$send=CoursePayerV2::transport(static fn($m)=>$m['key']);
checkPayer($send(...$args)===$key);
checkPayer(CoursePayerV2::transport(static fn($m)=>$key)(...$args)===null);
rejectPayer(fn()=>$send($key,'user@example.org','Curs','[ENLLAC_PAY]'));
echo "Payer evidence and transport OK\n";
$row=['ID'=>2,'IDPAG'=>8,'TIPUS_INSC'=>'I','active'=>'1','A_PAGAR'=>'90.00','PAGAMENT'=>'20.00'];
$job=['enrollment_id'=>2,'idpag'=>8,'pending_cents'=>7000];
checkPayer(CoursePayerV2::currentBalance($row,$job));
foreach (['ID'=>3,'IDPAG'=>7,'TIPUS_INSC'=>'G','active'=>'X','PAGAMENT'=>'25.00'] as $k=>$v) {
    checkPayer(!CoursePayerV2::currentBalance([$k=>$v]+$row,$job));
}
echo "Dispatch scope OK\n";
