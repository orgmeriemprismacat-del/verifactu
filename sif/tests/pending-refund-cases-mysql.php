<?php
declare(strict_types=1);

// Run only on an isolated test schema after the candidate migration and #2182.
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Domain\UuidGenerator;
require dirname(__DIR__).'/src/autoload.php';
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='test'||!getenv('FAC044_TEST_DSN')) exit(77);
$db=new PDO(getenv('FAC044_TEST_DSN'),getenv('FAC044_TEST_USER'),getenv('FAC044_TEST_PASSWORD'),
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_test') exit(77);
function expect044(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected FAC044 result'); }
function reject044(callable $fn): void {
    try { $fn(); } catch (DomainException) { return; }
    throw new RuntimeException('Operation should have been rejected');
}
$db->beginTransaction();
try {
    $q=new PendingRefundCases($db);
    // Native specialist SQL contract: isolated test-schema rollback only.
    // These are synthetic approvals/snapshots to exercise the actual case
    // and lot INSERTs; never a deployed approval producer or runtime switch.
    $db->exec('SAVEPOINT specialist_fac044_fixture');
    $settings=['SIF_ENV'=>'development','SIF_PENDING_REFUNDS_DEV'=>'1','SIF_PENDING_REFUNDS_WRITE_DEV'=>'1',
        'SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV'=>'1'];
    $prior=[];foreach ($settings as $k=>$v) {$prior[$k]=getenv($k);putenv($k.'='.$v);}
    try {
        $actorNative='native-fixture-'.bin2hex(random_bytes(6));
        $binding=['actor'=>$actorNative,'owner'=>'USOC','enrollment_id'=>10001292,'edition_id'=>'2027:01:TEST',
            'event_uuid'=>'cae00101-1234-4234-8234-012345678901'];
        $one='cae00102-1234-4234-8234-012345678901';$two='cae00103-1234-4234-8234-012345678901';
        $inv1='cae00104-1234-4234-8234-012345678901';$inv2='cae00105-1234-4234-8234-012345678901';
        $pay1='cae00106-1234-4234-8234-012345678901';$pay2='cae00107-1234-4234-8234-012345678901';
        $view=['reference'=>'native fixture','student'=>'Fixture','dni'=>'FIXTURE','course'=>'TEST','course_code'=>'TEST',
            'cancellation_date'=>'2026-12-25','invoices'=>[],'charges'=>[]];
        $grant=[['actor_id'=>$actorNative,'manage'=>true,'decide'=>true]];
        $part=[
            'STUDENT'=>['lots'=>[$one=>1000],'invoice_ids'=>[$inv1],'display'=>$view,'grants'=>$grant],
            'ENTITY'=>['lots'=>[$two=>3500],'invoice_ids'=>[$inv2],'display'=>$view,'grants'=>$grant],
        ];
        $src=['ledger_cents'=>4500,'web_cents'=>4500,'protected_cents'=>0,'receipts_verified'=>true,'owner_verified'=>true,
            'eligible_lots'=>[$one=>1000,$two=>3500],'receipt_attributions_by_lot'=>[
                $one=>['uuid_payment'=>$pay1,'root_movement_uuid'=>$one,'root_enrollment_id'=>10001292,'remaining_cents'=>1000],
                $two=>['uuid_payment'=>$pay2,'root_movement_uuid'=>$two,'root_enrollment_id'=>10001292,'remaining_cents'=>3500],
            ]];
        $read=static fn()=>$src;
        $r=$q->reserveSpecialistCourseCancellation($binding,$part,'Fixture',$read);
        expect044($r['STUDENT']['case_id']!==$r['ENTITY']['case_id'] && $r['STUDENT']['cents']===1000 && $r['ENTITY']['cents']===3500);
        $held=$q->reservations(10001292);
        expect044($held===[$one=>1000,$two=>3500]);
        reject044(fn()=>$q->reserveSpecialistCourseCancellation($binding,$part,'Fixture',$read));
        $gift=array_replace($binding,['owner'=>'REGAL','enrollment_id'=>10001293]);
        $right=$q->reserveSpecialistCourseCancellation($gift,['REGAL'=>['lots'=>[],'invoice_ids'=>[],'display'=>$view,'grants'=>$grant]],
            'Fixture',static fn()=>throw new LogicException('No monetary reader expected'));
        expect044($right['REGAL']['kind']==='ENTITLEMENT_REVIEW' && $right['REGAL']['cents']===0 && $q->reservations(10001293)===[]);
        reject044(fn()=>$q->reserveSpecialistCourseCancellation($gift,['REGAL'=>['lots'=>[],'invoice_ids'=>[],'display'=>$view,'grants'=>$grant]],
            'Fixture',static fn()=>throw new LogicException('No monetary reader expected')));
        $page=$q->page($actorNative,'',true);
        expect044(count($page['cases'])===3 && array_sum(array_column($page['cases'],'reserved_cents'))===4500);
        expect044(in_array('ENTITLEMENT_REVIEW',array_column($page['cases'],'state'),true));
    } finally {
        foreach ($prior as $k=>$v) putenv($v===false?$k:$k.'='.$v);
        $db->exec('ROLLBACK TO SAVEPOINT specialist_fac044_fixture');
    }
    // SQL mechanics of historical decisions only. Explicit synthetic guard
    // through private reflection, within the isolated rollback fixture;
    // this is NOT the server's independent protection path or authorization.
    // Every fresh public retain/split without proof must first reject.
    $fixtureTransition=static function(string $actor,string $name,string $id,int $version,
        string $action,string $reason,array $selected=[]) use($q):void {
        $method=new ReflectionMethod(PendingRefundCases::class,'transitionInternal');
        $method->invoke($q,$actor,$name,$id,$version,$action,$reason,$selected,
            static function(array $scope,array $before,array $after):void {
                expect044($scope['before']===$before && $scope['after']===$after
                    && array_sum($after)<array_sum($before));
            });
    };
    $id='cae00001-1234-4234-8234-012345678901';
    $lot='cae00002-1234-4234-8234-012345678901';
    $actor='fixture-'.bin2hex(random_bytes(6));
    $display=['reference'=>'TEST','student'=>'Fixture','dni'=>'TEST','course'=>'Curs','course_code'=>'TEST',
        'origin'=>'Baixa','invoices'=>[],'charges'=>[]];
    $create=fn(string $key)=>$q->reserve($id,$key,$actor,'Fixture',$display,
        [$lot=>['enrollment_id'=>10001234,'cents'=>10000]],
        [['actor_id'=>$actor,'manage'=>true,'decide'=>true]],true,
        fn()=>['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,'receipts_verified'=>true,
            'owner_verified'=>true,'eligible_lots'=>[$lot=>10000]]);
    // No-case decisions must be independently fenced even when no refund
    // case or reservation exists. All synthetic journal rows are rolled back.
    $db->exec('SAVEPOINT no_case_fixture');
    $keep=fn()=>$q->reserveCancellation('fixture-event',10001234,'KEEP',10000,0,$id,$actor,'Fixture',
        $display,[],[],static fn()=>throw new LogicException('No monetary reader expected'));
    $unpaid=fn()=>$q->reserveCancellation('fixture-event',10001234,'NO_PAYMENT',0,0,$id,$actor,'Fixture',
        $display,[],[],static fn()=>throw new LogicException('No monetary reader expected'));
    // Invoke the DEV-only producer contract against the isolated sif_test
    // transaction; never change connection, configuration or feature gates.
    $edition='fixture-cancelled-edition';
    $massDisplay=['origin'=>'Anul·lació de curs','cancelled_edition'=>$edition,
        'cancellation_date'=>'2026-12-17','fiscal_status'=>'NOT_REQUIRED','reason'=>'Fixture']+$display;
    $massNoCase=static function() use($q,$edition,$actor,$id,$massDisplay): ?string {
        $env=getenv('SIF_ENV');
        putenv('SIF_ENV=development');
        try {
            return $q->reserveCourseCancellation(10001234,$edition,$actor,'Fixture',
                static fn()=>['approved'=>true,'enrollment_id'=>10001234,'edition'=>$edition,
                    'display'=>$massDisplay,'lots'=>[],'grants'=>[],'released_cents'=>0,
                    'case_id'=>$id,'cancellation_date'=>'2026-12-17','fiscal_status'=>'NOT_REQUIRED'],
                static fn()=>throw new LogicException('No monetary reader expected'));
        } finally {
            putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
        }
    };
    expect044($keep()===null && $unpaid()===null && $massNoCase()===null);
    $plan=TransitionalEnrollmentPaymentProjection::plan('REFUND',[
        ['movement_uuid'=>'cae00005-1234-4234-8234-012345678901','origin'=>10001234,'destination'=>null,'cents'=>100],
    ],[10001234=>['idpag'=>10001235,'before_cents'=>10000]],str_repeat('b',64));
    $audit=new SifAuditEventRepository();
    $envelope=['request_id'=>(new UuidGenerator())->generate(),'correlation_id'=>$plan['operation'],
        'resource_type'=>'TRANSITIONAL_FUND_PROJECTION','resource_id'=>'10001234',
        'source_environment'=>'TEST','source_channel'=>'CLI','actor_type'=>'SYSTEM',
        'before_hash'=>null,'after_hash'=>$plan['sha256'],'changeset'=>$plan];
    $prepare=$audit->append($db,$envelope+['action'=>'FUND_PROJECTION_PREPARED','result'=>'PENDING']);
    reject044($keep);
    reject044($unpaid);
    reject044($massNoCase);
    $audit->append($db,$envelope+['action'=>'FUND_PROJECTION_ACK','result'=>'APPLIED','causation_id'=>$prepare]);
    expect044($keep()===null && $unpaid()===null && $massNoCase()===null);
    // An earlier decision cannot be silently replaced with a no-case decision,
    // even after its reserve was released and no money remains held.
    expect044($create('BAIXA:10001234:fixture-event')===$id);
    reject044($keep);
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'retain','test'));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'retain','Acord acreditat: fixture · Justificació: test'));
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $fixtureTransition($actor,'Fixture',$id,1,'retain','Acord acreditat: fixture · Justificació: test');
    expect044($q->reservations(10001234)===[]);
    $stmt=$db->prepare('SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event WHERE case_id=? AND version=2');
    $stmt->execute([$id]);
    $retentionEvent=$stmt->fetch(PDO::FETCH_ASSOC);
    $retentionScope=PendingRefundCases::decodeRetentionEvent($id,$retentionEvent);
    expect044($retentionScope['before']===[$lot=>10000]
        && $retentionScope['after']===[$lot=>0] && $retentionScope['retained_cents']===10000);
    $q->transition($actor,'Fixture',$id,1,'retain','Acord acreditat: fixture · Justificació: test'); // exact replay
    reject044($keep);
    reject044($unpaid);
    $db->exec('ROLLBACK TO SAVEPOINT no_case_fixture');
    // Cancel only the unpaid authorization; retain the exact reservation and audit.
    $db->exec('SAVEPOINT cancel_return_fixture');
    expect044($create('BAIXA:10001234:fixture-event')===$id);
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'cancel_return','fixture'));
    $q->transition($actor,'Fixture',$id,1,'authorize_partial','fixture',[3500]);
    $q->transition($actor,'Fixture',$id,2,'start','');
    reject044(fn()=>$q->transition($actor,'Fixture',$id,3,'cancel_return',''));
    reject044(fn()=>$q->transition($actor.'-other','Other',$id,3,'cancel_return','fixture'));
    $q->transition($actor,'Fixture',$id,3,'cancel_return','fixture');
    $q->transition($actor,'Fixture',$id,3,'cancel_return','fixture'); // exact replay
    reject044(fn()=>$q->transition($actor,'Fixture',$id,3,'cancel_return','different reason'));
    $cancelled=$q->inbox($actor)[0];
    expect044($cancelled['state']==='DECISION_REQUIRED' && $cancelled['authorized_cents']===0
        && $cancelled['confirmed_cents']===0 && $cancelled['reserved_cents']===10000
        && $cancelled['version']===4 && $q->reservations(10001234)===[$lot=>10000]);
    expect044(PendingRefundCases::authorizedCaps($db,$cancelled,[10001234=>[$lot=>10000]])===[10001234=>[$lot=>0]]);
    $q->transition($actor,'Fixture',$id,4,'authorize','fixture reauthorization');
    expect044($q->inbox($actor)[0]['authorized_cents']===10000 && $q->reservations(10001234)===[$lot=>10000]);
    $db->exec('ROLLBACK TO SAVEPOINT cancel_return_fixture');
    $db->exec('RELEASE SAVEPOINT cancel_return_fixture');
    // Synthetic durable link only: verify discovery/replay and lower-level
    // bypass denial against actual MySQL, without claiming a real snapshot.
    $db->exec('SAVEPOINT alias_replay_fixture');
    expect044($create('BAIXA:10001234:fixture-event')===$id);
    $linkKey='ANUL_CURS:'.hash('sha256',json_encode([$edition,10001234],JSON_THROW_ON_ERROR));
    $linkParts=[$lot=>['enrollment_id'=>10001234,'cents'=>10000]];
    $linkGrants=[['actor_id'=>$actor,'manage'=>true,'decide'=>true]];
    $linkEvent='cae00004-1234-4234-8234-012345678901';
    $linkManifest=['approved'=>true,'enrollment_id'=>10001234,'edition'=>$edition,
        'display'=>$massDisplay,'lots'=>$linkParts,'grants'=>$linkGrants,'released_cents'=>10000,
        'case_id'=>$id,'cancellation_date'=>'2026-12-17','fiscal_status'=>'NOT_REQUIRED',
        'cancellation_event'=>$linkEvent,'reuse'=>['case_id'=>$id,'version'=>1,'baixa_event'=>'fixture-event']];
    $linkProof=['schema'=>'FAC044_CANCELLATION_LINK_V1','origin'=>hash('sha256',$linkKey),
        'proof'=>hash('sha256',json_encode([$id,1,'fixture-event',$linkEvent,$actor,10000,
            $linkParts,$linkGrants,$massDisplay],JSON_THROW_ON_ERROR))];
    $db->prepare('UPDATE pending_refund_case SET version=2 WHERE case_id=?')->execute([$id]);
    $db->prepare("INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
        VALUES(?,2,?,'Fixture','note','Synthetic alias',?)")->execute([$id,$actor,json_encode($linkProof,JSON_THROW_ON_ERROR)]);
    $aliasReplay=static function(array $manifest) use($q,$edition,$actor):?string {
        $env=getenv('SIF_ENV');putenv('SIF_ENV=development');
        try {
            return $q->reserveCourseCancellation(10001234,$edition,$actor,'Fixture',
                static fn()=>$manifest,static fn()=>throw new LogicException('Replay must not reread money'));
        } finally { putenv($env===false?'SIF_ENV':'SIF_ENV='.$env); }
    };
    expect044($aliasReplay($linkManifest)===$id);
    expect044($q->reservations(10001234)===[$lot=>10000]);
    reject044(fn()=>$aliasReplay(array_replace($linkManifest,['cancellation_event'=>'cae00005-1234-4234-8234-012345678901'])));
    $withoutReuse=$linkManifest;unset($withoutReuse['reuse']);
    reject044(fn()=>$aliasReplay($withoutReuse));
    reject044($massNoCase);
    // Closed original case: identical link replay succeeds, fresh alias or
    // lower-level reservation remains forbidden even with zero active hold.
    $fixtureTransition($actor,'Fixture',$id,2,'retain','Acord acreditat: fixture · Justificació: test');
    expect044($q->reservations(10001234)===[]);
    expect044($aliasReplay($linkManifest)===$id);
    reject044($massNoCase);
    reject044(fn()=>$q->reserve('cae00006-1234-4234-8234-012345678901',$linkKey,$actor,'Fixture',
        $massDisplay,$linkParts,$linkGrants,true,static fn()=>throw new LogicException('Alias must block before snapshot')));
    $db->exec('ROLLBACK TO SAVEPOINT alias_replay_fixture');
    $db->exec('RELEASE SAVEPOINT alias_replay_fixture');
    // The same mass cancellation identity cannot disappear, even after
    // an agreed retention has reduced all own lot rows to zero.
    $massKey='ANUL_CURS:'.hash('sha256',json_encode([$edition,10001234],JSON_THROW_ON_ERROR));
    expect044($q->reserve($id,$massKey,$actor,'Fixture',$massDisplay,
        [$lot=>['enrollment_id'=>10001234,'cents'=>10000]],
        [['actor_id'=>$actor,'manage'=>true,'decide'=>true]],true,
        fn()=>['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,
            'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$lot=>10000]])===$id);
    reject044($massNoCase);
    // Option handoff uses exactly the same case/version and original lots.
    // No destination, transfer, discount calculation or new funds is created.
    $db->exec('SAVEPOINT change_option_fixture');
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'change_pending',''));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'change_pending','',[],'25'));
    reject044(fn()=>$q->transition($actor.'-other','Other',$id,1,'change_pending','',[],25));
    $q->transition($actor,'Fixture',$id,1,'change_pending','',[],25);
    $q->transition($actor,'Fixture',$id,1,'change_pending','',[],25);
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'change_pending','',[],0));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,2,'authorize','test'));
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $readChange=static function(int $version) use($q,$edition,$linkEvent,$actor):array {
        $env=getenv('SIF_ENV');putenv('SIF_ENV=development');
        try {return $q->lockedCourseCancellation($edition,10001234,$linkEvent,$version,$actor);}
        finally {putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);}
    };
    expect044($readChange(2)['change_discount_percent']===25);
    $q->transition($actor,'Fixture',$id,2,'change_pending','',[],0);
    reject044(fn()=>$readChange(2));
    $current=$readChange(3);
    expect044($current['change_discount_percent']===0 && $current['own']===[$lot=>10000]
        && $current['case']['authorized_cents']===0 && $current['case']['confirmed_cents']===0);
    $q->transition($actor,'Fixture',$id,3,'note','Current agreement');
    expect044($readChange(4)['change_discount_percent']===0 && $q->reservations(10001234)===[$lot=>10000]);
    $db->exec('ROLLBACK TO SAVEPOINT change_option_fixture');
    $db->exec('RELEASE SAVEPOINT change_option_fixture');
    $fixtureTransition($actor,'Fixture',$id,1,'retain','Acord acreditat: fixture · Justificació: test');
    expect044($q->reservations(10001234)===[]);
    reject044($massNoCase);
    $db->exec('ROLLBACK TO SAVEPOINT no_case_fixture');
    $db->exec('RELEASE SAVEPOINT no_case_fixture');
    expect044($create('source')===$id && $create('source')===$id);
    // A different origin's reservation cannot be ignored either.
    reject044($keep);
    reject044($unpaid);
    reject044($massNoCase);
    reject044(fn()=>$create('overspend'));
    expect044($q->inbox($actor.'-other')===[]);
    reject044(fn()=>$q->transition($actor.'-other','Other',$id,1,'retain','test'));
    expect044($q->page($actor,$id)['cases']===[]);
    // Real shared journal decoder/fence, synthetic accounting fixture only.
    // Use a savepoint so this fabricated projection is never committed.
    $db->exec('SAVEPOINT projection_fence_fixture');
    $plan=TransitionalEnrollmentPaymentProjection::plan('REFUND',[
        ['movement_uuid'=>'cae00003-1234-4234-8234-012345678901','origin'=>10001234,'destination'=>null,'cents'=>100],
    ],[10001234=>['idpag'=>10001235,'before_cents'=>10000]],str_repeat('a',64));
    $audit=new SifAuditEventRepository();
    $envelope=['request_id'=>(new UuidGenerator())->generate(),'correlation_id'=>$plan['operation'],
        'resource_type'=>'TRANSITIONAL_FUND_PROJECTION','resource_id'=>'10001234',
        'source_environment'=>'TEST','source_channel'=>'CLI','actor_type'=>'SYSTEM',
        'before_hash'=>null,'after_hash'=>$plan['sha256'],'changeset'=>$plan];
    $prepare=$audit->append($db,$envelope+['action'=>'FUND_PROJECTION_PREPARED','result'=>'PENDING']);
    expect044($create('source')===$id); // committed-identity replay needs no new disposition
    // This reservation would otherwise fit: another 1,000 cents with
    // 2,000 unreserved. A duplicate case ID/insufficient funds must not
    // be the reason this attempt fails.
    $newId='cae00004-1234-4234-8234-012345678901';
    $new=fn()=>$q->reserve($newId,'new-with-pending-projection',$actor,'Fixture',$display,
        [$lot=>['enrollment_id'=>10001234,'cents'=>1000]],
        [['actor_id'=>$actor,'manage'=>true,'decide'=>true]],true,
        fn()=>['ledger_cents'=>12000,'web_cents'=>12000,'protected_cents'=>0,'receipts_verified'=>true,
            'owner_verified'=>true,'eligible_lots'=>[$lot=>12000]]);
    reject044($new);
    foreach (['retain','authorize','split'] as $action) {
        reject044(fn()=>$q->transition($actor,'Fixture',$id,1,$action,'Acord acreditat: fixture · Justificació: test',$action==='split'?[3500]:[]));
    }
    expect044($q->reservations(10001234)[$lot]===10000);
    $q->transition($actor,'Fixture',$id,1,'note','projection pending');
    expect044($q->inbox($actor)[0]['state']==='DECISION_REQUIRED');
    $audit->append($db,$envelope+['action'=>'FUND_PROJECTION_ACK','result'=>'APPLIED','causation_id'=>$prepare]);
    $fixtureTransition($actor,'Fixture',$id,2,'split','Acord acreditat: fixture · Justificació: test',[3500]);
    expect044($q->reservations(10001234)[$lot]===3500);
    expect044($new()===$newId);
    expect044($q->reservations(10001234)[$lot]===4500);
    $db->exec('ROLLBACK TO SAVEPOINT projection_fence_fixture');
    $db->exec('RELEASE SAVEPOINT projection_fence_fixture');
    expect044($q->reservations(10001234)[$lot]===10000);
    // Two cases sharing a CHARGE lot: changing one must preserve the other.
    // The first lot remains unchanged in a partial split (MySQL changed rows
    // semantics); the second is reduced. Replay must not reduce again.
    $db->exec('SAVEPOINT own_lot_fixture');
    $otherId='cae00006-1234-4234-8234-012345678901';
    $otherLot='cae00007-1234-4234-8234-012345678901';
    $other=$q->reserve($otherId,'own-lot-resolution-fixture',$actor,'Fixture',$display,
        [$lot=>['enrollment_id'=>10001234,'cents'=>1000],
            $otherLot=>['enrollment_id'=>10001234,'cents'=>2000]],
        [['actor_id'=>$actor,'manage'=>true,'decide'=>true]],true,
        fn()=>['ledger_cents'=>14000,'web_cents'=>14000,'protected_cents'=>0,
            'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$lot=>12000,$otherLot=>2000]]);
    expect044($other===$otherId);
    $readOwn=static function(string $case) use($db): array {
        $stmt=$db->prepare('SELECT lot_uuid,reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid');
        $stmt->execute([$case]);
        return array_map('intval',$stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    };
    expect044($readOwn($id)===[$lot=>10000]);
    $db->exec('SAVEPOINT own_lot_split');
    $fixtureTransition($actor,'Fixture',$otherId,1,'split','Acord acreditat: fixture · Justificació: test',[1000,500]);
    $fixtureTransition($actor,'Fixture',$otherId,1,'split','Acord acreditat: fixture · Justificació: test',[1000,500]);
    expect044($readOwn($otherId)===[$lot=>1000,$otherLot=>500]);
    expect044($readOwn($id)===[$lot=>10000]);
    expect044($q->reservations(10001234)===[$lot=>11000,$otherLot=>500]);
    $db->exec('ROLLBACK TO SAVEPOINT own_lot_split');
    $db->exec('RELEASE SAVEPOINT own_lot_split');
    $fixtureTransition($actor,'Fixture',$otherId,1,'retain','Acord acreditat: fixture · Justificació: test');
    $fixtureTransition($actor,'Fixture',$otherId,1,'retain','Acord acreditat: fixture · Justificació: test');
    expect044($readOwn($otherId)===[$lot=>0,$otherLot=>0]);
    expect044($readOwn($id)===[$lot=>10000]);
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $db->exec('ROLLBACK TO SAVEPOINT own_lot_fixture');
    $db->exec('RELEASE SAVEPOINT own_lot_fixture');
    expect044($q->reservations(10001234)===[$lot=>10000]);
    // Real MySQL selector/ACL only, with deliberately synthetic journal
    // snapshots: no UC028 proof, monetary settlement or projection is asserted.
    $db->exec('SAVEPOINT unlinked_discovery_fixture');
    $reg=str_repeat('a',64);
    $secondReg=str_repeat('c',64);
    $appendRegistration=static function(string $registration,string $state,string $caseId)
        use($audit,$db):void {
        $audit->append($db,[
            'request_id'=>(new UuidGenerator())->generate(),'correlation_id'=>$registration,
            'resource_type'=>'REFUND_REGISTRATION_CASE','resource_id'=>$registration,
            'source_environment'=>'TEST','source_channel'=>'CLI','actor_type'=>'SYSTEM',
            'before_hash'=>null,'after_hash'=>null,'action'=>'REFUND_REGISTRATION_FIXTURE',
            'result'=>'SUCCEEDED','changeset'=>['case'=>['state'=>$state,
                'input'=>['decision_ref'=>'FAC044:'.$caseId]]],
        ]);
    };
    expect044($q->unlinkedRegistrationCandidates($id,$actor)===[]);
    reject044(fn()=>$q->unlinkedRegistrationCandidates($id,$actor.'-other'));
    $appendRegistration($reg,'PREVIEWED',$id);
    $appendRegistration($secondReg,'COMPLETED',$otherId);
    expect044($q->unlinkedRegistrationCandidates($id,$actor)===[]);
    $appendRegistration($reg,'COMPLETED',$id);
    $appendRegistration($reg,'COMPLETED',$id);
    expect044($q->unlinkedRegistrationCandidates($id,$actor)===[$reg]);
    $appendRegistration($secondReg,'COMPLETED',$id);
    $found=$q->unlinkedRegistrationCandidates($id,$actor);sort($found,SORT_STRING);
    expect044($found===[$reg,$secondReg]);
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $db->exec('ROLLBACK TO SAVEPOINT unlinked_discovery_fixture');
    $db->exec('RELEASE SAVEPOINT unlinked_discovery_fixture');
    expect044($q->unlinkedRegistrationCandidates($id,$actor)===[]);
    // V5.3 decision: no release, no new payment, exact authorization caps.
    $db->exec('SAVEPOINT before_pending_partial');
    reject044(fn()=>$q->transition($actor.'-other','Fixture',$id,1,'authorize_partial','test',[3500]));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[10000]));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[0]));
    $q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[3500]);
    $q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[3500]); // exact committed replay
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[3501]));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,2,'authorize','test'));
    $mixed=$q->inbox($actor)[0];
    expect044($mixed['state']==='AUTHORIZED' && $mixed['authorized_cents']===3500
        && $mixed['reserved_cents']===10000 && $mixed['confirmed_cents']===0
        && count($mixed['history'])===2 && $mixed['history'][0]['action']==='authorize_partial');
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $snapshotFull=fn()=>['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,
        'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$lot=>10000]];
    $view=$q->lockedAvailability(10001234,$snapshotFull);
    expect044($view['available_cents']===0);
    reject044(fn()=>$q->assertAvailableDebit(10001234,[$lot=>1],$snapshotFull));
    $cap=\Prisma\Sif\Service\RefundRegistrationPendingReservation::lock($db,'FAC044:'.$id,$actor,
        ['amount'=>'35.00','parts'=>[['source_enrollment_id'=>10001234]]]);
    expect044($cap['caps']===[10001234=>[$lot=>3500]]);
    $q->transition($actor,'Fixture',$id,2,'incident','test');
    $q->transition($actor,'Fixture',$id,3,'resolve','test');
    $stmt->execute([$id]);
    expect044((int)$stmt->fetchColumn()===6);
    expect044($q->inbox($actor)[0]['state']==='IN_PROGRESS' && $q->reservations(10001234)===[$lot=>10000]);
    // Synthetic partial already returned, no real payment or WEB write.
    // The existing fixture-only guard stands in for independent protection.
    // Test actual settlement history, fence and residual CAS with MySQL.
    $db->exec('ROLLBACK TO SAVEPOINT before_pending_partial');
    $q->transition($actor,'Fixture',$id,1,'authorize_partial','test',[3500]);
    $registration=str_repeat('d',64);
    $payment='cae00008-1234-4234-8234-012345678901';
    $db->prepare("UPDATE pending_refund_case SET state='DECISION_REQUIRED',confirmed_cents=3500,reserved_cents=6500,version=3 WHERE case_id=?")->execute([$id]);
    $db->prepare('UPDATE pending_refund_lot SET reserved_cents=6500 WHERE case_id=?')->execute([$id]);
    $db->prepare("INSERT INTO pending_refund_event(case_id,version,action_name,actor_id,actor_name,reason)
        VALUES(?,3,'PARTIAL',?,'Fixture','Synthetic return')")->execute([$id,$actor]);
    $db->prepare('INSERT INTO pending_refund_settlement(case_id,version,registration_id,uuid_payment,cents)
        VALUES(?,3,?,?,3500)')->execute([$id,$registration,$payment]);
    $regCase=['case_id'=>$registration,'state'=>'COMPLETED','input'=>['decision_ref'=>'FAC044:'.$id],
        'reservation_proof'=>['case_id'=>$id,'version'=>2],'result'=>['uuid_payment'=>$payment],'evidence'=>['amount'=>'35.00']];
    (new \Prisma\Sif\Service\RefundRegistrationJournal())->append($db,$regCase,'COMPLETED',[
        'request_id'=>(new UuidGenerator())->generate(),'source_environment'=>'TEST','source_channel'=>'CLI','actor_type'=>'SYSTEM',
        'before_hash'=>null,'after_hash'=>null]);
    $residualPlan=TransitionalEnrollmentPaymentProjection::plan('REFUND',
        [['movement_uuid'=>'cae00009-1234-4234-8234-012345678901','origin'=>10001234,'destination'=>null,'cents'=>3500]],
        [10001234=>['idpag'=>10001235,'before_cents'=>10000]],$registration);
    $residualEnvelope=array_replace($envelope,['correlation_id'=>$residualPlan['operation'],'after_hash'=>$residualPlan['sha256'],'changeset'=>$residualPlan]);
    $reason='Acord acreditat: fixture · Justificació: conservar romanent';
    reject044(fn()=>$fixtureTransition($actor,'Fixture',$id,3,'retain',$reason)); // no PREPARE
    expect044($q->reservations(10001234)===[$lot=>6500]);
    $residualPrepare=$audit->append($db,$residualEnvelope+['action'=>'FUND_PROJECTION_PREPARED','result'=>'PENDING']);
    reject044(fn()=>$fixtureTransition($actor,'Fixture',$id,3,'retain',$reason)); // no ACK
    $audit->append($db,$residualEnvelope+['action'=>'FUND_PROJECTION_ACK','result'=>'APPLIED','causation_id'=>$residualPrepare]);
    reject044(fn()=>$q->transition($actor,'Fixture',$id,3,'retain',$reason)); // no real protection
    expect044($q->reservations(10001234)===[$lot=>6500]);
    $fixtureTransition($actor,'Fixture',$id,3,'retain',$reason);
    $final=$q->inbox($actor)[0];
    expect044($final['state']==='COMPLETED' && $final['confirmed_cents']===3500
        && $final['authorized_cents']===3500 && $final['reserved_cents']===0 && $final['projection_status']==='ACKNOWLEDGED'
        && $q->reservations(10001234)===[]);
    $q->transition($actor,'Fixture',$id,3,'retain',$reason); // exact replay only
    reject044(fn()=>$q->transition($actor,'Fixture',$id,4,'authorize','test'));
    $db->exec('ROLLBACK TO SAVEPOINT before_pending_partial');
    $db->exec('RELEASE SAVEPOINT before_pending_partial');
    $db->exec('SAVEPOINT before_split');
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'split','test',[3500]));
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'split','Acord acreditat: fixture · Justificació: test',[3500]));
    expect044($q->reservations(10001234)===[$lot=>10000]);
    $fixtureTransition($actor,'Fixture',$id,1,'split','Acord acreditat: fixture · Justificació: test',[3500]);
    $stmt=$db->prepare('SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event WHERE case_id=? AND version=2');
    $stmt->execute([$id]);
    $splitEvent=$stmt->fetch(PDO::FETCH_ASSOC);
    $splitEvidence=json_decode((string)$splitEvent['allocation_json'],true,16,JSON_THROW_ON_ERROR);
    $splitScope=PendingRefundCases::decodeRetentionEvent($id,$splitEvent);
    expect044($splitEvidence['schema']==='FAC044_SPLIT_V2'
        && $splitEvidence['retained_cents']===6500
        && $splitScope['before']===[$lot=>10000] && $splitScope['after']===[$lot=>3500]
        && $splitScope['retained_cents']===6500
        && PendingRefundCases::splitReplaySelection($splitEvidence)===[3500]);
    $q->transition($actor,'Fixture',$id,1,'split','Acord acreditat: fixture · Justificació: test',[3500]); // exact committed replay
    reject044(fn()=>$q->transition($actor,'Fixture',$id,1,'split','Acord acreditat: fixture · Justificació: test',[3501]));
    expect044($q->reservations(10001234)[$lot]===3500);
    $snapshot=fn()=>['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>1000,
        'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$lot=>7000,'second'=>3000]];
    $view=$q->lockedAvailability(10001234,$snapshot);
    expect044($view['available_cents']===5500 && $view['available_by_lot'][$lot]===3500);
    $q->assertAvailableDebit(10001234,[$lot=>3500,'second'=>2000],$snapshot);
    reject044(fn()=>$q->assertAvailableDebit(10001234,[$lot=>3501],$snapshot));
    reject044(fn()=>$q->assertAvailableDebit(10001234,[$lot=>3500,'second'=>2001],$snapshot));
    $stale=fn()=>['eligible_lots'=>[$lot=>3499,'second'=>6501]]+$snapshot();
    reject044(fn()=>$q->assertAvailableDebit(10001234,['second'=>100],$stale));
    $q->transition($actor,'Fixture',$id,2,'note','nota');
    expect044($q->inbox($actor)[0]['authorized_cents']===3500);
    $db->exec('ROLLBACK TO SAVEPOINT before_split');
    $q->transition($actor,'Fixture',$id,1,'authorize','test');
    $q->transition($actor,'Fixture',$id,2,'incident','test');
    $q->transition($actor,'Fixture',$id,2,'incident','test');
    reject044(fn()=>$q->transition($actor,'Fixture',$id,2,'start',''));
    expect044(count($q->inbox($actor)[0]['history'])===3);
    expect044($q->reservations(10001234)[$lot]===10000);
    $stmt=$db->prepare('SELECT COUNT(*) FROM notification_outbox WHERE CORRELATION_ID=?');
    $stmt->execute([$id]);
    expect044((int)$stmt->fetchColumn()===5);
    $q->transition($actor,'Fixture',$id,3,'resolve','test');
    expect044($q->inbox($actor)[0]['state']==='IN_PROGRESS');
    // Persistence and exact replay of the new receiver with synthetic source
    // proof, NOT a test of the actual #2179 provider or an external CHARGE.
    $db->exec('SAVEPOINT direct_request_fixture');
    $directId='cae00031-1234-4234-8234-012345678901';
    $directPayment='cae00032-1234-4234-8234-012345678901';
    $directLot='cae00033-1234-4234-8234-012345678901';
    $directDisplay=['origin'=>'Excés','reason'=>'Fixture direct request']+$display;
    $directProof=['schema'=>'FAC044_DIRECT_REQUEST_V1','request_id'=>'cae00034-1234-4234-8234-012345678901',
        'case_id'=>$directId,'kind'=>'EXCESS','intent'=>'RETURN_REQUESTED','uuid_payment'=>$directPayment];
    $directKey='DIRECT_REFUND:10001236:'.$directPayment;
    $directParts=[$directLot=>['enrollment_id'=>10001236,'cents'=>3500]];
    $directGrants=[['actor_id'=>$actor,'manage'=>true,'decide'=>true]];
    $directSnapshot=fn()=>['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,
        'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>[$directLot=>10000]];
    $method=new ReflectionMethod(PendingRefundCases::class,'reserveInternal');
    $createDirect=fn(array $proof,array $grants,callable $read)=>$method->invoke($q,
        $directId,$directKey,$actor,'Fixture',$directDisplay,$directParts,$grants,true,$read,null,$proof);
    // Generic producers cannot occupy the reserved direct origin namespace.
    reject044(fn()=>$q->reserve($directId,$directKey,$actor,'Fixture',$directDisplay,
        $directParts,$directGrants,true,$directSnapshot));
    expect044($createDirect($directProof,$directGrants,$directSnapshot)===$directId);
    expect044($q->reservations(10001236)===[$directLot=>3500]);
    $never=static fn()=>throw new LogicException('Exact replay does not re-reserve');
    expect044($createDirect($directProof,$directGrants,$never)===$directId);
    reject044(fn()=>$createDirect(['request_id'=>'cae00035-1234-4234-8234-012345678901']+$directProof,$directGrants,$never));
    reject044(fn()=>$createDirect($directProof,[['actor_id'=>$actor,'manage'=>true,'decide'=>false]],$never));
    $stmt=$db->prepare('SELECT allocation_json,reason FROM pending_refund_event WHERE case_id=? AND version=1');
    $stmt->execute([$directId]);
    $record=$stmt->fetch(PDO::FETCH_ASSOC);
    expect044(json_decode($record['allocation_json'],true,16,JSON_THROW_ON_ERROR)===$directProof
        && $record['reason']===$directDisplay['reason']);
    $fixtureTransition($actor,'Fixture',$directId,1,'retain','Acord acreditat: fixture · Justificació: test');
    expect044($q->reservations(10001236)===[]);
    expect044($createDirect($directProof,$directGrants,$never)===$directId);
    reject044(fn()=>$createDirect(['request_id'=>'cae00035-1234-4234-8234-012345678901']+$directProof,$directGrants,$never));
    $stmt=$db->prepare('UPDATE pending_refund_access SET can_manage=0 WHERE case_id=? AND actor_id=?');
    $stmt->execute([$directId,$actor]);
    reject044(fn()=>$createDirect($directProof,$directGrants,$never));
    $db->exec('ROLLBACK TO SAVEPOINT direct_request_fixture');
    $db->exec('RELEASE SAVEPOINT direct_request_fixture');
    echo "PASS FAC044 MySQL\n";
} finally { $db->rollBack(); }
