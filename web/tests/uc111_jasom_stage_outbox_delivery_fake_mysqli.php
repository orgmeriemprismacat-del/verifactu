<?php

declare(strict_types=1);

/**
 * Run: php -n web/tests/uc111_jasom_stage_outbox_delivery_fake_mysqli.php
 * Exercises actual disposition helper, no MySQL/PAY or HTTP.
 */
require __DIR__ . '/uc111_jasom_stage_outbox_fake_mysqli.php';
require dirname(__DIR__) . '/app/inc/Uc111JasomStageOutboxDelivery.php';
$beforeDelivery = $passed;

// One committed JASOM, one pending recent_titulat, one matching UC107
// receipt and the event fingerprint. No personal identity/pricing in fixture.
$source = [
    'INSCRIPCIO','77','NOVICE_JASOM_STAGE_REQUESTED',
    hash('sha256','uc111:stage-intent:v1|77|90'),
    'PENDING',null,null,0,'JASOM',90,'0',0,'CURS','COMMITTED',90,
];
$read = ['rows'=>[$source]];
$post = ['claimed_source'=>true,'row'=>$source];
$db = new mysqli([$read,['affected'=>1],$post]);
$token = Uc111JasomStageOutboxDelivery::claim($db,77);
uc111Check((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$token),'claim token UUID');
uc111Check(count($db->sql)===3,'source before AND after claim');
uc111Check(str_contains($db->sql[0],'JOIN recent_titulat'),'source includes novice row');
uc111Check(str_contains($db->sql[0],'uc107_enrollment_receipt'),'source includes confirmed receipt');
uc111Check(str_contains($db->sql[0],'information_schema.TABLES'),'four InnoDB engines');
uc111Check($db->statements[1]->inputs['types']==='sss','claim bind typed');
uc111Check($db->statements[1]->inputs['values'][1]==='UC111|JASOM|INSCRIPCIO:77','claim key');
uc111Check($db->statements[1]->inputs['values'][2]===$source[3],'claim fingerprint');
uc111Check(str_contains($db->sql[1],"STATUS='PENDING'"),'claim only pending');
uc111Check(str_contains($db->sql[1],'SNAPSHOT_SHA256=?'),'claim CAS source hash');
uc111Check(str_contains($db->sql[1],'ATTEMPTS<5'),'claim bounded');
uc111Check(str_contains($db->sql[1],'CLAIM_TOKEN IS NULL'),'claim unoccupied');
uc111Check(str_contains($db->sql[1],'NEXT_ATTEMPT_AT'),'claim due');
uc111Check($db->statements[0]->closed && $db->statements[1]->closed && $db->statements[2]->closed,'claim statements closed');
foreach ([['affected'=>0],['affected'=>2],['prepare_ok'=>false],['execute_ok'=>false],['bind_ok'=>false]] as $fault) {
    $x=new mysqli([$read,$fault]);
    uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::claim($x,77),'UC111_STAGE_CLAIM_UNAVAILABLE');
    if ($x->statements!==[]) uc111Check($x->statements[0]->closed,'source closes on update failure');
}
foreach ([[11=>1],[3=>str_repeat('a',64)],[4=>'REVIEW_REQUIRED']] as $changed) {
    $bad=array_replace($source,$changed);
    $x=new mysqli([['rows'=>[$bad]]]);
    uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::claim($x,77),'UC111_STAGE_SOURCE_REVIEW_REQUIRED');
    uc111Check(count($x->sql)===1,'bad source never claimed');
}
// Committed source changed DURING CAS: mark REVIEW_REQUIRED before PAY.
$x=new mysqli([$read,['affected'=>1],['claimed_source'=>true,'row'=>$source,'override'=>[11=>1]],['affected'=>1]]);
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::claim($x,77),'UC111_STAGE_SOURCE_REVIEW_REQUIRED');
uc111Check(count($x->sql)===4,'postclaim regression reviewed');
uc111Check(str_contains($x->sql[3],"STATUS='REVIEW_REQUIRED'"),'postclaim no auto retry');
uc111Check($x->statements[3]->inputs['values'][0]==='SOURCE_CHANGED','postclaim reason bounded');
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::claim(new mysqli([]),0),'UC111_STAGE_OUTBOX_ID_INVALID');
$operation=[
    'uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2012',
    'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
    'status'=>'PENDING_VALIDATION',
    'idempotency_reused'=>false,
];
Uc111JasomStageOutboxDelivery::assertSuccessfulStageResult($operation);$passed++;
foreach ([
    ['uuid_operation'=>'bad'],['uuid_validation'=>'bad'],
    ['uuid_validation'=>null],['status'=>'VALIDATED'],['status'=>'ERROR'],
    ['idempotency_reused'=>'false'],['idempotency_reused'=>null],
    ['uuid_operation'=>'A981D09C-F820-4F54-93AA-E33A17AB2012'],
] as $change) {
    uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::assertSuccessfulStageResult(array_replace($operation,$change)),'UC111_STAGE_REMOTE_RESULT_UNTRUSTED');
}
$db = new mysqli([['affected'=>1]]);
Uc111JasomStageOutboxDelivery::acknowledge($db,77,$token,$operation,90);
uc111Check($db->statements[0]->inputs['types']==='sssss','ack binds typed');
uc111Check($db->statements[0]->inputs['values']===[
    $operation['uuid_operation'],'UC111|JASOM|INSCRIPCIO:77',$token,'77',$source[3],
],'ack exact UUID/idempotency/claim');
uc111Check(str_contains($db->sql[0],"STATUS='PROCESSING'"),'ack only owned processing');
uc111Check(str_contains($db->sql[0],'ACK_RESOURCE_UUID IS NULL'),'ack no replacement');
uc111Check(str_contains($db->sql[0],'CAST(SNAPSHOT_SHA256 AS BINARY)=?')
    && str_contains($db->sql[0],'CAST(SOURCE_ID AS BINARY)=?'),'ACK pins exact source bytes');
uc111Check($db->statements[0]->closed,'ack statement closed');
$pinned=new mysqli([['affected'=>1]]);
Uc111JasomStageOutboxDelivery::acknowledge($pinned,77,$token,$operation,90,str_repeat('a',64));
uc111Check(str_contains($pinned->sql[0],'SHA2(SOURCE_SNAPSHOT_JSON,256)=?'),'ACK pins canonical price bytes');
uc111Check($pinned->statements[0]->inputs['types']==='ssssss'
    &&$pinned->statements[0]->inputs['values'][5]===str_repeat('a',64),'price digest is bound, not SQL interpolated');
foreach ([['affected'=>0],['affected'=>2],['execute_ok'=>false],['prepare_ok'=>false],['bind_ok'=>false]] as $fault) {
    $x=new mysqli([$fault]);
    uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::acknowledge($x,77,$token,$operation,90),'UC111_STAGE_ACK_REVIEW_REQUIRED');
    if ($x->statements!==[]) uc111Check($x->statements[0]->closed,'ack failure closes');
}
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::acknowledge(new mysqli([]),77,'invalid',$operation,90),'UC111_STAGE_CLAIM_TOKEN_INVALID');
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::acknowledge(new mysqli([]),77,$token,['status'=>'FAILED'],90),'UC111_STAGE_REMOTE_RESULT_UNTRUSTED');
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::acknowledge(new mysqli([]),77,$token,$operation,0),'UC111_STAGE_ACK_REVIEW_REQUIRED');
foreach (['NETWORK_OUTCOME_UNKNOWN','PAY_RESULT_UNTRUSTED','TRUSTED_CONTEXT_MISSING','SOURCE_CHANGED','REMOTE_REJECTED'] as $code) {
    $x=new mysqli([['affected'=>1]]);
    Uc111JasomStageOutboxDelivery::requireReview($x,77,$token,$code);
    uc111Check($x->statements[0]->inputs['types']==='sss','review bind');
    uc111Check($x->statements[0]->inputs['values']===[
        $code,'UC111|JASOM|INSCRIPCIO:77',$token,
    ],'review owned exact claim');
    uc111Check(str_contains($x->sql[0],"STATUS='REVIEW_REQUIRED'"),'review no retry');
    uc111Check($x->statements[0]->closed,'review closes');
}
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::requireReview(new mysqli([]),77,$token,'ANY'), 'UC111_STAGE_REVIEW_REASON_INVALID');
uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::requireReview(new mysqli([]),77,'bad','NETWORK_OUTCOME_UNKNOWN'),'UC111_STAGE_CLAIM_TOKEN_INVALID');
foreach ([['affected'=>0],['affected'=>2],['prepare_ok'=>false],['bind_ok'=>false],['execute_ok'=>false]] as $fault) {
    $x=new mysqli([$fault]);
    uc111Throws(static fn()=>Uc111JasomStageOutboxDelivery::requireReview($x,77,$token,'NETWORK_OUTCOME_UNKNOWN'),'UC111_STAGE_REVIEW_WRITE_FAILED');
    if ($x->statements!==[]) uc111Check($x->statements[0]->closed,'review failure closed');
}
echo 'UC111 stage claim/disposition fake mysqli: '.($passed-$beforeDelivery).' PASS / 0 FAIL (no PAY/MySQL).'."\n";
