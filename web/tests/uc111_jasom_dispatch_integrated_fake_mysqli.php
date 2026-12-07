<?php

declare(strict_types=1);

require __DIR__.'/support/Uc111JasomDispatchFixtures.php';
$passed=0;
function yes(bool $x,string $msg):void {global $passed;if(!$x)throw new RuntimeException('FAILED '.$msg);++$passed;}
function denied(callable $fn,string $msg):void {global $passed;try{$fn();}catch(Throwable $e){++$passed;return;}throw new RuntimeException('Unexpected acceptance '.$msg);}
foreach (['changeIntentAtAck','ackCommittedThenError'] as $race) {
    resetRun();$db=new mysqli();$db->$race=true;
    $source=new TrustedContextFake();$client=new StageClientFake();
    $sut=new Uc111JasomStageDispatchCoordinator($source,$client);
    denied(static fn()=>$sut->dispatch($db,77),'late ACK race '.$race);
    yes($db->state===($race==='changeIntentAtAck'?'REVIEW_REQUIRED':'ACKNOWLEDGED'),
        'changed intent cannot ACK and committed ACK cannot be downgraded');
    denied(static fn()=>$sut->dispatch($db,77),'no redispatch after uncertain ACK');
    yes($client->calls===1&&$db->attempts===1,'exactly one POST despite ACK race');
}

// The public BatchProcessor has a DEV/TEST guard, but a direct caller can
// instantiate this coordinator. Both entrypoints must reject non-test env
// before source/authority/claim, never send a signed PAY request.
foreach (['production','preproduction','local','', 'TEST'] as $environment) {
    resetRun();putenv('SIF_ENV='.$environment);
    $db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
    $sut=new Uc111JasomStageDispatchCoordinator($source,$client);
    try {
        $sut->dispatch($db,77);
        throw new RuntimeException('unexpected direct dispatch accepted');
    } catch (RuntimeException $denial) {
        yes($denial->getMessage()==='UC111_STAGE_DISPATCH_DISABLED'
            && $denial->getCode()===503,'invalid environment rejects direct dispatch');
    }
    yes($db->sql===[] && $source->calls===0 && $client->calls===0,
        'invalid environment never queries WEB or contacts PAY');
}
// An unset environment must reject direct calls even if both flags are enabled.
resetRun();putenv('SIF_ENV');
$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'missing environment');
yes($db->sql===[] && $source->calls===0 && $client->calls===0,
    'unset environment never reads WEB or contacts PAY');
// Explicit DEV is allowed, using the same guarded fake and no real transport.
resetRun();putenv('SIF_ENV=development');
$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
yes($sut->dispatch($db,77)===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],
    'development direct dispatch remains available only with both flags');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
$result=$sut->dispatch($db,77);
yes($result===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],'happy ACK');
yes($db->state==='ACKNOWLEDGED'&&$db->token===null,'DB terminal');
yes($source->calls===3&&$client->calls===1,'three authority reads, one PAY call');
yes(Uc111JasomStageSessionGuard::$checks===4,'four clean-session checks before read, claim, PAY and ACK');
yes(Uc111JasomEnrollmentFacts::$reads===3,'three academic witnesses before and after PAY');
yes(count($db->sql)===7,'five source reads two CAS updates');
yes(count(array_filter($db->sql,static fn($s)=>str_contains($s,'SELECT o.SOURCE_KIND')))===5,'source reads');
yes(array_reduce($db->statements,static fn($a,$st)=>$a&&$st->closed,true),'all statements closed');
// If the connection is untrusted, a direct dispatch cannot rely on a
// caller's claim that a prior WEB transaction has committed.
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=1;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'session guard before source');
yes($db->sql===[]&&$source->calls===0&&$client->calls===0,'bad session before any SQL or PAY');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=2;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened by initial resolver');
yes($db->state==='PENDING'&&$db->attempts===0&&$source->calls===1&&$client->calls===0,
    'initial resolver cannot create an uncommitted claim');
yes(count($db->sql)===1,'no mutation before clean-session proof');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failFrom=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'persistent transaction after claim');
yes($db->state==='PROCESSING'&&$db->token!==null&&$client->calls===0,
    'committed claim stays non-retryable without pretending review committed');
yes(!array_filter($db->sql,static fn($s)=>str_contains($s,"SET STATUS='REVIEW_REQUIRED'")),
    'no review write inside untrusted transaction');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened during source checks');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'pre-PAY session change reviewed, no send');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=4;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened after PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,'post-PAY transaction drift never ACKs');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomEnrollmentFacts::$changeAt=2;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'legacy academic facts changed before PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,
    'academic drift before PAY requires review and zero transport');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomEnrollmentFacts::$changeAt=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'legacy academic facts changed after PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,
    'academic drift after PAY requires review and never ACK');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->unavailable=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'not verified');
yes($db->state==='PENDING'&&$client->calls===0,'no send before authority');
resetRun();$db=new mysqli();$db->badFingerprint=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'bad event fingerprint');
yes($db->state==='PENDING'&&$client->calls===0,'bad origin no send');
resetRun();$db=new mysqli();$db->noviceApproved=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'already validated');
yes($db->state==='PENDING'&&$client->calls===0,'secretary state not silently restaged');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->changeSecond=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'identity revoked between checks');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'identity drift review');
// Post-PAY drift must not produce ACK even when PAY responded success.
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->changeThird=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'identity revoked after PAY response');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1&&$source->calls===3,'post-PAY identity change is review, never ACK');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->dbForMutation=$db;$client->changeSourceAfterPay=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'WEB novice state changed during PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,'post-PAY WEB drift requires review without resend');
resetRun();$db=new mysqli();$db->changedAfterClaim=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'source changed after claim');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'source drift review no send');
resetRun();$db=new mysqli();$db->failClaim=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'claim conflict');
yes($db->state==='PENDING'&&$client->calls===0,'claim conflict no send');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->timeout=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'remote timeout');
yes($db->state==='REVIEW_REQUIRED','timeout manual review');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->untrusted=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'remote response invalid');
yes($db->state==='REVIEW_REQUIRED','remote invalid response review');
resetRun();$db=new mysqli();$db->failAck=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'ACK uncertain');
yes($db->state==='REVIEW_REQUIRED','ack failure manual review');
resetRun();$db=new mysqli();$db->failReview=true;$source=new TrustedContextFake();$source->changeSecond=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'review failure');
yes($db->state==='PROCESSING'&&$client->calls===0,'review failure remains claimed');
putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=0');$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'default OFF');
yes($db->sql===[]&&$source->calls===0&&$client->calls===0,'default off before SQL');
echo "UC111 integrated fake-mysqli coordinator: {$passed} PASS / 0 FAIL; no real DB, HTTP, HMAC.\n";
