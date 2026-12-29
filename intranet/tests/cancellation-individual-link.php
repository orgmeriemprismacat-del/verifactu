<?php
declare(strict_types=1);
// Only build signed command inputs and check the owner policy. No I/O to DEV.
require_once __DIR__.'/../app/SifInternalApiClient.php';
require_once __DIR__.'/../../sif/src/Service/EnrollmentCancellationRouteAuthority.php';
require_once __DIR__.'/../../sif/src/Service/EnrollmentCancellationWebApproval.php';
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Authority;
function checkLink(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected individual link contract');}
$env=['SIF_ENV'=>'development','SIF_INTERNAL_API_KEY_ID'=>'test','SIF_INTERNAL_API_SECRET'=>'test',
    'SIF_PAYMENT_LINK_BLOCK_API_URL'=>'','SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH'=>'',
    'SIF_ENROLLMENT_CANCELLATION_API_URL'=>'','SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH'=>''];
$old=[];
foreach ($env as $key=>$v) {$old[$key]=getenv($key);putenv($key.'='.$v);}
try {
    $client=new class(devScope:'UC006_INDIVIDUAL') extends SifInternalApiClient {
        public function manageEnrollmentCancellation(string $actorId,array $roles,array $payload):array {
            return [$actorId,$roles,$payload];
        }
    };
    (new ReflectionProperty(SifInternalApiClient::class,'individualCancellation'))->setValue($client,true);
    $roles=['1','INTRANET_PAYMENT_LINK_REVOCATION_GRANTED'];
    $preview=['action'=>'individual_link_preview','id_insc'=>23,'idpag'=>45];
    $block=array_replace($preview,['action'=>'individual_link_block']);
    checkLink($client->previewOriginalCoursePaymentLink('op',$roles,23,45)===['op',$roles,$preview]);
    checkLink($client->blockOriginalCoursePaymentLink('op',$roles,23,45,'WITHDRAWAL')===['op',$roles,$block]);
    foreach ([$preview,$block] as $command) {
        checkLink(Authority::allowsIndividualLink($command,$roles));
        checkLink(!Authority::allowsIndividualLink($command,['1']));
        checkLink(!Authority::allowsIndividualLink($command,['PAYMENT_CHANNEL',...$roles]));
        foreach ([['cur010_context'=>null],['actor'=>'op'],['source_type'=>'CURS'],['idpag'=>0],
            ['id_insc'=>'23'],['action'=>'link_block'],['individual_preparation'=>true]] as $bad)
            checkLink(!Authority::allowsIndividualLink($bad+$command,$roles));
    }
    foreach (['COURSE_CHANGE','ADMIN_INVALIDATION','PAYER_TRANSFER'] as $reason) {
        try {$client->blockOriginalCoursePaymentLink('op',$roles,23,45,$reason);throw new LogicException('Wrong reason');}
        catch(RuntimeException $e){checkLink($e->getCode()===403);}
    }
    putenv('SIF_PAYMENT_LINK_BLOCK_API_URL=https://pay-dev.prisma.cat:123/api/redsys/payment-link/block.php');
    try {$client->previewOriginalCoursePaymentLink('op',$roles,23,45);throw new LogicException('Conflicting pin');}
    catch(RuntimeException $e){checkLink($e->getCode()===403);}
    $intent=['reason'=>'Baixa','notes'=>'','skip'=>true,'choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0,
        'notices'=>['tutor_hash'=>null],'mail'=>['student_hash'=>null,'author'=>'QA','department'=>'Gestió',
        'course'=>['TITOL'=>'Prova','DATAI'=>'2026-03-01'],'more'=>false]];
    $row=['enrollment_id'=>23,'request_id'=>'CANCEL-'.str_repeat('a',32),'actor'=>'op','phase'=>'BLOCKING_PAY',
        'state'=>'X','IDPAG'=>'45','TIPUS_INSC'=>'I','DATA_BAIXA'=>'2026-03-01 14:25:00',
        'input_hash'=>hash('sha256',json_encode($intent)),'decision_json'=>json_encode($intent)];
    checkLink(Authority::matchesIndividualBlock($block,$row,'op'));
    foreach ([['phase'=>'APPROVED'],['actor'=>'other'],['state'=>'1'],['IDPAG'=>'46'],['DATA_BAIXA'=>'0000-00-00'],
        ['input_hash'=>str_repeat('b',64)],['TIPUS_INSC'=>'P'],['enrollment_id'=>24]] as $bad)
        checkLink(!Authority::matchesIndividualBlock($block,$bad+$row,'op'));
    echo "PASS UC006 individual link transport, grant, journal and withdrawal scope\n";
} finally {foreach ($old as $key=>$value) putenv($value===false?$key:$key.'='.$value);}
