<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\NoviceSecretaryOperationResolver;
use Prisma\Sif\Service\NoviceSecretaryOperationPolicy;
use Prisma\Sif\Service\NoviceSecretaryPaymentReadiness;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationService;
use Prisma\Sif\Service\NoviceSecretarySmtpRecipientGuard;
use Prisma\Sif\Service\NovicePromotionGrantService;

$passed=0;
function verify(bool $ok,string $reason):void{global $passed;if(!$ok)throw new RuntimeException($reason);++$passed;}
function refused(callable $call,int $code=409):void{
    try{$call();}catch(SifException $error){verify($error->getCode()===$code,'exact controlled refusal');return;}
    throw new RuntimeException('Non-financial review crossed an unauthorized boundary');
}
function readPlan(string $sql,array|Closure $rows):array{return ['sql'=>$sql,'rows'=>$rows];}
$enrollment=['ID'=>77,'IDPAG'=>707,'CURS'=>'ALTRE','DNI'=>'XYZ1234567890123456789012',
    'NOM'=>'Joana','COGNOMS'=>'Prova','CORREU'=>'student@example.test','ANY'=>2026,'MES'=>'11','VALIDAT'=>0];
$plans=[readPlan('FROM commercial_operation op',[]),readPlan('FROM commercial_operation',[]),
    readPlan('information_schema.COLUMNS',[['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>30,'IS_NULLABLE'=>'YES','EXTRA'=>'']]),
    ['sql'=>'INSERT INTO commercial_operation','capture'=>'operation'],
    ['sql'=>'INSERT INTO commercial_operation_party','capture'=>'party'],
    ['sql'=>'INSERT INTO discount_validation','capture'=>'validation']];
$sif=new Uc111FaultPdo($plans);$web=new Uc111FaultPdo([readPlan('FROM inscripcions',[$enrollment])]);
$context=(new NoviceSecretaryOperationResolver(new UuidGenerator()))->resolve($sif,$web,77,'synthetic-secretary');
$stored=$sif->captured['operation'];$party=$sif->captured['party'];$validation=$sif->captured['validation'];
verify($context['promotion_eligible']===false&&$context['course_code']==='ALTRE','all courses can get a secretary review');
verify($stored[2]==='VALIDATION'&&$stored[9]==='NON_BILLABLE'&&array_slice($stored,13,3)===['0.00','0.00','0.00'],
    'administrative record contains no course monetary authorization');
verify($party[3]===$enrollment['DNI']&&$party[7]===null,'full document retained, no financial participant line');
$price=json_decode($stored[16],true,32,JSON_THROW_ON_ERROR);
verify($price['payment_enabled']===false&&$price['promotion_eligible']===false&&$price['fiscal_authorized']===false,
    'non-JASOM review cannot authorize payment, invoice or balance');
verify($sif->commits===1&&$sif->plans===[]&&$web->plans===[],'preparation is one complete independent transaction');
$op=['UUID_OPERATION'=>$stored[0],'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'77','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'ALTRE',
    'STATUS'=>'PENDING_VALIDATION','OPERATION_TYPE'=>'VALIDATION','CLASSIFICATION'=>'NON_BILLABLE',
    'PRICE_SNAPSHOT_JSON'=>$stored[16],'CREATED_AT'=>'2026-11-01 00:00:00','CURRENCY'=>'EUR',
    'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null];
$person=['PARTY_KEY'=>$party[1],'NIF_CIF'=>$party[3]];
$projector=new NovicePromotionSecretaryDecisionProjector(new UuidGenerator());
foreach([1=>'VALIDATED',2=>'REJECTED'] as $state=>$decision){
    $legacy=$enrollment;$legacy['VALIDAT']=$state;
    $sif=new Uc111FaultPdo([readPlan('FROM commercial_operation',[$op]),readPlan('FROM commercial_operation_party',[$person]),
        readPlan('FROM discount_validation',[['UUID_VALIDATION'=>$validation[0],'STATUS'=>'PENDING','SUBJECT_PARTY_KEY'=>$party[1]]]),
        ['sql'=>'UPDATE discount_validation','capture'=>'decision'],['sql'=>'UPDATE commercial_operation','capture'=>'projected']]);
    $result=$projector->projectDecision($sif,new Uc111FaultPdo([readPlan('FROM inscripcions',[$legacy])]),$stored[0],'synthetic-secretary');
    verify($result['decision']===$decision&&!$result['idempotency_reused'],'both non-JASOM decisions project');
    verify(str_contains($sif->queries[4],"STATUS = 'REVIEW_COMPLETED'")&&str_contains($sif->queries[4],"CLASSIFICATION = 'NON_BILLABLE'"),
        'projection completes administrative review without opening a commercial right');
    $rule=json_decode($sif->captured['decision'][2],true,32,JSON_THROW_ON_ERROR);
    verify($rule['promotion_eligible']===false&&$rule['origin_program']==='ALTRE','stored decision never promises JASOM promotion');
    $done=$op;$done['STATUS']='REVIEW_COMPLETED';
    $sif=new Uc111FaultPdo([readPlan('FROM commercial_operation',[$done]),readPlan('FROM commercial_operation_party',[$person]),
        readPlan('FROM discount_validation',[['UUID_VALIDATION'=>$validation[0],'STATUS'=>$decision,'SUBJECT_PARTY_KEY'=>$party[1]]])]);
    $replay=$projector->projectDecision($sif,new Uc111FaultPdo([readPlan('FROM inscripcions',[$legacy])]),$stored[0],'synthetic-secretary');
    verify($replay['idempotency_reused']&&count($sif->queries)===3,'same decision reuses reviewed state without another write');
    $projected=$done+['OPERATION_STATUS'=>'REVIEW_COMPLETED','DECISION_STATUS'=>$decision,'SUBJECT_PARTY_KEY'=>$party[1]]+$person;
    $messages=(new NovicePromotionSecretaryNotificationPlan())->build($stored[0],77,$decision,
        'student@example.test','resguard.secretaria@formacio.prisma.cat','ALTRE');
    $queuePlans=[readPlan('FROM commercial_operation op',[$projected])];
    foreach($messages as $index=>$message){
        $queuePlans[]=readPlan('FROM notification_outbox',[]);
        $queuePlans[]=['sql'=>'INSERT INTO notification_outbox','capture'=>'notice'.$index];
        $queuePlans[]=readPlan('FROM notification_outbox',static function(Uc111FaultPdo $db)use($index):array{
            $a=$db->captured['notice'.$index];
            return [['UUID_NOTIFICATION'=>$a[0],'IDEMPOTENCY_KEY'=>$a[1],'TEMPLATE_CODE'=>$a[2],'TEMPLATE_VERSION'=>$a[3],
                'RECIPIENT_TYPE'=>$a[4],'RECIPIENT_HASH'=>$a[5],'PAYLOAD_JSON'=>$a[6],'UUID_FACTURA'=>$a[7],
                'UUID_PAYMENT'=>$a[8],'STATUS'=>'PENDING','CORRELATION_ID'=>$a[9]]];
        });
    }
    $sif=new Uc111FaultPdo($queuePlans);
    $queue=(new NovicePromotionSecretaryNotificationService(new NotificationOutboxRepository(new UuidGenerator()),
        new NovicePromotionSecretaryNotificationPlan(),'resguard.secretaria@formacio.prisma.cat'))
        ->enqueueConfirmedDecision($sif,new Uc111FaultPdo([readPlan('FROM inscripcions',[$legacy])]),$stored[0]);
    verify(count($queue['notifications'])===2&&$sif->plans===[]&&$sif->commits===1,'exactly two durable outbox records are queued');
    foreach($queue['notifications'] as $index=>$notice){
        verify($notice['status']==='PENDING'&&!$notice['idempotency_reused'],'queued never means SMTP sent');
        $message=$messages[$index];$a=$sif->captured['notice'.$index];
        $row=$projected+['UUID_NOTIFICATION'=>$a[0],'NOTIFICATION_STATUS'=>'SENDING','ATTEMPT_STATUS'=>'SENDING',
            'JOURNAL_STATE'=>'OUTBOX_QUEUED','ID_INSC'=>77,'DESIRED_VALIDAT'=>$state,'RECIPIENT_TYPE'=>$a[4],
            'RECIPIENT_HASH'=>$a[5],'IDEMPOTENCY_KEY'=>$a[1],'TEMPLATE_CODE'=>$a[2],'TEMPLATE_VERSION'=>$a[3],
            'CORRELATION_ID'=>$a[9],'PAYLOAD_JSON'=>$a[6],
            'STUDENT_UUID_NOTIFICATION'=>$sif->captured['notice0'][0],'SECRETARY_UUID_NOTIFICATION'=>$sif->captured['notice1'][0],
            'STUDENT_RECIPIENT_HASH'=>$sif->captured['notice0'][5],'SECRETARY_RECIPIENT_HASH'=>$sif->captured['notice1'][5]];
        $email=$index===0?'student@example.test':'resguard.secretaria@formacio.prisma.cat';
        $authorized=(new NoviceSecretarySmtpRecipientGuard())->authorize(new Uc111FaultPdo([readPlan('FROM notification_outbox n',[$row])]),
            $a[0],'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$email);
        verify($authorized===$email,'real SMTP recipient guard accepts the completed administrative decision only');
    }
    $ready=$projected+['JOURNAL_STATE'=>'OUTBOX_QUEUED','DESIRED_VALIDAT'=>$state];
    NoviceSecretaryPaymentReadiness::assertReady(new Uc111FaultPdo([readPlan('FROM novice_secretary_decision_journal',[$ready])]),
        new Uc111FaultPdo([readPlan('FROM inscripcions',[$legacy])]),77,true);
    verify(true,'payment access requires the completed independent novice journal');
}
// Readiness is not a general discount URL capability and grants remain JASOM-only.
refused(fn()=>NoviceSecretaryPaymentReadiness::assertReady(new Uc111FaultPdo([]),new Uc111FaultPdo([readPlan('FROM inscripcions',[])]),77,true));
foreach(['UUID_INTENT','UUID_PAYMENT','UUID_FACTURA'] as $effect){$altered=$op;$altered[$effect]='foreign-effect';
    refused(fn()=>NoviceSecretaryOperationPolicy::administrative($altered));}
$altered=$op;$decoded=$price;$decoded['promotion_eligible']=true;$altered['PRICE_SNAPSHOT_JSON']=json_encode($decoded);
refused(fn()=>NoviceSecretaryOperationPolicy::administrative($altered));
$sif=new Uc111FaultPdo([readPlan('FROM commercial_operation WHERE',[$op]),readPlan('FROM novice_promotion_grant',[])]);
refused(fn()=>(new NovicePromotionGrantService(new UuidGenerator()))->issueForOperation($sif,$stored[0]));
verify(count($sif->queries)===2&&$sif->rollbacks===1,'administrative approval cannot issue promotional credit');
$bad=$plans;$bad[0]['sql_state']='HY000';
$sif=new Uc111FaultPdo($bad);
refused(fn()=>(new NoviceSecretaryOperationResolver(new UuidGenerator()))->resolve($sif,
    new Uc111FaultPdo([readPlan('FROM inscripcions',[$enrollment])]),77,'synthetic-secretary'),503);
verify($sif->captured===[],'failed source read cannot manufacture a review');
echo "UC111 non-JASOM preparation/decision/outbox/guards: {$passed} PASS / 0 FAIL (synthetic PDO, no SMTP).\n";
