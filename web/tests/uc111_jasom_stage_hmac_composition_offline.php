<?php

declare(strict_types=1);

/**
 * Real #1109 inspector/CAS/coordinator + real #1018 HMAC client, fake cURL/mysqli.
 * Supply the separately checked out #1018 client; never install a copy in WEB.
 * php -n web/tests/uc111_jasom_stage_hmac_composition_offline.php --client-file=...
 */
if (extension_loaded('curl') || extension_loaded('mysqli')) {
    fwrite(STDERR,"Requires php -n, no tests executed\n"); exit(2);
}
$arguments=$argv;array_shift($arguments);
if (count($arguments)>1 || (count($arguments)===1&&!str_starts_with($arguments[0],'--client-file='))) {
    fwrite(STDERR,"Requires --client-file from PR #1018, no tests executed\n"); exit(2);
}
$clientFile=$arguments===[]?dirname(__DIR__).'/app/inc/SifNoviceEnrollmentStageClient.php'
    :substr($arguments[0],strlen('--client-file='));
$contents=is_file($clientFile)?file_get_contents($clientFile):false;
// Reviewed #1018 head 81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560.
$expectedBlob='db91b5a17196239670b53f40d73ed09f0285af14';
if (!is_string($contents) || sha1('blob '.strlen($contents)."\0".$contents)!==$expectedBlob) {
    fwrite(STDERR,"PR #1018 client provenance mismatch, no tests executed\n"); exit(2);
}
require $clientFile;
require __DIR__.'/support/Uc111JasomDispatchFixtures.php';
require dirname(__DIR__).'/app/inc/Uc111JasomStageRecoveryAssessment.php';
require dirname(__DIR__).'/app/inc/Uc111JasomStageRecoveryPreview.php';
require dirname(__DIR__).'/app/inc/Uc111JasomEnrollmentPersonSource.php';
require dirname(__DIR__).'/app/inc/Uc111JasomApprovedSourceFactory.php';
foreach (['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_CONNECTTIMEOUT',
    'CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST',
    'CURLOPT_HTTPHEADER','CURLINFO_RESPONSE_CODE'] as $index=>$name) define($name,100+$index);
$GLOBALS['uc111_requests']=[];$GLOBALS['uc111_replies']=[];
if (!function_exists('curl_exec')) {
function curl_init(?string $url=null):object { return (object)['url'=>$url,'options'=>[]]; }
function curl_setopt_array(object $curl,array $options):bool { $curl->options=$options;return true; }
function curl_exec(object $curl):string|false {
    $GLOBALS['uc111_requests'][]=$curl;
    $reply=array_shift($GLOBALS['uc111_replies']);
    if (!is_array($reply)) throw new RuntimeException('Unexpected request');
    $curl->response=$reply;
    if (is_callable($reply['after_pay']??null)) ($reply['after_pay'])();
    return $reply['body'];
}
function curl_getinfo(object $curl,int $option):int { return $curl->response['status']; }
function curl_error(object $curl):string { return $curl->response['error']??''; }
function curl_close(object $curl):void { $curl->closed=true; }
}
$pass=0;
function composed(bool $ok,string $case):void {
    global $pass;if(!$ok)throw new RuntimeException('FAIL '.$case);++$pass;
}
function refused(callable $fn,string $case):void {
    try {$fn();} catch(RuntimeException $error) {
        composed(str_starts_with($error->getMessage(),'UC111_'),$case.' sanitized denial');return;
    }
    throw new RuntimeException('Accepted '.$case);
}
function setupComposition(array $reply):array {
    resetRun();putenv('SIF_ENV=development');
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
    putenv('SIF_INTERNAL_API_KEY_ID=offline-composition');
    putenv('SIF_INTERNAL_API_SECRET='.str_repeat('q',48));
    putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=1');
    $GLOBALS['uc111_requests']=[];$GLOBALS['uc111_replies']=[$reply];
    $db=new mysqli();$source=new TrustedContextFake();
    return [$db,$source,new Uc111JasomStageDispatchCoordinator($source,new SifNoviceEnrollmentStageClient())];
}
$operation=['uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
    'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2014',
    'status'=>'PENDING_VALIDATION','idempotency_reused'=>false];
$success=['status'=>200,'body'=>json_encode(['ok'=>true,'operation'=>$operation],JSON_THROW_ON_ERROR)];
[$db,$source,$coordinator]=setupComposition($success);
composed($coordinator->dispatch($db,77)===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],'real client -> ACK');
composed($db->state==='ACKNOWLEDGED'&&$db->attempts===1&&$source->calls===3,'durable claim and three authority reads');
composed(count($GLOBALS['uc111_requests'])===1,'one signed POST');
$request=$GLOBALS['uc111_requests'][0];$headers=[];
foreach($request->options[CURLOPT_HTTPHEADER] as $header) {
    [$name,$value]=explode(': ',$header,2);$headers[$name]=$value;
}
composed($request->url==='https://pay-dev.prisma.cat/api/novice-promotion/stage.php','DEV PAY origin');
$body=$request->options[CURLOPT_POSTFIELDS];$payload=json_decode($body,true,512,JSON_THROW_ON_ERROR);
$context=Uc111JasomStageTrustedContext::validate(trusted(77,90,hash('sha256','uc111:stage-intent:v1|77|90')),77,90,hash('sha256','uc111:stage-intent:v1|77|90'));
composed($payload===['action'=>'stage_jasom','source'=>'WEB_SERVER_CANONICAL','id_insc'=>77,
    'canonical_party_key'=>$context['party_key'],'trusted_price_snapshot'=>$context['price']],
    'validated snapshot passes unchanged to real signed transport');
composed(!str_contains($body,'X1234567')&&!str_contains($body,'56788'),'academic witness never supplies identity');
composed($headers['X-SIF-Actor-Id']==='web-novice-enrollment'
    && $headers['X-SIF-Actor-Roles']==='NOVICE_ENROLLMENT_CHANNEL','signed actor/role');
$canonical=implode("\n",['POST','/api/novice-promotion/stage.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],$headers['X-SIF-Actor-Roles'],hash('sha256',$body)]);
composed(hash_equals(hash_hmac('sha256',$canonical,str_repeat('q',48)),$headers['X-SIF-Signature']),
    'real client HMAC covers exact coordinator payload');
composed($request->options[CURLOPT_FOLLOWLOCATION]===false
    && $request->options[CURLOPT_SSL_VERIFYPEER]===true
    && $request->options[CURLOPT_SSL_VERIFYHOST]===2 && $request->closed,'TLS, no redirect, cleanup');
// The remote may have committed even when any of these replies is unusable.
foreach ([
    ['status'=>0,'body'=>false,'error'=>'timeout'],
    ['status'=>503,'body'=>'{"ok":false}'],
    ['status'=>200,'body'=>'not JSON'],
    ['status'=>200,'body'=>json_encode(['ok'=>true,'operation'=>array_replace($operation,['idempotency_reused'=>'true'])])],
    ['status'=>200,'body'=>json_encode(['ok'=>true,'operation'=>array_replace($operation,['uuid_operation'=>'bad'])])],
] as $reply) {
    [$db,$source,$coordinator]=setupComposition($reply);
    refused(static fn()=>$coordinator->dispatch($db,77),'uncertain PAY result');
    composed($db->state==='REVIEW_REQUIRED'&&$db->attempts===1,'unknown result never ACKs or releases for retry');
    refused(static fn()=>$coordinator->dispatch($db,77),'second dispatch of uncertain claim');
    composed(count($GLOBALS['uc111_requests'])===1,'no second PAY POST');
}
foreach(['source','academic','ack'] as $failure) {
    $reply=$success;
    if($failure==='academic')$reply['after_pay']=static function():void { Uc111JasomEnrollmentFacts::$changeAt=3; };
    [$db,$source,$coordinator]=setupComposition($reply);
    if($failure==='source')$source->changeThird=true;
    if($failure==='ack')$db->failAck=true;
    refused(static fn()=>$coordinator->dispatch($db,77),'accepted PAY but failed final '.$failure);
    composed($db->state==='REVIEW_REQUIRED'&&count($GLOBALS['uc111_requests'])===1,'review after remote acceptance');
}
// A valid idempotent stage reply can ACK; a recovery lookup never mutates WEB.
$reused=array_replace($operation,['idempotency_reused'=>true]);
[$db,$source,$coordinator]=setupComposition(['status'=>200,'body'=>json_encode(['ok'=>true,'operation'=>$reused])]);
composed($coordinator->dispatch($db,77)['ok']===true,'verified idempotent stage ACK');
$recovery=['found'=>true,'ack_eligible'=>true,'manual_review'=>false,'operation'=>$reused];
$GLOBALS['uc111_replies'][]=['status'=>200,'body'=>json_encode(['ok'=>true,'recovery'=>$recovery])];
$lookup=(new SifNoviceEnrollmentStageClient())->lookupCommitted(77);
composed(Uc111JasomStageRecoveryAssessment::classify($lookup,'REVIEW_REQUIRED',null)
    ==='PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW','real signed lookup remains manual review');
composed(count($GLOBALS['uc111_requests'])===2&&$db->state==='ACKNOWLEDGED','lookup does not ACK or restage');
// The newly approved persisted-document source composes with the actual
// #1018 client. Price is still an explicitly synthetic, separately supplied
// fixture; approving identity never manufactures fiscal authority.
$person=Uc111JasomEnrollmentPersonSource::fromPersistedRow([
    'id'=>77,'idpag'=>90,'document'=>'12345678Z','course'=>'JASOM','state'=>0,
    'novice'=>0,'receipt_channel'=>'CURS','receipt_status'=>'COMMITTED','receipt_idpag'=>90,
    'document_type'=>'DNI','document_country'=>'ES',
],77,90,hash('sha256','uc111:stage-intent:v1|77|90'));
[$db,$source,$coordinator]=setupComposition($success);$source->personOverride=$person;
composed($coordinator->dispatch($db,77)['ok']===true,'approved document source composes with real HMAC client');
$posted=json_decode($GLOBALS['uc111_requests'][0]->options[CURLOPT_POSTFIELDS],true);
composed($posted['canonical_party_key']===$person['party_key'],'existing SIF key passes unchanged');
composed(!str_contains(json_encode($posted),'12345678Z'),'no source document disclosed to transport');
foreach ([['person_ref'=>'WEB:INSCRIPCIO:78'],['party_key'=>'person:invented']] as $delta) {
    [$db,$source,$coordinator]=setupComposition($success);$source->personOverride=array_replace($person,$delta);
    refused(static fn()=>$coordinator->dispatch($db,77),'unbound persisted-document context');
    composed($db->state==='PENDING'&&$GLOBALS['uc111_requests']===[],'bad document provenance never claimed or posted');
}
foreach ([false,true] as $changeAtAck) {
    [$db,$source,$coordinator]=setupComposition($success);
    $db->commercialJson='{"synthetic-commercial-snapshot":"original"}';
    $source->priceSourceRefOverride='WEB:JASOM:77:'.hash('sha256',$db->commercialJson);
    $db->changeCommercialAtAck=$changeAtAck;
    if($changeAtAck) {
        refused(static fn()=>$coordinator->dispatch($db,77),'commercial snapshot edited at ACK');
        composed($db->state==='REVIEW_REQUIRED','altered quote never ACKed');
    } else {
        composed($coordinator->dispatch($db,77)['ok']===true,'unchanged quote can ACK');
    }
    composed(count($GLOBALS['uc111_requests'])===1,'price CAS never issues second PAY POST');
}
// Full actual authority chain with the now-confirmed JASOM exemption:
// calculator -> persisted envelope -> person/price readers -> factory ->
// coordinator -> exact #1018 client -> CAS ACK. Only I/O is synthetic.
foreach ([false,true] as $latePriceChange) {
    [$db,$unused,$unusedCoordinator]=setupComposition($success);
    $db->tariffRow=['100.00','2026-01-01',null];
    $quote=CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',[
        'tipusDescompte'=>'0','preuCar'=>'100.00','preuDescompte'=>'100.00',
    ]);
    $db->commercialJson=Uc111JasomCommercialPriceSnapshot::freeze(
        $quote,77,90,2026,'10',Uc111JasomFiscalPolicy::currentOrNull()
    );
    $db->personRow=[77,90,'12345678Z','JASOM',0,0,'CURS','COMMITTED',90,'DNI','ES'];
    $db->priceEnrollmentRow=[90,'JASOM','100.00',0,2026,'10'];
    $db->changeCommercialAtAck=$latePriceChange;
    $actualSource=Uc111JasomApprovedSourceFactory::create($db);
    $actualCoordinator=new Uc111JasomStageDispatchCoordinator($actualSource,new SifNoviceEnrollmentStageClient());
    if ($latePriceChange) {
        refused(static fn()=>$actualCoordinator->dispatch($db,77),'actual factory late quote mutation');
        composed($db->state==='REVIEW_REQUIRED','actual authority quote cannot change at ACK');
    } else {
        composed($actualCoordinator->dispatch($db,77)['ok']===true,'actual complete factory and HMAC client ACK');
        $sent=json_decode($GLOBALS['uc111_requests'][0]->options[CURLOPT_POSTFIELDS],true);
        $price=$sent['trusted_price_snapshot'];
        composed($price['tax_snapshot']===Uc111JasomFiscalPolicy::taxSnapshot(Uc111JasomFiscalPolicy::currentOrNull()),
            'actual confirmed exemption reaches signed transport');
        composed($price['gross_amount']==='100.00'&&$price['discount_amount']==='0.00'
            && $price['net_amount']==='100.00'&&$price['price_source_ref']==='WEB:JASOM:77:'.hash('sha256',$db->commercialJson),
            'original exact amounts and source reach signed transport');
    }
    composed(count($GLOBALS['uc111_requests'])===1,'actual factory sends only one POST');
    composed(count(array_filter($db->sql,static fn($sql)=>str_contains($sql,'SELECT i.ID,i.IDPAG,i.DNI')))===3,
        'actual person source reread at all three boundaries');
    if(!$latePriceChange) {
        $recoveryReply=['status'=>200,'body'=>json_encode(['ok'=>true,'recovery'=>$recovery])];
        $GLOBALS['uc111_replies'][]=$recoveryReply;
        $preview=new Uc111JasomStageRecoveryPreview(new SifNoviceEnrollmentStageClient());
        composed($preview->preview($db,77)===['classification'=>'ALREADY_ACKNOWLEDGED_NO_ACTION','manual_review'=>false],
            'actual preview and signed lookup match the existing ACK');
        $recoveryReply['after_pay']=static function()use($db):void {$db->personRow[2]='87654321X';};
        $GLOBALS['uc111_replies'][]=$recoveryReply;
        refused(static fn()=>$preview->preview($db,77),'recovery document changed in transit');
        composed($db->state==='ACKNOWLEDGED'&&count($GLOBALS['uc111_requests'])===3,
            'two explicit lookups never downgrade ACK or resend stage');
        composed($GLOBALS['uc111_requests'][1]->url==='https://pay-dev.prisma.cat/api/novice-promotion/recovery.php'
            &&$GLOBALS['uc111_requests'][2]->url==='https://pay-dev.prisma.cat/api/novice-promotion/recovery.php',
            'recovery preview uses only the canonical signed lookup route');
    }
}
echo "UC111 #1109 + #1018 HMAC composition: {$pass} PASS / 0 FAIL; client blob {$expectedBlob}; fake cURL/mysqli only.\n";
