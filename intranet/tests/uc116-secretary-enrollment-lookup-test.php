<?php
declare(strict_types=1);

/** Real HTTP handler; only session and remote IO boundaries are fixture files. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$fixture=sys_get_temp_dir().'/uc116-enrollment-lookup-'.bin2hex(random_bytes(8));
$app=$fixture.'/app';
if(!mkdir($app.'/ajax',0700,true)||!mkdir($app.'/inc',0700,true))
    throw new RuntimeException('Cannot create isolated lookup fixture');
$checks=0;
$check=static function(bool $condition,string $message)use(&$checks):void {
    ++$checks;
    if(!$condition)throw new RuntimeException($message);
};
$stubs=[
    'UC116SecretaryAccess.php'=><<<'PHP'
<?php
final class UC116SecretaryAccess {
    public static function assertEnabled():void {
        $GLOBALS['lookup_events'][]='enabled';
        if(!$GLOBALS['lookup_enabled'])throw new RuntimeException('Fixture disabled',503);
    }
    public static function actor(bool $rechecked,string $permission):array {
        $GLOBALS['lookup_events'][]='actor:'.$permission;
        if(!$rechecked)throw new RuntimeException('Fixture session invalid',401);
        if(!$GLOBALS['lookup_can_read'])throw new RuntimeException('Fixture read denied',403);
        if($permission!=='READ')throw new RuntimeException('Lookup unexpectedly requested writes',403);
        return ['fixture-secretary',['INTRANET_DISCOUNTS_READ_GRANTED']];
    }
    public static function assertCsrf(mixed $value):void {
        $GLOBALS['lookup_events'][]='csrf';
        if($value!=='fixture-uc116-csrf')throw new RuntimeException('Fixture CSRF invalid',403);
    }
    public static function validation(mixed $value):string {
        if(!is_string($value)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$value))
            throw new RuntimeException('Fixture invalid validation',422);
        return $value;
    }
}
PHP,
    'SifInternalDiscountEvidenceQueueClient.php'=><<<'PHP'
<?php
final class SifInternalDiscountEvidenceQueueClient {
    public function __construct(string $environment,string $key,string $secret) {}
    public function lookup(string $actor,array $roles,int $id):array {
        $GLOBALS['lookup_calls'][]=[$actor,$roles,$id];
        if($GLOBALS['lookup_upstream_error']!==null)
            throw new RuntimeException('Sensitive upstream detail must not leak',$GLOBALS['lookup_upstream_error']);
        return $GLOBALS['lookup_upstream'];
    }
    public function call(string $actor,array $roles,?string $after):array {
        $GLOBALS['lookup_list_calls'][]=[$actor,$roles,$after];
        return ['entries'=>[],'has_more'=>false,'next_after'=>null];
    }
}
PHP,
];
$env=[];
foreach(['SIF_ENV'=>'development','SIF_INTERNAL_API_KEY_ID'=>'fixture-key',
    'SIF_INTERNAL_API_SECRET'=>str_repeat('fixture-only-',3)] as $name=>$value) {
    $env[$name]=getenv($name);putenv($name.'='.$value);
}
$priorPost=$_POST;
$priorServer=$_SERVER;
$priorStatus=http_response_code();
$uuid='123e4567-e89b-42d3-a456-426614174000';
$request=['action'=>'lookup','csrf'=>'fixture-uc116-csrf','idInsc'=>'77'];
try {
    if(!copy(dirname(__DIR__).'/app/ajax/uc116-justificants.php',$app.'/ajax/uc116-justificants.php'))
        throw new RuntimeException('Missing real UC116 handler');
    foreach($stubs as $name=>$source)file_put_contents($app.'/'.$name,$source);
    file_put_contents($app.'/inc/comprovarSessio.php','<?php $configOk=$GLOBALS["lookup_session_rechecked"];');
    $run=static function(array $post,array $settings=[],string $method='POST')use($app,$uuid):array {
        $GLOBALS['lookup_enabled']=$settings['enabled']??true;
        $GLOBALS['lookup_session_rechecked']=$settings['session']??true;
        $GLOBALS['lookup_can_read']=$settings['read']??true;
        $GLOBALS['lookup_upstream']=$settings['upstream']??['uuid_validation'=>$uuid,'id_insc'=>77];
        $GLOBALS['lookup_upstream_error']=$settings['upstream_error']??null;
        $GLOBALS['lookup_calls']=[];
        $GLOBALS['lookup_list_calls']=[];
        $GLOBALS['lookup_events']=[];
        $_POST=$post;
        $_SERVER['REQUEST_METHOD']=$method;
        http_response_code(200);
        ob_start();
        try {include $app.'/ajax/uc116-justificants.php';}
        finally {$raw=(string)ob_get_clean();}
        return ['status'=>http_response_code(),'data'=>json_decode($raw,true,16,JSON_THROW_ON_ERROR),
            'raw'=>$raw,'calls'=>$GLOBALS['lookup_calls'],'lists'=>$GLOBALS['lookup_list_calls'],
            'events'=>$GLOBALS['lookup_events']];
    };
    $result=$run($request);
    $check($result['status']===200&&$result['data']===['ok'=>true,'lookup'=>['id_insc'=>77,'uuid_validation'=>$uuid]],
        'Public success contains only exact requested enrollment and validation UUID');
    $check($result['events']===['enabled','actor:READ','csrf'],'Lookup rechecks session READ and dedicated CSRF before IO');
    $check($result['calls']===[['fixture-secretary',['INTRANET_DISCOUNTS_READ_GRANTED'],77]],
        'Handler passes a canonical integer and the current actor to the signed client');
    $check($result['lists']===[],'Lookup does not list other cases');

    $result=$run($request,['upstream'=>['uuid_validation'=>$uuid,'id_insc'=>77,
        'content_base64'=>'SECRET_BYTES','subject_party_key'=>'SECRET_SUBJECT','name'=>'SECRET_NAME']]);
    $check($result['data']===['ok'=>true,'lookup'=>['id_insc'=>77,'uuid_validation'=>$uuid]],
        'Public handler independently removes upstream metadata and bytes');

    foreach([
        'different enrollment'=>['uuid_validation'=>$uuid,'id_insc'=>78],
        'untyped enrollment'=>['uuid_validation'=>$uuid,'id_insc'=>'77'],
        'missing enrollment'=>['uuid_validation'=>$uuid],
        'missing UUID'=>['id_insc'=>77],
        'invalid UUID'=>['uuid_validation'=>'SECRET_INVALID_UUID','id_insc'=>77],
        'uppercase UUID'=>['uuid_validation'=>strtoupper($uuid),'id_insc'=>77],
        'nonstring UUID'=>['uuid_validation'=>[$uuid],'id_insc'=>77],
    ] as $description=>$upstream) {
        $result=$run($request,['upstream'=>$upstream]);
        $check($result['status']===503&&$result['data']===['ok'=>false,'status'=>'REVIEW_REQUIRED'],
            $description.' cannot produce a misleading or leaking public success');
    }
    foreach(['0','-1','077','1.0','1e2',' 77','77 ',"77\n",'2147483648','9999999999999','',[],77,null] as $badId) {
        $result=$run(array_replace($request,['idInsc'=>$badId]));
        $check($result['status']===422&&$result['calls']===[],'Malformed enrollment fails before upstream lookup');
    }
    $result=$run($request+['uuid_validation'=>$uuid]);
    $check($result['status']===422&&$result['calls']===[],'Lookup cannot be redirected with an additional UUID field');
    $result=$run(['action'=>'lookup','csrf'=>'fixture-uc116-csrf']);
    $check($result['status']===422&&$result['calls']===[],'Missing enrollment fails before upstream lookup');
    $result=$run(array_replace($request,['csrf'=>'another-channel-token']));
    $check($result['status']===403&&$result['calls']===[],'Another channel CSRF token cannot be reused');
    $result=$run($request,['session'=>false]);
    $check($result['status']===401&&$result['calls']===[],'An unrechecked session cannot query private mappings');
    $result=$run($request,['read'=>false]);
    $check($result['status']===403&&$result['calls']===[],'Revoked section READ cannot query private mappings');
    $result=$run($request,['enabled'=>false]);
    $check($result['status']===503&&$result['calls']===[],'Disabled documentary channel remains closed');
    $result=$run($request,[],'GET');
    $check($result['status']===405&&$result['calls']===[]&&$result['events']===[],
        'GET never enters session or upstream lookup');
    foreach([401,403,409,422,503] as $status) {
        $result=$run($request,['upstream_error'=>$status]);
        $check($result['status']===$status&&$result['data']===['ok'=>false,'status'=>'REVIEW_REQUIRED'],
            'Upstream '.$status.' remains generic without sensitive detail');
    }
    $result=$run(['action'=>'list','csrf'=>'fixture-uc116-csrf','after'=>$uuid]);
    $check($result['status']===200&&$result['data']===['ok'=>true,
        'queue'=>['entries'=>[],'has_more'=>false,'next_after'=>null]],'Existing queue envelope is unchanged');
    $check($result['calls']===[]&&$result['lists']===[['fixture-secretary',['INTRANET_DISCOUNTS_READ_GRANTED'],$uuid]],
        'Existing list cursor and signed actor remain unchanged');
} finally {
    foreach($env as $name=>$value)putenv($value===false?$name:$name.'='.$value);
    $_POST=$priorPost;$_SERVER=$priorServer;
    if(is_int($priorStatus))http_response_code($priorStatus);
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach($files as $entry) {
        if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());
    }
    rmdir($fixture);
}
echo "uc116-secretary-enrollment-lookup: {$checks} checks OK\n";
