<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/inc/Uc091GroupQuotePresentationGate.php';
$quote = [
 'edition'=>['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33],
 'pricing'=>['source'=>'descomptes_grup','id_preu'=>33,'participant_count'=>3,'rule_hash'=>str_repeat('a',64)],
 'participant'=>['IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
 'group_total'=>'300.00','quoted_at'=>'2026-10-24 15:00:00',
 'group_quoted_snapshot_sha256'=>str_repeat('f',64)
];
$key=str_repeat('a',32);$sessionId='current-server-session';$secret=str_repeat('S',48);$now=1792854000;
$display = static function(array &$s, array $q, string $k, string $sid, string $sec, int $t):string {
 $_SERVER['REQUEST_METHOD']='GET';
 return Uc091GroupQuotePresentationGate::present($s,$q,$k,$sid,$sec,$t);
};
$verify = static function(array $s, string $tok,array $q,string $k,string $sid,string $sec,int $t):void{
 $_SERVER['REQUEST_METHOD']='POST';
 Uc091GroupQuotePresentationGate::verifySubmitted($s,$tok,$q,$k,$sid,$sec,$t);
};
$checks=0;$failures=[];
$test=static function(string $name,callable $fn) use (&$checks,&$failures):void{
 try {$fn();$checks++;}catch(Throwable $error){$failures[]=$name.': '.$error::class.' '.$error->getMessage();}
};
$deny=static function(callable $fn):void{
 try {$fn();}catch(DomainException|InvalidArgumentException $error){return;}
 throw new RuntimeException('Expected fail-closed quote display rejection');
};
$presented=[];$token=$display($presented,$quote,$key,$sessionId,$secret,$now);
$test('display-then-separate-post',static fn()=>$verify($presented,$token,$quote,$key,$sessionId,$secret,$now+1));
$test('confirm-at-expiry',static fn()=>$verify($presented,$token,$quote,$key,$sessionId,$secret,$now+900));
$test('replay-same-identity-no-double-state',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify){
 $verify($presented,$token,$quote,$key,$sessionId,$secret,$now+2);
 $verify($presented,$token,$quote,$key,$sessionId,$secret,$now+3);
});
$test('does-not-store-bearer-token',static function()use($presented,$token,$secret,$sessionId){
 $v=json_encode($presented,JSON_THROW_ON_ERROR);
 if(str_contains($v,$token)||str_contains($v,$secret)||str_contains($v,$sessionId))throw new RuntimeException('Session exposed private acceptance token or secret');
});
$test('GET-commercial-hash-and-POST-final-enrollment-hash-differ',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify){
 $submitted=$quote;
 $submitted['group_payload_sha256']=str_repeat('b',64);
 $verify($presented,$token,$submitted,$key,$sessionId,$secret,$now+2);
});
$test('changed-POST-only-fields-do-not-forge-new-commercial-quote',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify){
 $submitted=$quote;
 $submitted['group_payload_sha256']=str_repeat('e',64);
 $verify($presented,$token,$submitted,$key,$sessionId,$secret,$now+1);
});
$test('fresh-db-clock-does-not-invalidate-unchanged-commercial-quote',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify){
 $fresh=$quote;$fresh['quoted_at']='2026-10-24 15:05:00';
 $verify($presented,$token,$fresh,$key,$sessionId,$secret,$now+300);
});
$test('tampered-original-quoted-at-in-session-rejected',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $s=$presented;$s['uc091_presented_group_quote_v2']['quoted_at']='2026-10-24 16:00:00';
 $deny(static fn()=>$verify($s,$token,$quote,$key,$sessionId,$secret,$now+1));
});
$test('reject-missing-presentation',static fn()=>$deny(static fn()=>$verify([],$token,$quote,$key,$sessionId,$secret,$now+1)));
$test('reject-after-expiry',static fn()=>$deny(static fn()=>$verify($presented,$token,$quote,$key,$sessionId,$secret,$now+901)));
$test('reject-before-presentation-time',static fn()=>$deny(static fn()=>$verify($presented,$token,$quote,$key,$sessionId,$secret,$now-1)));
$test('reject-session-change',static fn()=>$deny(static fn()=>$verify($presented,$token,$quote,$key,'different-session',$secret,$now+1)));
$test('reject-request-key-change',static fn()=>$deny(static fn()=>$verify($presented,$token,$quote,str_repeat('b',32),$sessionId,$secret,$now+1)));
$test('reject-payload-member-substitution',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $changed=$quote;$changed['group_quoted_snapshot_sha256']=str_repeat('e',64);
 $deny(static fn()=>$verify($presented,$token,$changed,$key,$sessionId,$secret,$now+1));
});
$test('reject-same-member-count-different-price',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $changed=$quote;$changed['participant']['TOTAL']='90.00';
 $deny(static fn()=>$verify($presented,$token,$changed,$key,$sessionId,$secret,$now+1));
});
$test('reject-tampered-token',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $bad=substr($token,0,-1).(substr($token,-1)==='A'?'B':'A');
 $deny(static fn()=>$verify($presented,$bad,$quote,$key,$sessionId,$secret,$now+1));
});
$test('reject-reissued-token-without-new-display',static function()use($presented,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $token=Uc091GroupQuoteAcceptance::issue($quote,$key,$sessionId,$secret,$now+1);
 $deny(static fn()=>$verify($presented,$token,$quote,$key,$sessionId,$secret,$now+1));
});
$test('reject-secret-change',static fn()=>$deny(static fn()=>$verify($presented,$token,$quote,$key,$sessionId,str_repeat('Q',48),$now+1)));
$test('reject-no-payload-at-summary',static function()use($quote,$key,$sessionId,$secret,$now,$display,$deny){
 $q=$quote;unset($q['group_quoted_snapshot_sha256']);$s=[];
 $deny(static fn()=>$display($s,$q,$key,$sessionId,$secret,$now));
});
$test('reject-no-payload-at-submit',static function()use($quote,$presented,$token,$key,$sessionId,$secret,$now,$verify,$deny){
 $q=$quote;unset($q['group_quoted_snapshot_sha256']);
 $deny(static fn()=>$verify($presented,$token,$q,$key,$sessionId,$secret,$now+1));
});
$test('reject-no-GET-at-presentation',static function()use($quote,$key,$sessionId,$secret,$now,$deny){
 $_SERVER['REQUEST_METHOD']='POST';$s=[];
 $deny(static fn()=>Uc091GroupQuotePresentationGate::present($s,$quote,$key,$sessionId,$secret,$now));
});
$test('reject-no-POST-at-confirmation',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$deny){
 $_SERVER['REQUEST_METHOD']='GET';
 $deny(static fn()=>Uc091GroupQuotePresentationGate::verifySubmitted($presented,$token,$quote,$key,$sessionId,$secret,$now+1));
});
$test('reject-session-record-tampering',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $s=$presented;$s['uc091_presented_group_quote_v2']['token_sha256']=str_repeat('0',64);
 $deny(static fn()=>$verify($s,$token,$quote,$key,$sessionId,$secret,$now+1));
});
$test('invalidate-session-on-group-edit',static function()use($presented,$token,$quote,$key,$sessionId,$secret,$now,$verify,$deny){
 $s=$presented;Uc091GroupQuotePresentationGate::invalidate($s);
 $deny(static fn()=>$verify($s,$token,$quote,$key,$sessionId,$secret,$now+1));
});
$test('new-display-replaces-prior-offer',static function()use($display,$verify,$quote,$key,$sessionId,$secret,$now,$token,$deny){
 $s=[];$first=$display($s,$quote,$key,$sessionId,$secret,$now);
 $second=$quote;$second['group_quoted_snapshot_sha256']=str_repeat('e',64);
 $new=$display($s,$second,$key,$sessionId,$secret,$now+1);
 $deny(static fn()=>$verify($s,$first,$quote,$key,$sessionId,$secret,$now+2));
 $verify($s,$new,$second,$key,$sessionId,$secret,$now+2);
});
echo json_encode(['scope'=>'UC091_QUOTE_PRESENTED_GET_THEN_POST_GATE','passed'=>$checks,
 'failed'=>count($failures),'failures'=>$failures,'http_server'=>'NOT_EXECUTED',
 'mysql'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($failures===[]?0:1);
