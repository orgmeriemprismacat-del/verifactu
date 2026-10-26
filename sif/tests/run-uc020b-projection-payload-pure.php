<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionPayload as P;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionPayload.php';

$pass=0;$fail=0;
function ok(bool $yes,string $label):void {
    global $pass,$fail;
    if($yes){++$pass;echo '[PASS] '.$label.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
function refuses(callable $fn,string $label):void {
    try { $fn();ok(false,$label); }
    catch(SifException $e) { ok($e->getCode()===409,$label); }
    catch(Throwable $e) { ok(false,$label.' unexpected '.$e::class); }
}
$waiting=P::pending(str_repeat('a',64),str_repeat('b',64),'operator1');
$encoded=P::encode($waiting,P::WAITING);
ok($waiting['schema']===P::SCHEMA&&$waiting['requires_reconfirmation']===true,'canonical pending payload shape');
ok(!str_contains($encoded['json'],'operator1')&&!str_contains($encoded['json'],'token'),'no raw actor or bearer');
ok(P::decodeVerified($encoded['json'],$encoded['hash'],P::WAITING)===$waiting,'exact pending roundtrip');
$reordered=json_encode(array_reverse(json_decode($encoded['json'],true),true),JSON_THROW_ON_ERROR);
ok(P::decodeVerified($reordered,$encoded['hash'],P::WAITING)===$waiting,'MySQL reordered JSON accepted with original digest');
$pretty=json_encode(json_decode($encoded['json'],true),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
ok(P::decodeVerified($pretty,$encoded['hash'],P::WAITING)===$waiting,'MySQL reserialized whitespace accepted');
$bad=$waiting;$bad['extra']='diagnosis';
refuses(fn()=>P::encode($bad,P::WAITING),'additional private fields fail closed');
$bad=$waiting;$bad['schema']='UNKNOWN';
refuses(fn()=>P::encode($bad,P::WAITING),'schema change blocked');
$bad=$waiting;$bad['proposal_sha256']='AAAA';
refuses(fn()=>P::encode($bad,P::WAITING),'invalid hex digest blocked');
refuses(fn()=>P::decodeVerified($encoded['json'],str_repeat('f',64),P::WAITING),'stored digest mismatch blocked');
refuses(fn()=>P::decodeVerified('{bad',$encoded['hash'],P::WAITING),'malformed JSON blocked');
refuses(fn()=>P::decodeVerified($encoded['json'],$encoded['hash'],P::READY),'WAITING cannot masquerade as READY');
$ready=P::confirmed($waiting,str_repeat('c',64),new DateTimeImmutable('2026-10-16T14:30:00+02:00'));
$er=P::encode($ready,P::READY);
ok($ready['confirmation_at_utc']==='2026-10-16 12:30:00','signed confirmation time normalized UTC');
ok(P::decodeVerified(json_encode(array_reverse($ready,true)),$er['hash'],P::READY)===$ready,'reordered READY replay accepted');
refuses(fn()=>P::encode($ready,P::WAITING),'confirmation cannot be written on WAITING state');
$bad=$ready;$bad['confirmation_at_utc']='yesterday';
refuses(fn()=>P::encode($bad,P::READY),'bad confirmation timestamp blocked');
$done=P::withWebReceipt($ready,str_repeat('d',64),new DateTimeImmutable('2026-10-16T15:30:00+02:00'));
$ed=P::encode($done,P::DONE);
ok($done['web_receipt_at_utc']==='2026-10-16 13:30:00','receipt time normalized UTC');
ok(P::decodeVerified(json_encode(array_reverse($done,true)), $ed['hash'],P::DONE)===$done,'reordered DONE receipt accepted');
refuses(fn()=>P::encode($ready,P::DONE),'premature DONE without WEB receipt blocked');
refuses(fn()=>P::encode($done,P::READY),'WEB receipt cannot be attached before stage DONE');
$bad=$done;$bad['web_receipt_sha256']='';
refuses(fn()=>P::encode($bad,P::DONE),'missing WEB receipt hash rejected');
$bad=$done;$bad['password']='secret';
refuses(fn()=>P::encode($bad,P::DONE),'secrets never admitted in projection metadata');
refuses(fn()=>P::decodeVerified($ed['json'],str_repeat('f',64),P::DONE),'tampered completed digest denied');

$reviewed=P::reviewed(str_repeat('a',64),str_repeat('b',64),'operator1','2026-10-26 09:00:00');
$er=P::encode($reviewed,P::READY);
ok($reviewed['requires_reconfirmation']===false&&!isset($reviewed['confirmation_sha256']),'administrative review never claims student consent');
ok(P::authorizationDigest($reviewed)===str_repeat('b',64),'administrative authorization binds the exact REVIEW digest');
ok(P::decodeVerified(json_encode(array_reverse($reviewed,true)),$er['hash'],P::READY)===$reviewed,'V2 survives MySQL JSON reordering');
refuses(fn()=>P::encode($reviewed,P::WAITING),'administrative review cannot wait for reacceptance');
$bad=$reviewed;$bad['authorization_sha256']=str_repeat('c',64);
refuses(fn()=>P::encode($bad,P::READY),'administrative digest cannot refer to a different review');
$bad=$reviewed;$bad['requires_reconfirmation']=true;
refuses(fn()=>P::encode($bad,P::READY),'V2 cannot silently reintroduce student acceptance');
refuses(fn()=>P::reviewed(str_repeat('a',64),str_repeat('b',64),'operator1','2026-02-30 09:00:00'),'administrative review requires a real UTC date');
$reviewedDone=P::withWebReceipt($reviewed,str_repeat('d',64),new DateTimeImmutable('2026-10-26T10:00:00Z'));
ok(P::decodeVerified(P::encode($reviewedDone,P::DONE)['json'],P::encode($reviewedDone,P::DONE)['hash'],P::DONE)===$reviewedDone,'V2 DONE requires and preserves the independent WEB receipt');

echo "UC020b canonical projection payload: {$pass} PASS / {$fail} FAIL\n";
exit($fail>0?1:0);
