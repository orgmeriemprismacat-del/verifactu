<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/Uc111JasomStageRecoveryAssessment.php';
$pass=0;
function eqUc111(string $expected, array $result, string $status, ?string $ack=null): void {
    global $pass;
    if (Uc111JasomStageRecoveryAssessment::classify($result,$status,$ack)!==$expected) throw new RuntimeException('Wrong recovery decision');
    $pass++;
}
function denyUc111(array $result, string $status='PROCESSING', ?string $ack=null): void {
    global $pass;
    try { Uc111JasomStageRecoveryAssessment::classify($result,$status,$ack); }
    catch(RuntimeException $e){ if($e->getMessage()!=='UC111_RECOVERY_UNTRUSTED') throw $e; $pass++;return;}
    throw new RuntimeException('Untrusted response accepted');
}
$uuid='a981d09c-f820-4f54-93aa-e33a17ab2012';
$op=['uuid_operation'=>$uuid,'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013','status'=>'PENDING_VALIDATION','idempotency_reused'=>true];
$ok=['found'=>true,'ack_eligible'=>true,'manual_review'=>false,'operation'=>$op];
$absent=['found'=>false,'ack_eligible'=>false,'manual_review'=>true];
$advanced=['found'=>true,'ack_eligible'=>false,'manual_review'=>true];
foreach(['PENDING','PROCESSING','REVIEW_REQUIRED','FAILED'] as $state) {
    eqUc111('PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW',$ok,$state);
    eqUc111('PAY_ABSENT_MANUAL_REVIEW',$absent,$state);
    eqUc111('PAY_ADVANCED_MANUAL_REVIEW',$advanced,$state);
}
eqUc111('ALREADY_ACKNOWLEDGED_NO_ACTION',$ok,'ACKNOWLEDGED',$uuid);
eqUc111('WEB_PAY_ACK_CONFLICT_MANUAL_REVIEW',$ok,'ACKNOWLEDGED');
eqUc111('WEB_PAY_ACK_CONFLICT_MANUAL_REVIEW',$ok,'ACKNOWLEDGED','a981d09c-f820-4f54-93aa-e33a17ab2019');
eqUc111('WEB_PAY_ACK_CONFLICT_MANUAL_REVIEW',$ok,'PROCESSING',$uuid);
foreach([
    [],['found'=>1,'ack_eligible'=>false,'manual_review'=>true],
    ['found'=>true,'ack_eligible'=>true,'manual_review'=>true],
    ['found'=>false,'ack_eligible'=>false,'manual_review'=>false],
    $ok+['extra'=>'ignore'],
    array_replace($ok,['operation'=>null]),
    array_replace($ok,['operation'=>['uuid_operation'=>'bad']]),
    array_replace($ok,['operation'=>array_replace($op,['uuid_validation'=>'bad'])]),
    array_replace($ok,['operation'=>array_replace($op,['status'=>'VALIDATED'])]),
    array_replace($ok,['operation'=>array_replace($op,['idempotency_reused'=>false])]),
    array_replace($absent,['operation'=>$op]),
    array_replace($advanced,['operation'=>$op]),
] as $bad) denyUc111($bad);
foreach(['','UNKNOWN','COMMITTED','0'] as $state)denyUc111($ok,$state);
// Ensure the PAY/WEB UUIDv4 contract is not weakened to v1 or malformed UUIDs.
foreach (['a981d09c-f820-1f54-93aa-e33a17ab2012',
          'a981d09c-f820-4f5-93aa-e33a17ab2012',
          'a981d09c-f820-4f543-93aa-e33a17ab2012',
          'a981d09c-f820-4f54-73aa-e33a17ab2012'] as $badUuid) {
    denyUc111(array_replace($ok, ['operation' => array_replace($op,
        ['uuid_operation' => $badUuid])]));
}
echo "UC111 staging recovery assessment: $pass PASS / 0 FAIL (no DB/HTTP/state change).\n";
