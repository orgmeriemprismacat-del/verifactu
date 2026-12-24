<?php

declare(strict_types=1);

/** Execute byte-identical bridges against isolated session/SIF doubles. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) exit(2);
$fixture = sys_get_temp_dir() . '/uc049-bridge-scopes-' . bin2hex(random_bytes(10));
if (!mkdir($fixture . '/ajax/alumnes', 0700, true)) exit(2);
$sources = ['sifUc049QaStatus.php', 'sifUc049QaCancel.php',
    'sifUc049InvoiceStatus.php', 'sifUc049InvoiceCancel.php'];
foreach ($sources as $source) {
    $bytes = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/' . $source);
    if (!is_string($bytes) || file_put_contents($fixture . '/ajax/alumnes/' . $source, $bytes) !== strlen($bytes)) exit(2);
}
$doubles = [
    'LegacyInvoiceReadContext.php' => <<<'PHP'
<?php
final class LegacyInvoiceReadContext {
    public static function open(): array { $GLOBALS['calls'][]='session'; return [new stdClass(),new stdClass()]; }
    public static function persist($user,$intranet): void { $GLOBALS['calls'][]='persist'; }
}
PHP,
    'LegacyInvoiceMutationAuthorization.php' => <<<'PHP'
<?php
final class LegacyInvoiceMutationAuthorization {
    public static function assertSameOrigin(): void { $GLOBALS['calls'][]='origin'; }
}
PHP,
    'SifAuthenticatedActor.php' => "<?php\nfinal class SifAuthenticatedActor {}\n",
    'SifRectificationAccess.php' => <<<'PHP'
<?php
final class SifRectificationAccess {
    public static function resolve($user,$intranet): array {
        $GLOBALS['calls'][]='actor';
        return ['actor_id'=>'operator-test','roles'=>['FACTURACIO']];
    }
    public static function assertCsrf(array $server): void {
        $GLOBALS['calls'][]='csrf';
        if (getenv('UC049_TEST_DENY_CSRF')==='1') throw new RuntimeException('invalid test csrf',403);
    }
}
PHP,
    'SifInternalApiClient.php' => <<<'PHP'
<?php
final class SifInternalApiClient {
    private function result(string $method,string $actor,array $roles,string $command): array {
        $GLOBALS['calls'][]=$method;
        if ($actor!=='operator-test'||$roles!==['FACTURACIO']||$command!=='12345678-1234-4234-8234-123456789012') {
            throw new RuntimeException('incorrect signed command',502);
        }
        return json_decode((string)getenv('UC049_TEST_RESPONSE'),true,32,JSON_THROW_ON_ERROR);
    }
    public function readUc049DevInvoiceQaStatus(string $actor,array $roles,string $command): array {
        return $this->result('status:qa',$actor,$roles,$command);
    }
    public function readUc049InvoiceMailStatus(string $actor,array $roles,string $command): array {
        return $this->result('status:fiscal',$actor,$roles,$command);
    }
    public function cancelUc049DevInvoiceQa(string $actor,array $roles,string $command): array {
        return $this->result('cancel:qa',$actor,$roles,$command);
    }
    public function cancelUc049InvoiceMail(string $actor,array $roles,string $command): array {
        return $this->result('cancel:fiscal',$actor,$roles,$command);
    }
}
PHP,
];
foreach ($doubles as $file => $source) file_put_contents($fixture . '/' . $file, $source);
$driver = <<<'PHP'
$_SERVER['REQUEST_METHOD']='POST';
$_SERVER['CONTENT_TYPE']='application/json';
$GLOBALS['calls']=[];
final class Uc049BridgeTestInput {
    public $context;
    private int $offset=0;
    public function stream_open(string $path,string $mode,int $options,?string &$opened): bool {return $path==='php://input';}
    public function stream_read(int $count): string {
        $bytes=substr((string)getenv('UC049_TEST_INPUT'),$this->offset,$count);$this->offset+=strlen($bytes);return $bytes;
    }
    public function stream_eof(): bool {return $this->offset>=strlen((string)getenv('UC049_TEST_INPUT'));}
    public function stream_seek(int $offset,int $whence=SEEK_SET): bool {if($whence!==SEEK_SET||$offset<0)return false;$this->offset=$offset;return true;}
    public function stream_tell(): int {return $this->offset;}
    public function stream_stat(): array {return [];}
}
if(!stream_wrapper_unregister('php')||!stream_wrapper_register('php',Uc049BridgeTestInput::class))exit(3);
ob_start();require getenv('UC049_TEST_ENDPOINT');$body=ob_get_clean();
echo json_encode(['http'=>http_response_code(),'body'=>$body,'calls'=>$GLOBALS['calls']],JSON_THROW_ON_ERROR);
PHP;
$command = '12345678-1234-4234-8234-123456789012';
$uuid = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$cases = [];
foreach (['qa', 'fiscal'] as $variant) {
    $fiscal = $variant === 'fiscal';
    $scope = $fiscal ? 'CONFIRMED_FISCAL_CONTACT' : 'DEV_QA_REDIRECT_ONLY';
    foreach (['status', 'cancel'] as $operation) {
        $file = 'sifUc049' . ($fiscal ? 'Invoice' : 'Qa') . ucfirst($operation) . '.php';
        $input = ['command_id' => $command];
        if ($operation === 'cancel') $input['confirmation'] = $fiscal
            ? 'CANCEL_UNSENT_FISCAL_INVOICE' : 'CANCEL_UNSENT_DEV_QA';
        $response = ['_http_status'=>200,'ok'=>true,'uuid_notification'=>$uuid,
            'recipient_scope'=>$scope,'real_recipient_authorized'=>$fiscal,
            'status'=>$operation === 'status' ? 'SENT' : 'CANCELLED'];
        if ($operation === 'status') $response['smtp_accepted'] = true;
        else $response['idempotency_reused'] = false;
        $expectedMethod = $operation . ':' . $variant;
        $cases[] = [$file,$input,$response,200,false,$expectedMethod,$scope,$file.' valid scoped response'];
        $cases[] = [$file,$input,array_replace($response,['recipient_scope'=>$fiscal?'DEV_QA_REDIRECT_ONLY':'CONFIRMED_FISCAL_CONTACT']),
            502,false,$expectedMethod,$scope,$file.' refuses response from other scope'];
        $cases[] = [$file,$input,array_replace($response,['real_recipient_authorized'=>!$fiscal]),
            502,false,$expectedMethod,$scope,$file.' refuses recipient authorization mismatch'];
        $cases[] = [$file,$input,array_replace($response,['status'=>'UNRECOGNIZED']),
            502,false,$expectedMethod,$scope,$file.' refuses unknown state'];
        $cases[] = [$file,$input,array_replace($response,['uuid_notification'=>'not-a-uuid']),
            502,false,$expectedMethod,$scope,$file.' refuses malformed notification'];
        $cases[] = [$file,$input+['scope'=>$scope],$response,422,false,null,$scope,$file.' rejects scope from browser'];
        $cases[] = [$file,$input,$response,403,true,null,$scope,$file.' checks CSRF before signing'];
        if ($operation === 'status') {
            $cases[] = [$file,$input,array_replace($response,['smtp_accepted'=>false]),
                502,false,$expectedMethod,$scope,$file.' cannot announce SENT without SMTP acceptance'];
            $cases[] = [$file,$input,array_replace($response,['smtp_accepted'=>'true']),
                502,false,$expectedMethod,$scope,$file.' rejects string acceptance'];
        } else {
            $other = $fiscal ? 'CANCEL_UNSENT_DEV_QA' : 'CANCEL_UNSENT_FISCAL_INVOICE';
            $cases[] = [$file,array_replace($input,['confirmation'=>$other]),$response,
                422,false,null,$scope,$file.' confirmation cannot cross scopes'];
            $cases[] = [$file,$input,array_replace($response,['idempotency_reused'=>'false']),
                502,false,$expectedMethod,$scope,$file.' requires real replay boolean'];
        }
    }
}
$passed = 0; $failed = 0;
try {
    foreach ($cases as [$file,$input,$response,$http,$deny,$method,$scope,$label]) {
        $pipes=[];
        $proc=proc_open([PHP_BINARY,'-r',$driver],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,[
                'UC049_TEST_ENDPOINT'=>$fixture.'/ajax/alumnes/'.$file,
                'UC049_TEST_INPUT'=>json_encode($input,JSON_THROW_ON_ERROR),
                'UC049_TEST_RESPONSE'=>json_encode($response,JSON_THROW_ON_ERROR),
                'UC049_TEST_DENY_CSRF'=>$deny?'1':'0',
            ]);
        if(!is_resource($proc))exit(2);
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($proc);
        $r=json_decode((string)$stdout,true);
        $body=is_array($r)?json_decode((string)($r['body']??''),true):null;
        $calls=$r['calls']??[];
        $signed=array_values(array_filter($calls,static fn($call)=>str_contains($call,':')));
        $ok=$exit===0&&$stderr===''&&($r['http']??null)===$http&&is_array($body)
            &&$signed===($method===null?[]:[$method])
            &&array_slice($calls,0,4)===['session','origin','actor','csrf'];
        if($http===200)$ok=$ok&&($body['ok']??null)===true&&($body['recipient_scope']??null)===$scope;
        else $ok=$ok&&($body['ok']??null)===false;
        if($ok){++$passed;echo "PASS $label\n";}
        else{++$failed;fwrite(STDERR,"FAIL $label (exit=$exit expected=$http)\n");}
    }
} finally {
    foreach($sources as $file)unlink($fixture.'/ajax/alumnes/'.$file);
    foreach(array_keys($doubles) as $file)unlink($fixture.'/'.$file);
    rmdir($fixture.'/ajax/alumnes');rmdir($fixture.'/ajax');rmdir($fixture);
}
echo "UC049 scoped status/cancel bridges: $passed PASS / $failed FAIL (synthetic identity and SIF only)\n";
exit($failed===0?0:1);
