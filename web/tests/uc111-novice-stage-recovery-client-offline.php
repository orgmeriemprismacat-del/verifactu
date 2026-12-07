<?php

declare(strict_types=1);

/** Deterministic test of the *real* HMAC WEB client with fake cURL. */
if (extension_loaded('curl')) {
    fwrite(STDERR,"Run php -n for deterministic fake cURL\n");
    exit(2);
}
foreach (['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_CONNECTTIMEOUT',
  'CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST',
  'CURLOPT_HTTPHEADER','CURLINFO_RESPONSE_CODE'] as $i => $name) define($name,100+$i);
$GLOBALS['fake_requests'] = [];
$GLOBALS['fake_replies'] = [];
function curl_init(?string $url = null): object {return (object)['url'=>$url,'options'=>[]];}
function curl_setopt_array(object $curl,array $opts): bool {
    if ($GLOBALS['fail_options'] ?? false) return false;
    $curl->options=$opts;
    return true;
}
function curl_exec(object $curl): string|false {
    $GLOBALS['fake_requests'][]=$curl;
    $next=array_shift($GLOBALS['fake_replies']);
    if (!is_array($next)) throw new RuntimeException('Unexpected mock curl call');
    $curl->response=$next;
    return $next['body'];
}
function curl_getinfo(object $curl, int $id): int {return $curl->response['status'];}
function curl_error(object $curl): string {return $curl->response['error']??'';}
function curl_close(object $curl): void {$curl->closed=true;}

require dirname(__DIR__) . '/app/inc/SifNoviceEnrollmentStageClient.php';
$passed=0;
function check(bool $condition,string $message): void {
    global $passed;
    if (!$condition) throw new RuntimeException('Failed: '.$message);
    $passed++;
}
function refuses(callable $f): void {
    global $passed;
    try{$f();} catch (RuntimeException|InvalidArgumentException $e) {$passed++;return;}
    throw new RuntimeException('Accepted unsafe request');
}
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=stage-test-key');
putenv('SIF_INTERNAL_API_SECRET='.str_repeat('s',48));
putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=0');
putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=0');
$client=new SifNoviceEnrollmentStageClient();
refuses(static fn()=> $client->stageCommitted(77,'person:verified:77',[]));
refuses(static fn()=> $client->lookupCommitted(77));
check(count($GLOBALS['fake_requests'])===0,'OFF before transport');
putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1');
putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=1');
$op=['uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2012',
     'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
     'status'=>'PENDING_VALIDATION','idempotency_reused'=>false];
$price=['gross_amount'=>'100.00','discount_amount'=>'10.00',
        'net_amount'=>'90.00','price_rule_version'=>'WEB-TEST-1',
        'tax_snapshot'=>['regime'=>'EXEMPT','source'=>'synthetic-test']];
$GLOBALS['fake_replies'][]=['status'=>200,'body'=>json_encode(['ok'=>true,'operation'=>$op])];
check($client->stageCommitted(77,'person:verified:77',$price)===$op,'stage response');
$first=$GLOBALS['fake_requests'][0];
check($first->url==='https://pay-dev.prisma.cat/api/novice-promotion/stage.php','stage URL');
check($first->options[CURLOPT_FOLLOWLOCATION]===false,'stage no redirect');
check($first->options[CURLOPT_SSL_VERIFYPEER]===true,'stage TLS verify peer');
check($first->options[CURLOPT_SSL_VERIFYHOST]===2,'stage TLS verify host');
check($first->options[CURLOPT_TIMEOUT]===10,'bounded network');
check(($first->closed??false)===true,'stage curl closed');
$posted=json_decode($first->options[CURLOPT_POSTFIELDS],true);
check($posted['id_insc']===77&&$posted['canonical_party_key']==='person:verified:77','stage body owner');
check($posted['trusted_price_snapshot']===$price,'stage body snapshot');
$GLOBALS['fake_replies'][]=['status'=>200,'body'=>json_encode(['ok'=>true,'recovery'=>[
    'found'=>true,'ack_eligible'=>true,'manual_review'=>false,'operation'=>array_replace($op,['idempotency_reused'=>true])]])];
$lookup=$client->lookupCommitted(77);
check($lookup['ack_eligible']===true&&$lookup['manual_review']===false,'recovery ACK eligible');
$second=$GLOBALS['fake_requests'][1];
check($second->url==='https://pay-dev.prisma.cat/api/novice-promotion/recovery.php','recovery URL');
$body=$second->options[CURLOPT_POSTFIELDS];
check($body==='{"action":"lookup_jasom_stage","source":"WEB_SERVER_CANONICAL","id_insc":77}','recovery exact input');
check(!str_contains($body,'person:')&&!str_contains($body,'100.00'),'recovery excludes owner and price');
check($second->options[CURLOPT_SSL_VERIFYPEER]===true&&$second->options[CURLOPT_FOLLOWLOCATION]===false,'recovery transport TLS');
function headers(object $curl): array {
    $h=[];
    foreach ($curl->options[CURLOPT_HTTPHEADER] as $item) {
        $split=explode(': ',$item,2);
        $h[$split[0]]=$split[1]??'';
    }
    return $h;
}
foreach([$first,$second] as $request) {
    $head=headers($request);
    check($head['X-SIF-Key-Id']==='stage-test-key','HMAC key id');
    check($head['X-SIF-Actor-Id']==='web-novice-enrollment','HMAC actor');
    check($head['X-SIF-Actor-Roles']==='NOVICE_ENROLLMENT_CHANNEL','HMAC roles');
    check((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$head['X-SIF-Request-Id']),'uuid v4');
    $canonical=implode("\n",['POST',parse_url($request->url,PHP_URL_PATH),$head['X-SIF-Timestamp'],
        $head['X-SIF-Request-Id'],$head['X-SIF-Actor-Id'],$head['X-SIF-Actor-Roles'],
        hash('sha256',$request->options[CURLOPT_POSTFIELDS])]);
    check(hash_equals(hash_hmac('sha256',$canonical,str_repeat('s',48)),$head['X-SIF-Signature']),'HMAC exact');
}
check(headers($first)['X-SIF-Request-Id']!==headers($second)['X-SIF-Request-Id'],'fresh request id');
foreach([
 ['found'=>false,'ack_eligible'=>false,'manual_review'=>true],
 ['found'=>true,'ack_eligible'=>false,'manual_review'=>true],
] as $status) {
    $GLOBALS['fake_replies'][]=['status'=>200,'body'=>json_encode(['ok'=>true,'recovery'=>$status])];
    check($client->lookupCommitted(77)===$status,'inconclusive requires review');
}
foreach([
 ['found'=>false,'ack_eligible'=>true,'manual_review'=>false],
 ['found'=>true,'ack_eligible'=>true,'manual_review'=>false],
 // A status that looks ACK-able may not claim a newly created/unknown
 // operation as recovered; an exact reused=true marker is required.
 ['found'=>true,'ack_eligible'=>true,'manual_review'=>false,
  'operation'=>array_replace($op,['idempotency_reused'=>false])],
 ['found'=>true,'ack_eligible'=>false,'manual_review'=>false],
 ['found'=>true,'ack_eligible'=>false,'manual_review'=>true,'operation'=>$op],
 ['found'=>'true','ack_eligible'=>false,'manual_review'=>true],
] as $invalid) {
    $GLOBALS['fake_replies'][]=['status'=>200,'body'=>json_encode(['ok'=>true,'recovery'=>$invalid])];
    refuses(static fn()=> $client->lookupCommitted(77));
}
foreach([
 ['status'=>503,'body'=>'{"ok":false}'],
 ['status'=>200,'body'=>'not-json'],
 ['status'=>200,'body'=>'{"ok":false}'],
 ['status'=>200,'body'=>false,'error'=>'timeout'],
] as $problem) {
    $GLOBALS['fake_replies'][]=$problem;
    refuses(static fn()=> $client->lookupCommitted(77));
}
putenv('SIF_INTERNAL_API_BASE_URL=https://pay.prisma.cat');
refuses(static fn()=> $client->lookupCommitted(77));
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
refuses(static fn()=> $client->lookupCommitted(0));
$GLOBALS['fail_options']=true;
refuses(static fn()=> $client->lookupCommitted(77));
unset($GLOBALS['fail_options']);
echo "UC111 authenticated staging/recovery HMAC client: {$passed} PASS / 0 FAIL, fake cURL only.\n";
