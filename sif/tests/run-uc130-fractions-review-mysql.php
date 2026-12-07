<?php

declare(strict_types=1);

/** Independent fiscal review over the canonical consumer/callback fixture. */
define('UC130_OWNER_FIXTURE_ONLY',true);
$fixture=require __DIR__.'/run-uc130-owner-consumer-mysql.php';

use Prisma\Sif\Service\{Uc130CourseCheckoutContext,CourseLegacyPaymentSyncService};

$fractionTests=[];
$fractionTests['two-fractions-preserve-cents-and-historical-price']=static function()use($fixture):void {
    extract($fixture,EXTR_SKIP);
    [$grant]=$setup([410]);$web->exec('UPDATE inscripcions SET FRACCIONAT=1 WHERE ID=410');
    $grant['checkout_request_id']='11111111-1111-4111-a111-111111111111';
    $grant['requested_cents']=[410=>4001];$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    $first=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    check($first['amount']==='40.01','First fraction must be 40.01');
    $firstJson=$sif->query("SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS' AND SOURCE_ID='410'")->fetchColumn();
    $invoice=settleOwner($sif,$first['ds_order'],'40.01');
    $projection=(new CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$invoice['uuid_factura'],$invoice['num_visible'],$first['ds_order']);
    check($projection['status']==='PARTIALLY_PAID'&&$projection['projected_payment']==='40.01','First fraction must remain partial against frozen75.01');
    // Existing debt remains collectible when academic lifecycle moves on.
    $web->exec("UPDATE inscripcions SET `INSC CURS`='M' WHERE ID=410");
    $web->exec("UPDATE curs SET ESTAT='0' WHERE ID_CURS='EDITION-410'");
    $grant['checkout_request_id']='22222222-2222-4222-a222-222222222222';
    $grant['requested_cents']=[410=>3500];$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    $second=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    check($second['amount']==='35.00'&&$second['ds_order']!==$first['ds_order'],'Final fraction must use a new35.00order');
    $invoice=settleOwner($sif,$second['ds_order'],'35.00');
    $projection=(new CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$invoice['uuid_factura'],$invoice['num_visible'],$second['ds_order']);
    check($projection['status']==='PAID'&&$projection['projected_payment']==='75.01','Final fraction must mark paid at75.01');
    check($sif->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn()==='75.01','Collected cents do not equal frozen contract');
    check($sif->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn()==='75.01','Fiscal coverage duplicated or lost cents');
    check((int)$sif->query('SELECT COUNT(*) FROM factura')->fetchColumn()===2,'Each uncovered confirmed fraction must have its own invoice');
    $q=$sif->prepare('SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER=?');$q->execute([$first['ds_order']]);
    check($q->fetchColumn()===$firstJson,'Second fraction rewrote first immutable fiscal snapshot');
    check($web->query('SELECT A_PAGAR FROM inscripcions WHERE ID=410')->fetchColumn()==='80.00','Fractional projection rewrote historical price');
    check($web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=411')->fetchColumn()==='0.00','Fraction paid an unselected sibling');
};
$fractionTests['paid-partial-request-retry-returns-original-order']=static function()use($fixture):void {
    extract($fixture,EXTR_SKIP);
    [$grant]=$setup([410]);$web->exec('UPDATE inscripcions SET FRACCIONAT=1 WHERE ID=410');
    $grant['checkout_request_id']='33333333-3333-4333-a333-333333333333';
    $grant['requested_cents']=[410=>3000];$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    $first=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    $invoice=settleOwner($sif,$first['ds_order'],'30.00');
    (new CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$invoice['uuid_factura'],$invoice['num_visible'],$first['ds_order']);
    // Simulate loss of the Intranet acknowledgement: only the owner retained
    // this original request; its bank receipt committed before the retry.
    $again=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    check($again['uuid_intent']===$first['uuid_intent']&&$again['ds_order']===$first['ds_order'],'Same collection request created a second order after its partial receipt');
    check((int)$sif->query("SELECT COUNT(*) FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS' AND SOURCE_ID='410'")->fetchColumn()===1,'Partial replay created duplicate intent');
    check($web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=410')->fetchColumn()==='30.00','Partial replay changed paid projection');
};
$fractionTests['malformed-or-out-of-scope-fractions-write-no-intent']=static function()use($fixture):void {
    extract($fixture,EXTR_SKIP);
    foreach([null,[410=>0],[410=>-1],[410=>30.0],[410=>'3000'],[999=>3000],[410=>7502]] as $map) {
        [$grant]=$setup();$web->exec('UPDATE inscripcions SET FRACCIONAT=1 WHERE ID=410');
        $grant['checkout_request_id']='44444444-4444-4444-a444-444444444444';
        $grant['requested_cents']=$map;$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
        rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant));
        check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Invalid fraction wrote a financial intent');
    }
};
$fractionTests['fraction-does-not-enable-installments-on-source']=static function()use($fixture):void {
    extract($fixture,EXTR_SKIP);
    [$grant]=$setup();$grant['checkout_request_id']='55555555-5555-4555-a555-555555555555';
    $grant['requested_cents']=[410=>3000];$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant),'Partial payment is not enabled');
    check((int)$web->query('SELECT FRACCIONAT FROM inscripcions WHERE ID=410')->fetchColumn()===0,'UC130 enabled installments on WEB');
    check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Noninstallment source accepted a partial intent');
};
$fractionTests['shared-idpag-later-subset-fraction-keeps-each-enrollment-funds']=static function()use($fixture):void {
    extract($fixture,EXTR_SKIP);
    [$grant,$snapshot]=$setup();
    $web->exec('UPDATE inscripcions SET FRACCIONAT=1 WHERE ID=410');
    $web->exec('UPDATE inscripcions SET IDPAG=700 WHERE ID=411');
    $commercial->exec("UPDATE uc130_commercial_line SET origin_idpag_reference='700' WHERE enrollment_id=411");
    $snapshot['lines'][1]['origin_idpag_reference']='700';
    $service=new \Prisma\Sif\Service\Uc130BillingConsentService($key);
    $scope=['group_id'=>$grant['group_id'],'company_reference'=>$grant['company_reference'],
        'commercial_version'=>1,'enrollment_ids'=>[410,411]];
    $confirm=static function(array $scope,string $request)use($service,$sif,$commercial,$key,$billing,$payer):array {
        $described=$service->describeScope($commercial,$scope);
        $claims=$scope+['contract'=>'UC130-BILLING-CONSENT-GRANT-V1','actor'=>'test-130','terminal'=>'1',
            'expires_at'=>time()+120,'request_id'=>$request,'scope_hash'=>$described['scope_hash']];
        return $service->confirm($sif,$commercial,Uc130CourseCheckoutContext::signBillingConsentGrant($claims,$key),$billing,$payer);
    };
    $consent=$confirm($scope,'66666666-6666-4666-a666-666666666666');$snapshot['recipient']=$consent['recipient'];
    $hash=Uc130CourseCheckoutContext::hash($snapshot);
    $commercial->prepare('UPDATE uc130_payment_handoff SET snapshot_json=?,payload_hash=?')->execute([json_encode($snapshot),$hash]);
    $grant['consent_uuid']=$consent['consent_uuid'];$grant['payload_hash']=$hash;
    $grant['checkout_request_id']='77777777-7777-4777-a777-777777777777';$grant['requested_cents']=[410=>4001];
    $grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    $initial=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'];
    foreach([[0,410,'40.01'],[1,411,'65.03']] as [$index,$id,$amount]) {
        $invoice=settleOwner($sif,$initial[$index]['ds_order'],$amount);
        (new CourseLegacyPaymentSyncService())->sync($sif,$web,700,$id,$invoice['uuid_factura'],$invoice['num_visible'],$initial[$index]['ds_order']);
    }
    $scope['enrollment_ids']=[410];$consent=$confirm($scope,'88888888-8888-4888-a888-888888888888');
    $snapshot['enrollment_ids']=[410];$snapshot['lines']=[$snapshot['lines'][0]];$snapshot['total_cents']=7501;
    $snapshot['recipient']=$consent['recipient'];$hash=Uc130CourseCheckoutContext::hash($snapshot);
    $newHandoff='99999999-9999-4999-a999-999999999999';
    $commercial->prepare("INSERT INTO uc130_payment_handoff(handoff_id,group_id,commercial_version,recipient_reference,recipient_version,payload_hash,snapshot_json,state,created_by,request_id)VALUES(?,?,1,?,?,?,?,'QUEUED','test-130','SUBSET-REVIEW')")
        ->execute([$newHandoff,$scope['group_id'],$consent['recipient']['recipient_reference'],$consent['recipient']['recipient_version'],$hash,json_encode($snapshot)]);
    $grant['handoff_id']=$newHandoff;$grant['payload_hash']=$hash;$grant['consent_uuid']=$consent['consent_uuid'];
    $grant['enrollment_ids']=[410];$grant['checkout_request_id']='aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaab';
    $grant['requested_cents']=[410=>3500];$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    $last=$consumer->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    check($last['amount']==='35.00','Shared IDPAG later subset lost the remaining35.00');
    $invoice=settleOwner($sif,$last['ds_order'],'35.00');
    $projection=(new CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$invoice['uuid_factura'],$invoice['num_visible'],$last['ds_order']);
    check($projection['projected_payment']==='75.01','Shared IDPAG counted sibling funds as current payment');
    check($web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=411')->fetchColumn()==='65.03','Later subset changed sibling funds');
    check($sif->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn()==='140.04','Shared IDPAG receipts lost or duplicated cents');
};

$passed=0;$failed=0;
foreach($fractionTests as $name=>$test) {
    try {$test();++$passed;echo "PASS {$name}\n";}
    catch(Throwable $error) {++$failed;echo "FAIL {$name}: {$error->getMessage()}\n{$error->getTraceAsString()}\n";}
}
echo "UC130 fractional fiscal review: {$passed} PASS / {$failed} FAIL\n";
exit($failed?1:0);
