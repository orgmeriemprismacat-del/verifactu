<?php
declare(strict_types=1);
require_once __DIR__.'/../app/inc/Uc091GroupTierQuotePolicy.php';
require_once __DIR__.'/../app/inc/Uc091GroupQuoteAcceptance.php';
$tiers=[['ID_PREU'=>33,'NUM_ALUMN_MIN'=>3,'NUM_ALUMN_MAX'=>4,'PREU'=>'100.00','DATAI'=>'2026-01-01','DATAF'=>null]];
$q=Uc091GroupTierQuotePolicy::resolve(33,3,'120.00','2026-01-01',null,$tiers,'2026-10-24 15:00:00');
$q['edition']=['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33];
$q['group_payload_sha256']=str_repeat('a',64);
$key=str_repeat('a',32);$session='authenticated-session-ref';$secret=str_repeat('S',48);$now=1792854000;
$token=Uc091GroupQuoteAcceptance::issue($q,$key,$session,$secret,$now);
$pass=0;$errors=[];
$test=static function(string $name,callable $body)use(&$pass,&$errors){try{$body();$pass++;}catch(Throwable $e){$errors[]=$name.' '.$e::class.' '.$e->getMessage();}};
$deny=static function(callable $callback):void{try{$callback();}catch(DomainException|InvalidArgumentException $e){return;}throw new RuntimeException('Expected rejection');};
$check=static fn($t,$q,$k,$ss,$se,$time)=>Uc091GroupQuoteAcceptance::verify($t,$q,$k,$ss,$se,$time);
$test('valid-confirmation',static fn()=>$check($token,$q,$key,$session,$secret,$now));
$test('valid-before-expiry',static fn()=>$check($token,$q,$key,$session,$secret,$now+899));
$test('valid-last-second',static fn()=>$check($token,$q,$key,$session,$secret,$now+900));
$test('deny-expired',static fn()=>$deny(static fn()=>$check($token,$q,$key,$session,$secret,$now+901)));
$test('deny-other-request',static fn()=>$deny(static fn()=>$check($token,$q,str_repeat('b',32),$session,$secret,$now)));
$test('deny-other-session',static fn()=>$deny(static fn()=>$check($token,$q,$key,'another-session',$secret,$now)));
$test('deny-other-secret',static fn()=>$deny(static fn()=>$check($token,$q,$key,$session,str_repeat('Q',48),$now)));
$test('deny-short-secret',static fn()=>$deny(static fn()=>$check($token,$q,$key,$session,'short',$now)));
$test('deny-forged-signature',static function()use($token,$q,$key,$session,$secret,$now,$deny,$check){$tamper=substr($token,0,-1).(substr($token,-1)==='A'?'B':'A');$deny(static fn()=>$check($tamper,$q,$key,$session,$secret,$now));});
$test('deny-malformed-token',static fn()=>$deny(static fn()=>$check('%%%', $q,$key,$session,$secret,$now)));
$test('deny-oversized',static fn()=>$deny(static fn()=>$check(str_repeat('A',2049),$q,$key,$session,$secret,$now)));
$test('deny-future-acceptance',static fn()=>$deny(static fn()=>$check($token,$q,$key,$session,$secret,$now-31)));
foreach([
 'changed-price'=>static function(&$x){$x['participant']['TOTAL']='90.00';},
 'changed-members'=>static function(&$x){$x['pricing']['participant_count']=4;},
 'changed-quote-time'=>static function(&$x){$x['quoted_at']='2026-10-24 16:00:00';},
 'changed-edition'=>static function(&$x){$x['edition']['month']='11';},
 'changed-total'=>static function(&$x){$x['group_total']='400.00';},
 'changed-discount'=>static function(&$x){$x['participant']['DESC_IMPORT']='21.00';},
 'changed-tariff-rule'=>static function(&$x){$x['pricing']['rule_hash']=str_repeat('0',64);},
]as$name=>$edit){$test('deny-'.$name,static function()use($edit,$q,$token,$key,$session,$secret,$now,$deny,$check){$changed=$q;$edit($changed);$deny(static fn()=>$check($token,$changed,$key,$session,$secret,$now));});}
$test('group-composition-hash-bound',static function()use($q,$key,$session,$secret,$now,$check):void{
    $bound=$q;$bound['group_payload_sha256']=str_repeat('a',64);
    $signed=Uc091GroupQuoteAcceptance::issue($bound,$key,$session,$secret,$now);
    $check($signed,$bound,$key,$session,$secret,$now);
});
$test('deny-changed-group-composition-same-price',static function()use($q,$key,$session,$secret,$now,$deny,$check):void{
    $bound=$q;$bound['group_payload_sha256']=str_repeat('a',64);
    $signed=Uc091GroupQuoteAcceptance::issue($bound,$key,$session,$secret,$now);
    $bound['group_payload_sha256']=str_repeat('b',64);
    $deny(static fn()=>$check($signed,$bound,$key,$session,$secret,$now));
});
$test('deny-missing-group-composition-after-sign',static function()use($q,$key,$session,$secret,$now,$deny,$check):void{
    $bound=$q;$bound['group_payload_sha256']=str_repeat('a',64);
    $signed=Uc091GroupQuoteAcceptance::issue($bound,$key,$session,$secret,$now);
    unset($bound['group_payload_sha256']);
    $deny(static fn()=>$check($signed,$bound,$key,$session,$secret,$now));
});
$test('deny-issue-without-payload-digest',static function()use($q,$key,$session,$secret,$now,$deny):void{
    $without=$q;unset($without['group_payload_sha256']);
    $deny(static fn()=>Uc091GroupQuoteAcceptance::issue($without,$key,$session,$secret,$now));
});
$test('deny-issue-malformed-payload-digest',static function()use($q,$key,$session,$secret,$now,$deny):void{
    $malformed=$q;$malformed['group_payload_sha256']='INVALID';
    $deny(static fn()=>Uc091GroupQuoteAcceptance::issue($malformed,$key,$session,$secret,$now));
});
$test('commercial-summary-HMAC-has-v2-protocol',static function()use($q,$key,$session,$secret,$now){
    $summary=$q;$summary['group_quoted_snapshot_sha256']=str_repeat('c',64);
    unset($summary['group_payload_sha256']);
    $token=Uc091GroupQuoteAcceptance::issue($summary,$key,$session,$secret,$now);
    $encoded=explode('.',$token,2)[0];
    $data=json_decode(base64_decode(strtr($encoded,'-_','+/'),true),true,512,JSON_THROW_ON_ERROR);
    if(($data['version']??null)!==2)throw new RuntimeException('Commercial summary HMAC was not V2');
});
$test('legacy-enrollment-only-HMAC-remains-v1-for-offline-compatibility',static function()use($q,$key,$session,$secret,$now){
    $token=Uc091GroupQuoteAcceptance::issue($q,$key,$session,$secret,$now);
    $encoded=explode('.',$token,2)[0];
    $data=json_decode(base64_decode(strtr($encoded,'-_','+/'),true),true,512,JSON_THROW_ON_ERROR);
    if(($data['version']??null)!==1)throw new RuntimeException('Legacy HMAC unexpectedly upgraded');
});
$test('v1-token-cannot-be-reused-as-v2-summary',static function()use($q,$key,$session,$secret,$now,$deny,$check){
    $legacy=Uc091GroupQuoteAcceptance::issue($q,$key,$session,$secret,$now);
    $presented=$q;$presented['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $deny(static fn()=>$check($legacy,$presented,$key,$session,$secret,$now));
});
$test('signed-summary-commercial-digest-not-final-post-payload',static function()use($q,$key,$session,$secret,$now,$check){
    $display=$q;
    unset($display['group_payload_sha256']);
    $display['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $token=Uc091GroupQuoteAcceptance::issue($display,$key,$session,$secret,$now);
    $submitted=$display;
    $submitted['group_payload_sha256']=str_repeat('f',64);
    $check($token,$submitted,$key,$session,$secret,$now+1);
});
$test('POST-comments-change-final-idempotency-hash-but-not-commercial-price',static function()use($q,$key,$session,$secret,$now,$check){
    $summary=$q;$summary['group_quoted_snapshot_sha256']=str_repeat('c',64);
    unset($summary['group_payload_sha256']);
    $token=Uc091GroupQuoteAcceptance::issue($summary,$key,$session,$secret,$now);
    $submitted=$summary;
    $submitted['group_payload_sha256']=str_repeat('d',64);
    $check($token,$submitted,$key,$session,$secret,$now+1);
});
$test('reject-changed-summary-member-hash-with-same-final-idempotency',static function()use($q,$key,$session,$secret,$now,$deny,$check){
    $summary=$q;$summary['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $token=Uc091GroupQuoteAcceptance::issue($summary,$key,$session,$secret,$now);
    $submitted=$summary;$submitted['group_quoted_snapshot_sha256']=str_repeat('d',64);
    $deny(static fn()=>$check($token,$submitted,$key,$session,$secret,$now+1));
});
$test('reject-malformed-stable-summary-hash-even-if-final-hash-good',static function()use($q,$key,$session,$secret,$now,$deny){
    $summary=$q;$summary['group_quoted_snapshot_sha256']='BAD';
    $deny(static fn()=>Uc091GroupQuoteAcceptance::issue($summary,$key,$session,$secret,$now));
});
$test('deny-invalid-ttl',static fn()=>$deny(static fn()=>Uc091GroupQuoteAcceptance::issue($q,$key,$session,$secret,$now,3601)));
$test('deny-zero-ttl',static fn()=>$deny(static fn()=>Uc091GroupQuoteAcceptance::issue($q,$key,$session,$secret,$now,0)));
echo json_encode(['scope'=>'UC091_HMAC_ACCEPTANCE_PURE','passed'=>$pass,'failed'=>count($errors),'errors'=>$errors,'http'=>'NOT_EXECUTED','mysql'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
