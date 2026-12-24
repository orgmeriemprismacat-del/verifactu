<?php

declare(strict_types=1);

/** Real HMAC prepare + unchanged AJAX and credit ACL, isolated session/transport fixtures. */
require_once dirname(__DIR__).'/SifInternalLateDiscountCreditClient.php';

$checks=0;
$ok=static function(bool $condition,string $reason)use(&$checks):void {
    if(!$condition)throw new RuntimeException('UC090 credit recovery: '.$reason);
    ++$checks;
};
$deny=static function(callable $call,string $reason)use($ok):void {
    try{$call();}catch(InvalidArgumentException|RuntimeException $e){$ok(true,$reason);return;}
    throw new RuntimeException('Expected rejection: '.$reason);
};
$case='UC090-CASE-RECOVERY';
$business='11111111-1111-4111-8111-111111111111';
$credit='22222222-2222-4222-8222-222222222222';
$holder='Titular verificat';
$csrf=str_repeat('a',64);
$secret=str_repeat('s',64);
$payload=['action'=>'status','case_id'=>$case,'holder_name'=>$holder,'request_id'=>$business];
putenv('SIF_ENV=development');
$client=new SifInternalLateDiscountCreditClient('staff-credit-test',$secret);
$signed=$client->prepare('secretaria',['SECRETARIA'],$payload);
$body=json_decode($signed['body'],true,16,JSON_THROW_ON_ERROR);
$ok($body===$payload,'status uses exact original business request');
$headers=[];
foreach($signed['headers'] as $line){[$name,$value]=explode(': ',$line,2);$headers[$name]=$value;}
$expected=hash_hmac('sha256',implode("\n",['POST','/api/late-discount/settle-credit.php',
    $headers['X-SIF-Timestamp'],$headers['X-SIF-Request-Id'],'secretaria','SECRETARIA',
    hash('sha256',$signed['body'])]),$secret);
$ok(hash_equals($expected,$headers['X-SIF-Signature']),'real HMAC covers status and stable request');
$ok($headers['X-SIF-Request-Id']!==$business,'transport nonce is not the monetary idempotency key');
$ok(!isset($body['confirmed'],$body['expected_fingerprint'],$body['amount']),
    'status has no write confirmation or economic facts');
foreach(['preview','confirm'] as $action){
    $p=['action'=>$action,'case_id'=>$case,'holder_name'=>$holder];
    if($action==='confirm')$p+=['request_id'=>$business,'expected_fingerprint'=>str_repeat('b',64)];
    $ok(json_decode($client->prepare('secretaria',['SECRETARIA'],$p)['body'],true)===$p,
        'existing '.$action.' unchanged');
}
$deny(fn()=>$client->prepare('secretaria',[],$payload),'empty staff role denied');
$deny(fn()=>$client->prepare('secretaria',['bad-role'],$payload),'malformed staff role denied');
$deny(fn()=>$client->prepare('secretaria',['SECRETARIA'],['action'=>'refund']),
    'unrelated command still rejected');

$root=sys_get_temp_dir().'/uc090-credit-recovery-'.bin2hex(random_bytes(8));
if(!mkdir($root.'/app/ajax',0700,true)||!mkdir($root.'/app/inc',0700)||!mkdir($root.'/sessions',0700)){
    throw new RuntimeException('Cannot create isolated test workspace.');
}
$write=static function(string $path,string $bytes):void{
    if(file_put_contents($path,$bytes)!==strlen($bytes))throw new RuntimeException('Fixture write failed.');
};
$remove=static function(string $dir)use(&$remove):void{
    foreach(new FilesystemIterator($dir) as $entry){
        if($entry->isDir()&&!$entry->isLink())$remove($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
};
try {
    foreach(['ajax/uc090-liquidacio-saldo.php','UC090SecretaryCreditAccess.php'] as $path){
        if(!copy(dirname(__DIR__).'/app/'.$path,$root.'/app/'.$path))throw new RuntimeException('Source copy failed.');
        $ok(hash_file('sha256',dirname(__DIR__).'/app/'.$path)===hash_file('sha256',$root.'/app/'.$path),
            'fixture executes byte-identical '.$path);
    }
    $write($root.'/app/inc/comprovarSessio.php',"<?php \$configOk=\$GLOBALS['fixture']['session_ok']??true;\n");
    $write($root.'/app/UC090SecretaryApprovalAccess.php', <<<'STUB'
<?php
final class UC090SecretaryApprovalAccess {
    public static function actor(bool $verified):array {
        if(!$verified)throw new RuntimeException('SESSION_REQUIRED',401);
        return ['secretaria',$GLOBALS['fixture']['roles']??['SECRETARIA']];
    }
}
STUB);
    $write($root.'/app/SifInternalLateDiscountCreditClient.php', <<<'STUB'
<?php
final class SifInternalLateDiscountCreditClient {
    public function __construct(string $key,string $secret){}
    public function call(string $actor,array $roles,array $payload):array {
        $GLOBALS['calls'][]=$payload;
        if($GLOBALS['fixture']['throw_transport']??false)throw new RuntimeException('ACK_UNKNOWN',503);
        return $GLOBALS['fixture']['response'];
    }
}
STUB);
    $write($root.'/runner.php', <<<'RUNNER'
<?php
declare(strict_types=1);
set_error_handler(static function(int $severity,string $message,string $file,int $line):never {
    throw new ErrorException($message,0,$severity,$file,$line);
});
$fixture=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$GLOBALS['fixture']=$fixture;$GLOBALS['calls']=[];
putenv('SIF_ENV=development');
putenv('SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED='.($fixture['enabled']??'1'));
putenv('SIF_UC090_CREDIT_SETTLEMENT_SECRETARY_ROLES=SECRETARIA');
ini_set('session.use_cookies','0');ini_set('session.cache_limiter','');
session_save_path(__DIR__.'/sessions');session_start();
$_SESSION=$fixture['session'];$_POST=$fixture['post'];
$_SERVER['REQUEST_METHOD']=$fixture['method']??'POST';
http_response_code(200);ob_start();
require __DIR__.'/app/ajax/uc090-liquidacio-saldo.php';
$body=ob_get_clean();session_write_close();
echo json_encode(['http'=>http_response_code(),'body'=>json_decode($body,true,32,JSON_THROW_ON_ERROR),
    'calls'=>$GLOBALS['calls']],JSON_THROW_ON_ERROR);
RUNNER);
    $terminal=['case_id'=>$case,'financial_effect_authorized'=>false,
        'status'=>'CANONICAL_EFFECTS_RECORDED','choice'=>'CREDIT_BALANCE',
        'amount_cents'=>2000,'result_uuids'=>[$credit],'idempotency_reused'=>true];
    $post=$payload+['csrf'=>$csrf];
    $base=['post'=>$post,'session'=>['csrf_uc090_credit'=>$csrf],'response'=>$terminal];
    $run=static function(array $fixture)use($root):array{
        $pipes=[];
        $process=proc_open([PHP_BINARY,'-d','display_errors=stderr','-d','error_reporting=32767',
            $root.'/runner.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Cannot start PHP fixture.');
        fwrite($pipes[0],json_encode($fixture,JSON_THROW_ON_ERROR));fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        $exit=proc_close($process);
        if($exit!==0||$stderr!=='')throw new RuntimeException('Fixture execution failed: '.$stderr);
        return json_decode($stdout,true,32,JSON_THROW_ON_ERROR);
    };
    $result=$run($base);
    $ok($result['http']===200&&$result['body']['ok']===true,'terminal status recovery reaches SIF');
    $ok($result['calls']===[$payload],'AJAX sends ONLY status with the original UUID');
    $ok($result['body']['result']['credit_uuid']===$credit,'returns existing credit, not a new movement');
    $ok($result['body']['result']['idempotency_reused']===true,'exact recovery acknowledged');
    $pending=$base;
    $pending['response']=['case_id'=>$case,'financial_effect_authorized'=>false,
        'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT','choice'=>'CREDIT_BALANCE','credit_recorded'=>false];
    $result=$run($pending);
    $ok($result['http']===200&&$result['body']['result']['credit_recorded']===false,
        'pending status does not claim a credit exists');
    $ok($result['calls']===[$payload],'pending status never becomes confirm');
    $blocked=static function(array $fixture,int $http,string $name)use($run,$ok):void{
        $r=$run($fixture);
        $ok($r['http']===$http&&$r['body']['ok']===false&&$r['calls']===[],$name);
    };
    $bad=$base;$bad['post']['csrf']='bad';$blocked($bad,403,'CSRF remains mandatory');
    $bad=$base;$bad['session_ok']=false;$blocked($bad,401,'authenticated session remains mandatory');
    $bad=$base;$bad['roles']=['READER'];$blocked($bad,403,'monetary staff role remains mandatory');
    $bad=$base;$bad['enabled']='0';$blocked($bad,503,'disabled route does not call SIF');
    $bad=$base;$bad['method']='GET';$blocked($bad,405,'recovery still requires POST');
    $bad=$base;unset($bad['post']['request_id']);$blocked($bad,422,'missing business request rejected');
    $bad=$base;$bad['post']['request_id']='bad';$blocked($bad,422,'malformed business request rejected');
    foreach(['amount'=>'20.00','confirmed'=>'1','expected_fingerprint'=>str_repeat('b',64)] as $key=>$value){
        $bad=$base;$bad['post'][$key]=$value;$blocked($bad,422,'status rejects '.$key);
    }
    $bad=$base;$bad['post']['action']='confirm';$bad['post']['confirmed']='1';
    $blocked($bad,409,'confirm still requires a fresh server preview');
    foreach([
        ['case_id'=>'UC090-OTHER-CASE'],['financial_effect_authorized'=>true],
        ['choice'=>'REFUND'],['result_uuids'=>[]],['result_uuids'=>['key'=>$credit]],
        ['result_uuids'=>['not-a-uuid']],['amount_cents'=>-1],
    ] as $mutation){
        $bad=$base;$bad['response']=array_replace($terminal,$mutation);$r=$run($bad);
        $ok($r['http']===503&&$r['body']['ok']===false&&$r['calls']===[$payload],
            'terminal ACK mismatch rejected: '.array_key_first($mutation));
    }
    $uncertain=$base;$uncertain['throw_transport']=true;$r=$run($uncertain);
    $ok($r['http']===503&&$r['calls']===[$payload],'uncertain read never retries or switches to confirm');
    $confirm=$base;$confirm['post']['action']='confirm';$confirm['post']['confirmed']='1';
    $fingerprint=str_repeat('b',64);
    $confirm['session']['uc090_credit_displayed_preview']=[
        'source_hash'=>hash('sha256',json_encode(['secretaria',$case,$holder],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)),
        'fingerprint'=>$fingerprint,'at'=>time(),
    ];
    $r=$run($confirm);
    $ok($r['http']===200&&$r['calls']===[[
        'action'=>'confirm','case_id'=>$case,'holder_name'=>$holder,
        'request_id'=>$business,'expected_fingerprint'=>$fingerprint]],
        'explicit confirmation still uses original preview and request');
} finally {
    $remove($root);
}
echo "$checks PASS / 0 FAIL\n";
