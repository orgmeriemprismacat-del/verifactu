<?php
declare(strict_types=1);
require_once __DIR__.'/../app/FinalDebtClaimReview.php';
function check(bool $valid,string $label): void {if(!$valid) throw new RuntimeException($label);echo "PASS $label\n";}
$row=['ID'=>15,'ANY'=>2026,'MES'=>'01','CURS'=>'C01','NOM'=>'<Nom>','COGNOMS'=>'Prova','A_PAGAR'=>'100.00',
    'PAGAMENT'=>'20.30','TIPUS_INSC'=>'I','ENTITAT'=>null,'IDPAG'=>99,'CERTIFICAT'=>'no aprovat','GENERAT'=>0,
    'reclamat'=>'1a reclamació','data_reclamacio'=>'2026-02-01','pag_observacions'=>'','STATE'=>'1','FRACCIONAT'=>0,'FRACCIO'=>0,
    'DATAF'=>'2026-02-01','NOM_CURS'=>'Curs','HORES'=>50,'MEMBERS'=>1,'MOTIU_BAIXA'=>null,'DATA_BAIXA'=>null];
$p=FinalDebtClaimReader::project($row);
check($p['pending']===7970 && $p['paid']===2030,'cents and partial payment');
check($p['legacy_plan']['target']==='X'&&$p['legacy_plan']['withdraw_campus'],'original no approved independent');
check(in_array('PARTIAL_PAYMENT',$p['issues'],true)&&!in_array('EXTENSION_UNVERIFIED',$p['issues'],true),'partial evidence; original FINAL ignores extensions');
$a=array_replace($row,['CERTIFICAT'=>'aprovat','TIPUS_INSC'=>'G','MEMBERS'=>2]);
$p2=FinalDebtClaimReader::project($a);
check($p2['legacy_plan']['target']==='M'&&!$p2['legacy_plan']['withdraw_campus']&&$p2['legacy_plan']['recipient']==='GROUP_RESPONSIBLE','approved group legacy plan');
$p3=FinalDebtClaimReader::project(array_replace($row,['ENTITAT'=>'X','CERTIFICAT'=>'aprovat','GENERAT'=>1]));
check($p3['entity']&&!$p3['legacy_plan']['withdraw_campus']&&in_array('CERTIFICATE_GENERATED',$p3['issues'],true),'entity and certificate');
check(FinalDebtClaimReader::project(array_replace($row,['CERTIFICAT'=>'']))['legacy_plan']['target']===null,'unknown result never treated as approved');
check(FinalDebtClaimReader::cents('0.009')===null&&FinalDebtClaimReader::cents('1.0000')===100,'strict decimal');
check(!FinalDebtClaimReader::reviewable(array_replace($row,['DATAF'=>FinalDebtClaimReader::today()])),'not eligible before +8 days');
check(!FinalDebtClaimReader::reviewable(array_replace($row,['PAGAMENT'=>'100.00'])),'paid enrollment excluded');
$history=static fn($id)=>['_http_status'=>200,'ok'=>true,'source_id'=>(string)$id,'history'=>[['UUID_EVENT'=>'e','STATE'=>'OPEN','EVENT_RESULT'=>'APPLIED','DELIVERY_STATUS'=>'SENT']]];
$economics=static fn($id)=>['_http_status'=>200,'ok'=>true,'read_only'=>true,'projection'=>'FULL','person'=>['anchor_enrollment_id'=>$id],
    'pending_review'=>['ledger_integrity'=>[]],'fund_balances'=>[['id_insc'=>$id,'available_amount'=>'10.00','integrity_status'=>'OK']]];
$r=FinalDebtClaimReview::inspect($row,$p['fingerprint'],$history,$economics);
check($r['can_execute']===false&&$r['mutation_attempted']===false&&$r['economic']['available_funds']===1000,'read only and funds not treated as paid');
check(in_array('SIF_APPLIED_WEB_ACTIVE',$r['reasons'],true),'divergence WEB SIF');
try {FinalDebtClaimReview::inspect($row,str_repeat('0',64),static fn()=>throw new LogicException('called'),static fn()=>throw new LogicException('called'));throw new LogicException('should reject');}
catch(RuntimeException $e){check($e->getCode()===409,'stale fingerprint blocks remote calls');}
$r=FinalDebtClaimReview::inspect($row,$p['fingerprint'],static fn()=>['_http_status'=>503],static fn()=>['_http_status'=>503]);
check($r['journal']===null&&$r['economic']===null&&$r['can_execute']===false&&in_array('UC012_UNAVAILABLE',$r['reasons'],true),'503 is unavailable not no history');
$closed=array_replace($row,['STATE'=>'X','MOTIU_BAIXA'=>'Baixa no aprovat i no pagat']);
check(FinalDebtClaimReader::reviewable($closed),'historical legacy trace accessible');
$r=FinalDebtClaimReview::inspect($closed,FinalDebtClaimReader::project($closed)['fingerprint'],static fn($id)=>['_http_status'=>200,'ok'=>true,'source_id'=>(string)$id,'history'=>[]],$economics);
check(in_array('WEB_CLOSED_WITHOUT_FINAL_EVENT',$r['reasons'],true),'closed WEB without FINAL event requires review');
foreach([['TIPUS_INSC'=>'G','MEMBERS'=>2],['ENTITAT'=>'X']] as $scope){
    $shared=FinalDebtClaimReader::project(array_replace($row,$scope));
    check($shared['legacy_plan']['target']==='X'&&!$shared['legacy_plan']['withdraw_campus']
        &&$shared['legacy_plan']['paid_notice_variant']===null&&in_array('SHARED_X_REQUIRES_PAY_SCOPE',$shared['issues'],true),
        'Original shared X demands responsible payment, no student reserve promise');
}

// A paid/reactivated M remains accessible for receipt-only reconciliation.
$marked=array_replace($row,['STATE'=>'1','PAGAMENT'=>'100.00','OBSERVACIONS'=>'[SIF_UC012_FINAL:01234567-89ab-4cde-8f01-234567890abc]']);
check(FinalDebtClaimReader::reviewable($marked),'paid FINAL marker preserves history');
check(!FinalDebtClaimReader::reviewable(array_replace($marked,['OBSERVACIONS'=>'[SIF_UC012_FINAL:invalid]'])),'malformed marker never permits unrelated review');
$r=FinalDebtClaimReview::inspect($marked,FinalDebtClaimReader::project($marked)['fingerprint'],$history,$economics);
check(!in_array('SIF_APPLIED_WEB_ACTIVE',$r['reasons'],true),'settled active enrollment not false-positive divergence');
$primary='01234567-89ab-4cde-8f01-234567890abc';
$archive='01234567-89ab-4cde-8f01-234567890abd';
$event=['UUID_EVENT'=>'e','STATE'=>'OPEN','EVENT_RESULT'=>'REQUESTED','TUTOR_REQUIRED'=>'0','UUID_NOTIFICATION'=>$primary,
    'DELIVERY_STATUS'=>'PENDING','ARCHIVE_NOTIFICATION'=>$archive,'ARCHIVE_STATUS'=>'PENDING'];
$actions=FinalDebtClaimReview::deliveryActions([$event]);
check(count($actions)===2&&$actions[0]===['action'=>'check_delivery','uuid_notification'=>$primary,'destination'=>'PRIMARY'],'two distinct non-SMTP checks');
check(FinalDebtClaimReview::deliveryActions([array_replace($event,['ARCHIVE_NOTIFICATION'=>$primary])])===[],'duplicate UUID blocked');
check(FinalDebtClaimReview::deliveryActions([array_replace($event,['TUTOR_REQUIRED'=>'1'])])===[],'missing required tutor bundle blocked');
check(FinalDebtClaimReview::deliveryActions([$event,'malformed'])===[],'malformed history blocked');
check(FinalDebtClaimReview::deliveryActions([array_replace($event,['STATE'=>'CLOSED'])])===[],'closed pending delivery blocked');
$sent=array_replace($event,['STATE'=>'CLOSED','DELIVERY_STATUS'=>'SENT','ARCHIVE_STATUS'=>'SENT']);
check(FinalDebtClaimReview::deliveryActions([$sent])===[['action'=>'reconcile_delivery','uuid_notification'=>$primary,'destination'=>'PRIMARY']],'closed all-sent bundle can reconcile without resending');
check(FinalDebtClaimReview::deliveryActions([array_replace($sent,['ARCHIVE_STATUS'=>'SENDING'])])===[],'ambiguous receipt never reconciled or retried');
check(FinalDebtClaimReview::deliveryActions([array_replace($sent,['EVENT_RESULT'=>'APPLIED'])])===[],'applied history has no new actions');

$pack=FinalDebtClaimReader::project(array_replace($row,['TIPUS_INSC'=>'P','MEMBERS'=>3]));
check($pack['legacy_plan']['target']==='X'&&$pack['legacy_plan']['withdraw_campus']
    &&$pack['legacy_plan']['recipient']==='STUDENT_AND_TUTOR'&&$pack['legacy_plan']['paid_notice_variant']==='RESERVATION'
    &&in_array('PACK_X_REQUIRES_UC006_SCOPE',$pack['issues'],true)
    &&!in_array('SHARED_X_REQUIRES_PAY_SCOPE',$pack['issues'],true),'Original PACK X student, not group responsible; UC006 shared proof needed');
$packM=FinalDebtClaimReader::project(array_replace($row,['TIPUS_INSC'=>'P','MEMBERS'=>3,'CERTIFICAT'=>'aprovat']));
check($packM['legacy_plan']['target']==='M'&&$packM['legacy_plan']['withdraw_campus']
    &&$packM['legacy_plan']['recipient']==='STUDENT_AND_TUTOR','Original PACK M student and campus plan');

foreach(['G','P'] as $type){
    foreach(['aprovat'=>'M','no aprovat'=>'X'] as $certificate=>$target){
        $entityShared=FinalDebtClaimReader::project(array_replace($row,['TIPUS_INSC'=>$type,'ENTITAT'=>'B12345678','CERTIFICAT'=>$certificate,'MEMBERS'=>3]));
        check($entityShared['legacy_plan']['target']===$target&&!$entityShared['legacy_plan']['withdraw_campus']
            &&$entityShared['legacy_plan']['recipient']==='ENTITY_RESPONSIBLE','Entity takes precedence over shared group/pack');
        if($target==='X') check(in_array('SHARED_X_REQUIRES_PAY_SCOPE',$entityShared['issues'],true),'Shared X remains subject to financial authorization');
    }
}

$qaActions=FinalDebtClaimReview::deliveryActions([$event],true);
check(count($qaActions)===4&&$qaActions[1]===['action'=>'send_qa_delivery','uuid_notification'=>$primary,'destination'=>'PRIMARY']
    &&$qaActions[3]===['action'=>'send_qa_delivery','uuid_notification'=>$archive,'destination'=>'RESGUARD'],'Explicit QA for exact pending envelopes');
check(!in_array('send_qa_delivery',array_column(FinalDebtClaimReview::deliveryActions([$event]),'action'),true),'QA off by default');
$uncertain=array_replace($event,['DELIVERY_STATUS'=>'SENDING','ARCHIVE_STATUS'=>'PENDING']);
$remaining=FinalDebtClaimReview::deliveryActions([$uncertain],true);
check(count($remaining)===2&&$remaining[1]['uuid_notification']===$archive&&$remaining[1]['action']==='send_qa_delivery','Uncertain primary is never retried; independent pending archive remains');
check(FinalDebtClaimReview::deliveryActions([$sent],true)===[['action'=>'reconcile_delivery','uuid_notification'=>$primary,'destination'=>'PRIMARY']],'Completed bundle reconciles without transport even when QA enabled');
check(FinalDebtClaimReview::deliveryActions([array_replace($event,['ARCHIVE_NOTIFICATION'=>$primary])],true)===[],'Duplicate destinations cannot send QA');
check(FinalDebtClaimReview::deliveryActions([array_replace($event,['STATE'=>'CLOSED'])],true)===[],'Closed pending case cannot send QA');

$historicalX=array_replace($row,['STATE'=>'X','MOTIU_BAIXA'=>'Baixa no aprovat i no pagat','DATAF'=>FinalDebtClaimReader::today(),
    'OBSERVACIONS'=>'[SIF_UC006:'.str_repeat('a',64).':10]']);
check(FinalDebtClaimReader::hasFinalCancellationTrace($historicalX)&&FinalDebtClaimReader::reviewable($historicalX),'FINAL X remains visible after changed course end');
check(!FinalDebtClaimReader::reviewable(array_replace($historicalX,['OBSERVACIONS'=>'[SIF_UC006:'.str_repeat('a',64).':11]'])),'ordinary UC006 marker is not a FINAL X trace');
check(!FinalDebtClaimReader::reviewable(array_replace($historicalX,['MOTIU_BAIXA'=>'Baixa administrativa'])),'ordinary UC006 reason does not imply FINAL');
check(!FinalDebtClaimReader::reviewable(array_replace($historicalX,['OBSERVACIONS'=>$historicalX['OBSERVACIONS'].$historicalX['OBSERVACIONS']])),'duplicate trace does not prove FINAL X');
