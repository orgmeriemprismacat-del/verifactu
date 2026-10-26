<?php

declare(strict_types=1);

// No DB, HTTP, filesystem mutation, mail, payment or fiscal effects.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require __DIR__.'/../SifInternalUC020bProjectionClient.php';
require __DIR__.'/../UC020bSecretaryProjectionGate.php';

const UUID = '22222222-2222-4222-8222-222222222222';
const REQUEST = 'uc020b:projection:01';
$pass=0; $fail=0;
function ok(bool $value,string $name):void {
    global $pass,$fail;
    if($value){++$pass;echo '[PASS] '.$name.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}
}
function blocked(int $code,callable $call,string $name):void {
    try{$call();ok(false,$name);}
    catch(RuntimeException $e){ok($e->getCode()===$code,$name);}
    catch(Throwable $e){ok(false,$name.' unexpected '.$e::class);}
}
$variables=['SIF_ENV','SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED'];$prior=[];
foreach($variables as $key){$prior[$key]=getenv($key);putenv($key);}
try {
    $url='https://pay-dev.prisma.cat/api/discount-sensitive/projection.php';
    $key=str_repeat('x',40);
    blocked(503,fn()=>new SifInternalUC020bProjectionClient($url,'test-key',$key),
        'transport remains disabled without explicit DEV flag');
    putenv('SIF_ENV=production');putenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED=1');
    blocked(503,fn()=>new SifInternalUC020bProjectionClient($url,'test-key',$key),
        'production cannot enable projection');
    putenv('SIF_ENV=development');
    blocked(503,fn()=>new SifInternalUC020bProjectionClient(
        'http://pay-dev.prisma.cat/api/discount-sensitive/projection.php','test-key',$key),
        'unsigned HTTP destination refused');
    blocked(503,fn()=>new SifInternalUC020bProjectionClient(
        'https://pay.prisma.cat/api/discount-sensitive/projection.php','test-key',$key),
        'production PAY destination refused');
    $client=new SifInternalUC020bProjectionClient($url,'test-key',$key);
    $wire=$client->prepare('secretary',['SECRETARIA','SECRETARIA'],'inspect',UUID,REQUEST);
    $body=json_decode($wire['body'],true,16,JSON_THROW_ON_ERROR);
    ok($body===['action'=>'inspect','uuid_validation'=>UUID,'request_id'=>REQUEST],
        'transport accepts only signed case/action/request identifiers');
    $headers=[];
    foreach($wire['headers'] as $line){$parts=explode(': ',$line,2);
        if(count($parts)===2)$headers[$parts[0]]=$parts[1];}
    ok(($headers['X-SIF-Actor-Roles']??null)==='SECRETARIA',
        'roles deduplicated before HMAC');
    $canonical=implode("\n",['POST','/api/discount-sensitive/projection.php',
        $headers['X-SIF-Timestamp']??'',$headers['X-SIF-Request-Id']??'',
        'secretary','SECRETARIA',hash('sha256',$wire['body'])]);
    ok(hash_equals(hash_hmac('sha256',$canonical,$key),
        (string)($headers['X-SIF-Signature']??'')),
        'HMAC matches the server canonical request contract');
    blocked(422,fn()=>$client->prepare('secretary',['SECRETARIA'],'inspect',
        UUID,REQUEST,str_repeat('p',20)),'proof prohibited on inspection');
    foreach(["\0","\r","\n"] as $control){
        blocked(422,fn()=>$client->prepare('secretary',['SECRETARIA'],
            'acknowledge',UUID,REQUEST,str_repeat('p',20).$control),
            'reject consent control byte '.ord($control));
    }
    $csrf=str_repeat('a',64);
    ok(UC020bSecretaryProjectionGate::payload(['action'=>'inspect',
        'csrfToken'=>$csrf,'uuid_validation'=>UUID,'request_id'=>REQUEST])===$body,
        'Secretary and HMAC payloads share the same allowlist');
    blocked(422,fn()=>UC020bSecretaryProjectionGate::payload(['action'=>'inspect',
        'csrfToken'=>$csrf,'uuid_validation'=>UUID,'request_id'=>REQUEST,'price'=>'0.01']),
        'browser cannot supply a price');
    $result=UC020bSecretaryProjectionGate::publicResult('inspect',[
        'status'=>'QUOTE_PREVIEW','uuid_validation'=>UUID,
        'payment_enabled'=>false,'proposed_net'=>'80.00',
        'quote_revision'=>'rev1','requires_reconfirmation'=>true,
        'commercial_applied'=>false,'internal_reason'=>'PRIVATE'
    ],UUID);
    ok(($result['proposed_net']??null)==='80.00'&&!isset($result['internal_reason']),
        'internal reason never leaves projected price response');
    $pending=['status'=>'WAITING_RECONFIRMATION',
        'uuid_validation'=>UUID,'request_id'=>REQUEST,'payment_enabled'=>false,
        'idempotency_reused'=>false,'web_applied'=>false,'requires_reconfirmation'=>true];
    ok(UC020bSecretaryProjectionGate::publicResult('prepare',$pending,UUID,REQUEST)['status']
        ==='WAITING_RECONFIRMATION','matching pending request accepted');
    blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('prepare',$pending,UUID),
        'pending response without expected business id rejected');
    blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('prepare',$pending,UUID,'other:request:01'),
        'cross-business pending response rejected');
    $ready=$pending;$ready['status']='READY_FOR_WEB';$ready['idempotency_reused']=true;
    ok(UC020bSecretaryProjectionGate::publicResult('prepare',$ready,UUID,REQUEST)['status']
        ==='READY_FOR_WEB','server-confirmed replay accepted for same ID');
    $invalid=$ready;$invalid['idempotency_reused']=false;
    blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('prepare',$invalid,UUID,REQUEST),
        'unconfirmed READY without true replay blocked');
    unset($ready['requires_reconfirmation']);
    ok(UC020bSecretaryProjectionGate::publicResult('acknowledge',$ready,UUID,REQUEST)['status']
        ==='READY_FOR_WEB','acknowledge bound to same journal accepted');
    $wrong=$ready;$wrong['request_id']='other:request:01';
    blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('acknowledge',$wrong,UUID,REQUEST),
        'acknowledge response from other business journal rejected');

    $bound=['request_id'=>REQUEST,'uuid_validation'=>UUID,'payment_enabled'=>false,
        'status'=>'APPROVED_AMOUNT_BOUND','commercial_applied'=>false,'idempotency_reused'=>false,
        'amount'=>'20.00','private_cause'=>'PRIVATE'];
    $safe=UC020bSecretaryProjectionGate::publicResult('bind-approved-amount',$bound,UUID,REQUEST);
    ok($safe['status']==='APPROVED_AMOUNT_BOUND'&&!isset($safe['amount'])&&!isset($safe['private_cause']),
        'bound amount response does not forward private or unneeded fields');
    foreach([['request_id'=>'foreign:request:99'],['uuid_validation'=>null],['commercial_applied'=>true],['idempotency_reused'=>'true']] as $changes){
        $bad=array_replace($bound,$changes);
        blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('bind-approved-amount',$bad,UUID,REQUEST),
            'unconfirmed amount binding cannot become a public success');
    }
    $bindPost=['action'=>'bind-approved-amount','csrfToken'=>$csrf,'uuid_validation'=>UUID,'request_id'=>REQUEST];
    ok(UC020bSecretaryProjectionGate::payload($bindPost)['action']==='bind-approved-amount','binder action accepts only identity and CSRF');
    $bindPost['amount']='0.01';
    blocked(422,fn()=>UC020bSecretaryProjectionGate::payload($bindPost),'binder amount never comes from browser');
    foreach(['complete','reconcile','reconcile-notification'] as $action){
        $reply=['request_id'=>REQUEST,'uuid_validation'=>UUID,'payment_enabled'=>false,'status'=>$action==='reconcile-notification'?'NOTIFICATION_RECORDED':'DONE',
            'idempotency_reused'=>true,'web_applied'=>true,'notification_recorded'=>true,'notification_delivery_performed'=>false];
        ok(UC020bSecretaryProjectionGate::publicResult($action,$reply,UUID,REQUEST)['request_id']===REQUEST,'committed response echoes verified business request');
        foreach([null,'other:business:99'] as $id){
            $wrong=$reply;$wrong['request_id']=$id;
            blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult($action,$wrong,UUID,REQUEST),'committed phase rejects foreign or missing business request');
        }
        blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult($action,$reply,UUID),'committed response requires expected request');
    }
    $reply=['request_id'=>REQUEST,'payment_enabled'=>false,'status'=>'NOTIFICATION_RECORDED','notification_recorded'=>true,'notification_delivery_performed'=>false];
    blocked(409,fn()=>UC020bSecretaryProjectionGate::publicResult('reconcile-notification',$reply,UUID,REQUEST),'notification recovery requires explicit verified case binding');
} finally {
    foreach($prior as $key=>$value)putenv($value===false?$key:$key.'='.$value);
}
echo 'UC020b projection transport: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail===0?0:1);
