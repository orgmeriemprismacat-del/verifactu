<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../app/UC020bSecretaryEvidenceGate.php';
const CASE_ID='22222222-2222-4222-8222-222222222222';
const HEX='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
$pass=0;$fail=0;
function ok(bool $condition,string $label):void{global $pass,$fail;if($condition){++$pass;echo '[PASS] '.$label.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function blocked(int $code,callable $fn,string $label):void{try{$fn();ok(false,$label);}catch(RuntimeException $e){ok($e->getCode()===$code,$label);}catch(Throwable $e){ok(false,$label.' unexpected '.$e::class);}}
$gate=UC020bSecretaryEvidenceGate::class;
$previous=getenv('SIF_UC020B_SECRETARIA_DEV_ENABLED');$previousEnv=getenv('SIF_ENV');
putenv('SIF_UC020B_SECRETARIA_DEV_ENABLED');putenv('SIF_ENV=development');
blocked(503,static fn()=>UC020bSecretaryEvidenceGate::assertEnabled(),'disabled by default even in DEV');
putenv('SIF_ENV=production');putenv('SIF_UC020B_SECRETARIA_DEV_ENABLED=1');
blocked(503,static fn()=>UC020bSecretaryEvidenceGate::assertEnabled(),'production cannot enable sensitive route');
putenv('SIF_ENV=development');
UC020bSecretaryEvidenceGate::assertEnabled();ok(true,'explicit DEV-only flag passes');
if($previous===false)putenv('SIF_UC020B_SECRETARIA_DEV_ENABLED');else putenv('SIF_UC020B_SECRETARIA_DEV_ENABLED='.$previous);
if($previousEnv===false)putenv('SIF_ENV');else putenv('SIF_ENV='.$previousEnv);

ok(UC020bSecretaryEvidenceGate::action('preview')==='preview','preview action accepted');
ok(UC020bSecretaryEvidenceGate::action('submit')==='submit','submit action accepted');
ok(UC020bSecretaryEvidenceGate::action('resolve')==='resolve','resolve action accepted');
ok(UC020bSecretaryEvidenceGate::action('download')==='download','download requires separately authorized read grant');
ok(UC020bSecretaryEvidenceGate::action('request-case')==='request-case','request-case has an independent role gate');
blocked(401,static fn()=>UC020bSecretaryEvidenceGate::pageActor(false),'screen cannot open without verified credentials');

blocked(422,static fn()=>UC020bSecretaryEvidenceGate::action('delete'),'unsupported destructive action denied');
UC020bSecretaryEvidenceGate::csrf(HEX,HEX);ok(true,'64-char CSRF accepted');
blocked(403,static fn()=>UC020bSecretaryEvidenceGate::csrf(HEX,str_repeat('b',64)),'wrong CSRF rejected');
blocked(403,static fn()=>UC020bSecretaryEvidenceGate::csrf('short',HEX),'malformed session CSRF rejected');
blocked(401,static fn()=>UC020bSecretaryEvidenceGate::actor(false,'preview'),'unverified session forbidden');

$preview=['action'=>'preview','uuid_validation'=>CASE_ID,'csrfToken'=>HEX];
$payload=UC020bSecretaryEvidenceGate::payload($preview);
ok($payload===['action'=>'preview','uuid_validation'=>CASE_ID],'preview payload strips session token');
$badRequest=['action'=>'request-case','uuid_validation'=>CASE_ID,'csrfToken'=>HEX];
blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($badRequest),'case creation must never route through UC116 evidence endpoint');
$download=$preview;$download['action']='download';ok(UC020bSecretaryEvidenceGate::payload($download)['action']==='download','download payload only contains case, no filename');
$changed=$preview;$changed['category']='8';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'browser supplied category forbidden');
$changed=$preview;$changed['actor_id']='admin';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'browser actor claim forbidden');
$changed=$preview;$changed['uuid_validation']='not-a-uuid';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'invalid case UUID rejected');

$resolve=['action'=>'resolve','uuid_validation'=>CASE_ID,'csrfToken'=>HEX,'request_id'=>'uc020b:req:01','decision'=>'APPROVED','content_hash'=>HEX];
$payload=UC020bSecretaryEvidenceGate::payload($resolve);
ok($payload['decision']==='APPROVED'&&$payload['request_id']==='uc020b:req:01','approved decision keeps stable business key');
$changed=$resolve;$changed['decision']='REJECTED';ok(UC020bSecretaryEvidenceGate::payload($changed)['decision']==='REJECTED','explicit rejection supported');
$changed=$resolve;$changed['decision']='MAYBE';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'unknown approval forbidden');
$changed=$resolve;$changed['content_hash']='bad';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'reviewed content hash required');
$changed=$resolve;$changed['internal_reason']='personal';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'private reason cannot be submitted');
$changed=$resolve;$changed['request_id']='short';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'invalid idempotency request blocked');

$submit=['action'=>'submit','uuid_validation'=>CASE_ID,'csrfToken'=>HEX,'request_id'=>'uc020b:submit:01','content_base64'=>base64_encode('%PDF-1.4 SYNTHETIC')];
$payload=UC020bSecretaryEvidenceGate::payload($submit);
ok($payload['content_base64']===$submit['content_base64'],'base64 passed only for authorized SIF submit');
$changed=$submit;$changed['content_base64']='@@@';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'invalid base64 rejected');
$changed=$submit;$changed['content_base64']=base64_encode(str_repeat('x',2097153));blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'over 2 MiB document rejected');
$changed=$submit;$changed['filename']='personal.pdf';blocked(422,fn()=>UC020bSecretaryEvidenceGate::payload($changed),'original filename cannot enter request');

$previewReply=['uuid_validation'=>CASE_ID,'uuid_evidence'=>'33333333-3333-4333-8333-333333333333','content_hash'=>HEX,'mime_type'=>'application/pdf','size_bytes'=>9,'storage_ref'=>'/private/path','internal_reason'=>'sensitive'];
$public=UC020bSecretaryEvidenceGate::publicResult('preview',$previewReply,CASE_ID);
ok(isset($public['content_hash'])&&$public['ok']===true,'preview only allowed evidence metadata');
ok(!isset($public['storage_ref'])&&!isset($public['internal_reason'])&&!isset($public['uuid_evidence']),'storage and case internals omitted');
blocked(422,fn()=>UC020bSecretaryEvidenceGate::publicResult('download',$previewReply,CASE_ID),'binary downloads must use attachment endpoint, not JSON');
$changed=$previewReply;$changed['mime_type']='text/html';blocked(503,fn()=>UC020bSecretaryEvidenceGate::publicResult('preview',$changed,CASE_ID),'unsafe MIME denied');
$changed=$previewReply;$changed['uuid_validation']='44444444-4444-4444-8444-444444444444';blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('preview',$changed,CASE_ID),'wrong validation response denied');
$submitted=$previewReply;$submitted['storage_status']='READY';$submitted['idempotency_reused']=true;
$public=UC020bSecretaryEvidenceGate::publicResult('submit',$submitted,CASE_ID);
ok($public['storage_status']==='READY'&&$public['idempotency_reused']===true,'ready storage acknowledged without path');
$changed=$submitted;$changed['storage_status']='FAILED';blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('submit',$changed,CASE_ID),'failed storage cannot be claimed ready');
$decision=['uuid_validation'=>CASE_ID,'status'=>'APPROVED','projection_status'=>'PENDING_PROJECTION','idempotency_reused'=>false,'rejection_reason'=>'private cause'];
$public=UC020bSecretaryEvidenceGate::publicResult('resolve',$decision,CASE_ID,'APPROVED');
ok($public['status']==='APPROVED'&&$public['payment_enabled']===false,'resolved decision never grants payment');
ok(!isset($public['rejection_reason'])&&$public['notification_sent']===false,'reviewer/private reason and notification not leaked');
$changed=$decision;$changed['projection_status']='UNKNOWN';blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$changed,CASE_ID,'APPROVED'),'uncertain commercial projection rejected');
$changed=$decision;$changed['status']='PENDING';blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$changed,CASE_ID,'APPROVED'),'unfinished review rejected');


blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$decision,CASE_ID),'missing request decision binding rejected');
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$decision,CASE_ID,'REJECTED'),'SIF APPROVED response cannot confirm requested REJECTED decision');
$rejected=$decision;$rejected['status']='REJECTED';
$rejectedResult=UC020bSecretaryEvidenceGate::publicResult('resolve',$rejected,CASE_ID,'REJECTED');
ok($rejectedResult['status']==='REJECTED'&&$rejectedResult['idempotency_reused']===false,'matching durable rejection allowed without granting payment');
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$rejected,CASE_ID,'APPROVED'),'SIF REJECTED response cannot confirm requested APPROVED decision');
$changed=$decision;$changed['idempotency_reused']='true';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$changed,CASE_ID,'APPROVED'),'string replay flag from SIF resolve rejected');
$changed=$decision;unset($changed['idempotency_reused']);
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('resolve',$changed,CASE_ID,'APPROVED'),'missing replay proof in SIF resolve rejected');
$changed=$submitted;$changed['idempotency_reused']='true';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('submit',$changed,CASE_ID),'string replay flag in SIF submit rejected');
$changed=$submitted;unset($changed['idempotency_reused']);
blocked(409,fn()=>UC020bSecretaryEvidenceGate::publicResult('submit',$changed,CASE_ID),'missing SIF submit idempotency proof rejected');
$changed=$submitted;$changed['idempotency_reused']=false;
$accepted=UC020bSecretaryEvidenceGate::publicResult('submit',$changed,CASE_ID);
ok($accepted['idempotency_reused']===false&&$accepted['storage_status']==='READY','strict false replay acknowledged as boolean');


// UC020b: bind private binary download to a separate signed, case-scoped preview.
$authorized=UC020bSecretaryEvidenceGate::publicResult('preview',$previewReply,CASE_ID);
$bytesReply=['content_hash'=>HEX,'mime_type'=>'application/pdf','size_bytes'=>9];
UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($bytesReply,$authorized,CASE_ID);
ok(true,'UC116 download without embedded UUID accepted only after exact bound preview');
$bytesReply['uuid_validation']=CASE_ID;
UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($bytesReply,$authorized,CASE_ID);
ok(true,'future UC116 download with matching case UUID accepted');
$changed=$bytesReply;$changed['uuid_validation']='44444444-4444-4444-8444-444444444444';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($changed,$authorized,CASE_ID),'explicit foreign download UUID rejected');
$changed=$authorized;$changed['uuid_validation']='44444444-4444-4444-8444-444444444444';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($bytesReply,$changed,CASE_ID),'foreign signed preview UUID rejected');
$changed=$bytesReply;$changed['content_hash']=str_repeat('b',64);
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($changed,$authorized,CASE_ID),'download changed since case preview hash refused');
$changed=$bytesReply;$changed['mime_type']='image/jpeg';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($changed,$authorized,CASE_ID),'download MIME drift since preview refused');
$changed=$bytesReply;$changed['size_bytes']=10;
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($changed,$authorized,CASE_ID),'download size drift since preview refused');
$changed=$authorized;$changed['ok']=false;
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($bytesReply,$changed,CASE_ID),'unsigned/unconfirmed case preview refused');
$changed=$authorized;unset($changed['content_hash']);
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($bytesReply,$changed,CASE_ID),'unbound preview hash refused');
$changed=$bytesReply;$changed['size_bytes']='9';
blocked(409,fn()=>UC020bSecretaryEvidenceGate::assertDownloadMatchesPreview($changed,$authorized,CASE_ID),'download size must match integer-typed preview');

echo 'UC020b secretary evidence gate: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail>0?1:0);
