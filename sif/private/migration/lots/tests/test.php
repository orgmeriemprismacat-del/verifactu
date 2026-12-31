<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require __DIR__.'/../bootstrap.php';
function expectLot(bool $v):void{if(!$v)throw new Exception('Failed');}
function stopLot(callable $f):void{
    try{$f();}catch(DomainException){return;}
    throw new Exception('Expected rejection');
}
$c=['environment'=>'development','scope'=>'DEV','run'=>'unit-123456789','size'=>2,'interval'=>60,'margin_percent'=>25,'reserve_minutes'=>30,
    'user'=>'admin','password_hash'=>password_hash(str_repeat('x',24),PASSWORD_BCRYPT,['cost'=>4])];
$server=['HTTPS'=>'on','HTTP_HOST'=>'pay-dev.prisma.cat','PHP_AUTH_USER'=>'admin','PHP_AUTH_PW'=>str_repeat('x',24)];
expectLot(lotAccess($c,$server,false));
foreach(['HTTPS'=>'off','HTTP_HOST'=>'pay.prisma.cat','PHP_AUTH_PW'=>'bad','QUERY_STRING'=>'a=1'] as $k=>$v)
    expectLot(!lotAccess($c,[$k=>$v]+$server,false));
expectLot(!lotAccess($c,$server,true));
// PHP-FPM native and forwarded Basic must identify the same authenticated operator.
$origin=['HTTPS'=>'on','HTTP_HOST'=>'pay-dev.prisma.cat','REQUEST_METHOD'=>'GET'];
$correct='Basic '.base64_encode('admin:'.str_repeat('x',24));
$wrong='Basic '.base64_encode('admin:'.str_repeat('y',24));
foreach([
    ['PHP_AUTH_USER'=>'admin','PHP_AUTH_PW'=>str_repeat('x',24)],
    ['HTTP_AUTHORIZATION'=>$correct],
    ['REDIRECT_HTTP_AUTHORIZATION'=>$correct],
    ['HTTP_AUTHORIZATION'=>$correct,'REDIRECT_HTTP_AUTHORIZATION'=>$correct],
    ['HTTP_AUTHORIZATION'=>$correct,'PHP_AUTH_USER'=>'admin','PHP_AUTH_PW'=>str_repeat('x',24)],
    ['HTTP_AUTHORIZATION'=>$correct,'PHP_AUTH_USER'=>'admin'],
] as $headers){
    expectLot(lotAccess($c,lotNormalizeBasic($headers+$origin),false));
}
foreach([
    ['HTTP_AUTHORIZATION'=>$wrong],
    ['HTTP_AUTHORIZATION'=>$correct,'REDIRECT_HTTP_AUTHORIZATION'=>$wrong],
    ['HTTP_AUTHORIZATION'=>$correct,'PHP_AUTH_USER'=>'wrong'],
    ['HTTP_AUTHORIZATION'=>$correct,'PHP_AUTH_PW'=>'wrong'],
    ['HTTP_AUTHORIZATION'=>'Basic invalid!'],
    ['HTTP_AUTHORIZATION'=>'Bearer '.str_repeat('x',24)],
    ['HTTP_AUTHORIZATION'=>'Basic '.base64_encode('admin')],
    ['HTTP_AUTHORIZATION'=>'Basic '.base64_encode("admin:".str_repeat('x',24)."\n")],
    ['HTTP_AUTHORIZATION'=>$correct,'HTTP_HOST'=>'web-dev.prisma.cat'],
    ['HTTP_AUTHORIZATION'=>$correct,'HTTPS'=>'off'],
    ['HTTP_AUTHORIZATION'=>$correct,'QUERY_STRING'=>'password=dummy'],
    ['HTTP_AUTHORIZATION'=>$correct,'REQUEST_METHOD'=>'PUT'],
    ['HTTP_X_AUTHORIZATION'=>$correct],
    ['PHP_AUTH_USER'=>'admin'],
    [],
] as $headers){
    expectLot(!lotAccess($c,lotNormalizeBasic($headers+$origin),false));
}
expectLot(lotAuthFailure($c,lotNormalizeBasic($origin),false)==='BASIC_MISSING');
expectLot(lotAuthFailure($c,lotNormalizeBasic(['HTTP_AUTHORIZATION'=>$wrong]+$origin),false)==='PASSWORD_OR_HASH_REJECTED');
expectLot(lotAuthFailure($c,lotNormalizeBasic(['HTTP_AUTHORIZATION'=>$correct,'REDIRECT_HTTP_AUTHORIZATION'=>$wrong]+$origin),false)==='BASIC_CONFLICT');
expectLot(lotAuthFailure($c,lotNormalizeBasic(['HTTP_AUTHORIZATION'=>'Basic invalid!']+$origin),false)==='BASIC_MALFORMED');
expectLot(lotAuthFailure($c,lotNormalizeBasic(['HTTP_AUTHORIZATION'=>'Basic '.base64_encode('other:'.str_repeat('x',24))]+$origin),false)==='USER_REJECTED');
// A forwarded cron credential still has to satisfy the independent hash and origin checks.
$cron=$c+['cron_hash'=>password_hash(str_repeat('z',24),PASSWORD_BCRYPT,['cost'=>4])];
$incoming=lotNormalizeBasic(['REQUEST_METHOD'=>'POST','HTTP_AUTHORIZATION'=>'Basic '.base64_encode('cron-migracio:'.str_repeat('z',24))]+$origin);
expectLot(lotAccess($cron,$incoming,true)&&!lotAccess($cron,$incoming,false));
echo "Basic input normalization OK\n";
$csrfTest=str_repeat('a',64);
$postServer=['HTTP_ORIGIN'=>'https://pay.prisma.cat','HTTP_HOST'=>'pay.prisma.cat'];
$post=['token'=>$csrfTest,'action'=>'inventory'];
expectLot(lotBrowserPostFailure($postServer,$post,$csrfTest,true)===null);
foreach([
    [array_diff_key($postServer,['HTTP_ORIGIN'=>true]),$post,$csrfTest,true,'POST_ORIGIN_MISSING'],
    [['HTTP_ORIGIN'=>'null']+$postServer,$post,$csrfTest,true,'POST_ORIGIN_MISMATCH'],
    [['HTTP_ORIGIN'=>'https://pay-dev.prisma.cat']+$postServer,$post,$csrfTest,true,'POST_ORIGIN_MISMATCH'],
    [$postServer,$post,null,false,'POST_SESSION_COOKIE_MISSING'],
    [$postServer,$post,null,true,'POST_SESSION_TOKEN_MISSING'],
    [$postServer,$post,['invalid'],true,'POST_SESSION_TOKEN_MISSING'],
    [$postServer,array_diff_key($post,['token'=>true]),$csrfTest,true,'POST_TOKEN_MISSING_OR_FORMAT'],
    [$postServer,['token'=>[]]+$post,$csrfTest,true,'POST_TOKEN_MISSING_OR_FORMAT'],
    [$postServer,['token'=>str_repeat('b',64)]+$post,$csrfTest,true,'POST_TOKEN_MISMATCH'],
    [$postServer,['action'=>'cron']+$post,$csrfTest,true,'POST_ACTION'],
    [$postServer,['action'=>[]]+$post,$csrfTest,true,'POST_ACTION'],
] as [$server,$form,$token,$cookie,$expected]){
    expectLot(lotBrowserPostFailure($server,$form,$token,$cookie)===$expected);
    expectLot(lotPanelFailureCode(new DomainException($expected))===$expected);
}
$pdoFailure=new PDOException('private password and database name');
$pdoFailure->errorInfo=['28000',1045,'private message'];
expectLot(lotPanelActionFailureCode($pdoFailure)==='DB_SQLSTATE_28000_MYSQL_1045');
expectLot(lotPanelActionFailureCode(new RuntimeException('RUNTIME'))==='PHP_RUNTIME_WARNING');
expectLot(lotPanelActionFailureCode(new RuntimeException('private message'))==='BLOCKED');
expectLot(lotPanelActionFailureCode(new DomainException('PROD_PIN_SCOPE'))==='PROD_PIN_SCOPE');
echo "Browser POST and safe diagnostic contracts OK\n";

stopLot(fn()=>lotValidate(['scope'=>'WEB']+$c));
stopLot(fn()=>lotValidate(['size'=>0]+$c));
$groups=[['class'=>'A','n'=>3],['class'=>'B','n'=>1,'base'=>3]];
$s=lotInit($c,$groups,'v1');
expectLot($s['batches']===3&&$s['total']===4&&lotEta($c,$s)['minutes']===null);
$c['samples']=['A'=>['preview'=>1,'apply'=>2],'B'=>['preview'=>4,'apply'=>5]];
expectLot(lotEta($c,$s)['minutes']===38);
$c['interval']=0;
expectLot(lotEta($c,$s)['preview']===7&&lotEta($c,$s)['apply']===10);
$writes=[];$reads=[];$persist=[];
$mock=function($cfg,$cursor,$g,$write)use(&$writes,&$reads){
    if($write)$writes[]=$g['start'];else $reads[]=$g['start'];
    return ['n'=>$g['limit'],'after'=>['opaque'],'receipt'=>'r','time'=>time()];
};
$step=function($action,$confirmation='')use(&$c,&$s,&$persist,$mock){
    lotStep($c,$s,$action,$confirmation,function($v)use(&$persist){$persist[]=$v['busy'];},$mock);
};
$step('cron');expectLot(!$writes&&!$reads);
stopLot(fn()=>$step('next'));
$step('preview');stopLot(fn()=>$step('arm','APLICAR development '.substr($s['plan'],0,12)));
$step('survey');
for($i=0;$i<4;$i++)$step('cron');
expectLot(!$writes&&$reads===[0,0,2,3]&&$s['done']===0&&$s['survey']['done']===4&&!$s['auto']);
$c['permit']=['environment'=>'production','plan'=>$s['plan'],'expires'=>time()+60];
expectLot(!lotPermit($c,$s));
$c['permit']['environment']='development';
stopLot(fn()=>$step('arm','yes'));
$confirm='APLICAR development '.substr($s['plan'],0,12);
$step('arm',$confirm);$step('pause');$step('cron');expectLot(!$writes);
$step('arm',$confirm);$step('cron');expectLot(!$writes);$step('pause');
$step('armCron',$confirm);$s['until']=time()-1;
$step('cron');expectLot(!$writes);
$step('next');expectLot($writes===[0]&&$s['after']===['opaque']);
$old=$c['permit']['expires'];$c['permit']['expires']=time()-1;
stopLot(fn()=>$step('cron'));$c['permit']['expires']=$old+1;
stopLot(fn()=>$step('cron'));$c['permit']['expires']=$old;
$s['busy']='write';stopLot(fn()=>$step('next'));$s['busy']=false;
for($i=0;$i<4;$i++)$step('cron');
expectLot($writes===[0,2,3]&&$s['phase']==='finished'&&!$s['auto']&&$s['done']===4);
expectLot(count(array_filter($persist,fn($v)=>$v==='write'))===3);
$dir=sys_get_temp_dir().'/lot-'.bin2hex(random_bytes(6));
mkdir($dir,0700);chmod($dir,0700);
try{
    $bytes=str_repeat(json_encode(['id'=>str_repeat('a',64),'kind'=>'INVOICE'])."\n",3);
    file_put_contents($dir.'/plan',$bytes);
    $c+=['state'=>$dir,'tables'=>[],'manifests'=>[],'config'=>['plan'=>$dir.'/plan','sha256'=>hash('sha256',$bytes)]];
    $ticket=lotId([null,null]);
    $state=lotControl($c,'inventory',$ticket);
    expectLot($state['total']===3&&$state['batches']===2);
    stopLot(fn()=>lotControl($c,'inventory',$ticket));
    $ticket=lotId([$state['plan'],0]);
    lotControl($c,'pause',$ticket);
    stopLot(fn()=>lotControl($c,'preview',$ticket));
    stopLot(fn()=>lotControl(['size'=>3]+$c,'pause',lotId([$state['plan'],1])));
    file_put_contents($dir.'/plan',$bytes.$bytes);
    stopLot(fn()=>lotDevGroups($c['config']));
}finally{
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
echo "FTP controls OK\n";
$c['environment']='production';$c['scope']='CHECK';$c['interval']=60;
$s=lotInit($c,$groups,'v2');
expectLot(lotEta($c,$s)['cron_floor']===120);
stopLot(fn()=>$step('arm','APLICAR production '.substr($s['plan'],0,12)));
$step('survey');
$step('cron');$step('cron');$step('cron');
expectLot($s['phase']==='finished'&&!$s['auto']&&$writes===[0,2,3]);
echo "Read-only batches OK\n";
function lotViewTest(array $c,array $s):string{
    $csrf='token';$message='';$nonce='abc';
    ob_start();require __DIR__.'/../view.php';return ob_get_clean();
}
$html=lotViewTest($c,$s);
expectLot(str_contains($html,'Comprovació WEB finalitzada')&&!str_contains($html,'value="arm"')&&!str_contains($html,'value="next"'));
echo "HTML summary OK\n";


// Future approved production cron coalesces transitions, never authorizes itself.
$p=['environment'=>'production','scope'=>'WEB','size'=>1,'run'=>'prod-cycle-1234','interval'=>60,'margin_percent'=>25,'reserve_minutes'=>30];
$q=lotInit($p,[['class'=>'WEB.cursos','n'=>10]],'test-v2');
$hits=[];$saved=[];$ex=static function($c,$s,$g,$write)use(&$hits){$hits[]=$write;return ['n'=>$g['limit'],'after'=>['opaque'],'receipt'=>'r','time'=>time()];};
$save=static function($s)use(&$saved){$saved[]=$s;};
lotCronCycle($p,$q,$save,$ex);expectLot(!$hits&&lotEta($p,$q)['cron_floor']===120);
lotStep($p,$q,'preview','',$save,$ex);
$p['permit']=['environment'=>'production','plan'=>$q['plan'],'expires'=>time()+60];
lotStep($p,$q,'armCron','APLICAR production '.substr($q['plan'],0,12),$save,$ex);
lotCronCycle($p,$q,$save,$ex);
expectLot(count($hits)===9&&$q['done']===4&&$q['phase']==='apply'&&$q['busy']===false);
expectLot(count(array_filter($saved,fn($v)=>$v['busy']==='write'))===4);
$p['permit']['expires']=time()-1;stopLot(fn()=>lotCronCycle($p,$q,$save,$ex));
expectLot(count($hits)===9);
echo "Bounded production cron OK\n";

$initial=['environment'=>'production','scope'=>'INITIAL_WEB','size'=>500,'run'=>'initial-1234567','interval'=>60,'margin_percent'=>25,'reserve_minutes'=>30];
lotValidate($initial);stopLot(fn()=>lotValidate(['environment'=>'development']+$initial));
stopLot(fn()=>lotValidate(['size'=>499]+$initial));
stopLot(fn()=>lotValidate(['scope'=>'INITIAL_DOCUMENTS','size'=>21]+$initial));
$initialGroups=[['class'=>'INITIAL_WEB.curs','n'=>3,'sealed_after'=>['a'],'sealed_end'=>['b']]];
$is=lotInit($initial,$initialGroups,'v1');
expectLot(lotCurrent($initial,$is)['after']===['a']&&lotCronCap($initial)===32&&!$is['auto']&&!$is['armed']);
$initialCalls=0;$initialMock=function()use(&$initialCalls){$initialCalls++;throw new RuntimeException('Unexpected execution');};
lotStep($initial,$is,'cron','',fn($s)=>null,$initialMock);
stopLot(fn()=>lotStep($initial,$is,'next','',fn($s)=>null,$initialMock));
expectLot($initialCalls===0);
echo "Initial scopes remain gated\n";

expectLot(lotPackedSeconds(array_fill(0,32,.1),60,32)===4);
expectLot(lotPackedSeconds(array_fill(0,33,.1),60,32)===61);
expectLot(lotPackedSeconds([7,7,1],60,32)===61);
expectLot(lotPackedSeconds([70,1],60,32)===121);
$etaConfig=$initial+['samples'=>['INITIAL_WEB.curs'=>['preview'=>.5,'apply'=>.6]]];
$eta=lotEta($etaConfig,$is);
expectLot($eta['wall_seconds']===2&&$eta['minutes']===31);
$recovered=$is;$recovered['busy']='write';$recovered['phase']='apply';
$recoverWrites=0;$recoverReads=0;
$recover=function($c,$s,$g,$write)use(&$recoverWrites,&$recoverReads){
    if($write)$recoverWrites++;else $recoverReads++;
    return ['n'=>$g['limit'],'receipt'=>'fresh','time'=>time()];
};
stopLot(fn()=>lotStep($initial,$recovered,'recover','bad',fn($s)=>null,$recover));
lotStep($initial,$recovered,'recover','REVISAR '.substr($recovered['plan'],0,12),fn($s)=>null,$recover);
expectLot(!$recoverWrites&&$recoverReads===1&&!$recovered['busy']&&!$recovered['armed']&&!$recovered['auto']&&$recovered['receipt']==='fresh'&&$recovered['done']===0);
stopLot(fn()=>lotStep($initial,$recovered,'next','',fn($s)=>null,$recover));
echo "Packed ETA and read-only recovery OK\n";

expectLot(!lotInitialEnrollmentScope($initial));
expectLot(!lotInitialEnrollmentScope(['tables'=>['*']]+$initial));
expectLot(lotInitialEnrollmentScope(['tables'=>['inscripcions']]+$initial));
stopLot(fn()=>lotInitialEnrollmentScope(['tables'=>['curs']]+$initial));
stopLot(fn()=>lotInitialEnrollmentScope(['tables'=>['inscripcions','curs']]+$initial));
expectLot(!lotInitialEnrollmentScope(['scope'=>'CHECK','tables'=>['inscripcions']]+$initial));
echo "Focused initial enrollment scope OK\n";

// Fixed diagnostic codes; no raw secrets are returned by the log classifier.
foreach(['environment'=>'other','scope'=>'BAD','run'=>'x','size'=>499,'interval'=>-1,'margin_percent'=>-1,'reserve_minutes'=>-1] as $key=>$bad){
    $expected='CONFIG_'.match($key){'margin_percent'=>'MARGIN','reserve_minutes'=>'RESERVE',default=>strtoupper($key)};
    try{lotValidate([$key=>$bad]+$initial);throw new LogicException('Expected config error');}
    catch(DomainException $e){expectLot(lotPanelFailureCode($e)===$expected);}
}
expectLot(lotPanelFailureCode(new DomainException('SIF_ROOT'))==='SIF_ROOT');
expectLot(lotPanelFailureCode(new DomainException('RUNTIME_SECRETS'))==='RUNTIME_SECRETS');
expectLot(lotPanelFailureCode(new DomainException('personal-secret@example.com'))==='BLOCKED');
expectLot(lotPanelFailureCode(new ParseError('secret in parse message'))==='PHP_PARSE');
expectLot(lotPanelFailureCode(new TypeError('secret in type message'))==='PHP_TYPE');
echo "Private startup diagnostics without values OK\n";
