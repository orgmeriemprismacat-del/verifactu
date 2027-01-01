<?php
declare(strict_types=1);
// No database, worker, live hosting or external service. Synthetic operator only.
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/form-operator.php';
use MigrationProdOperatorForm as F;
putenv('SIF_ENV=production');
$tests=0;
function ck(bool $b,string $label):void{
    if(!$b)throw new RuntimeException($label);
    $GLOBALS['tests']++;
}
function rejects(callable $fn,string $code):void{
    try{$fn();}catch(DomainException $e){ck($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('missing rejection '.$code);
}
$secret='fixture-passphrase-only-not-real-20270101';
$c=['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>'prod-fixture-20270101-01','state'=>'/fixture/private/state','user'=>'fixture-operator','password_hash'=>password_hash($secret,PASSWORD_BCRYPT,['cost'=>4])];
$server=['HTTPS'=>'on','HTTP_HOST'=>F::HOST,'QUERY_STRING'=>'','REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'192.0.2.11'];
$postServer=array_replace($server,['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://'.F::HOST]);
$now=1700000100;
ck(F::config($c),'prod fixed hash');
ck(!F::config(array_replace($c,['user'=>'cron-migracio'])),'cron cannot be a browser operator');
ck(!F::config(array_replace($c,['form_readonly'=>true])),'DEV form not promoted');
ck(!F::config(array_replace($c,['password_hash'=>'plaintext'])),'literal plain text hash rejected');
putenv('SIF_ENV=development');ck(!F::config($c),'runtime dev blocked');putenv('SIF_ENV=production');
foreach([['HTTPS'=>'off'],['HTTP_HOST'=>'pay-dev.prisma.cat'],['HTTP_HOST'=>'pay.prisma.cat.attacker.invalid'],['QUERY_STRING'=>'0'],['REQUEST_METHOD'=>'HEAD']] as $bad)
    ck(!F::origin(array_replace($server,$bad)),'exact production origin');
// Incident browsing is an authenticated GET only; query metadata cannot
// smuggle actions, credentials, arrays, duplicate keys or separators into PHP.
$goodQueries=['inc_reason=MONEY_REVIEW&inc_page=1','inc_reason=DOCUMENT_DEPENDENCY_REVIEW&inc_page=1&utm_source=chatgpt.com',
    'inc_page=7','inc_idpag=123456','inc_page=1&inc_reason=ALL','utm_source=chatgpt.com'];
foreach($goodQueries as $query){
    ck(F::origin(array_replace($server,['QUERY_STRING'=>$query])),'read-only filter GET allowed');
    ck(!F::origin(array_replace($postServer,['QUERY_STRING'=>$query])),'POST query remains rejected');
}
foreach(['action=master_enqueue','password=secret','inc_page[]=1','inc_page=1&inc_page=2','inc_page=0',
    'inc_page=1%26action%3Dmaster_enqueue','inc_page=1;action=master_enqueue','inc_reason=../../x','inc_idpag=0',
    'inc_idpag=12345678901','inc.page=1','inc%5Fpage=1','inc_page=1&','utm_source=other','inc_reason=','inc_page','inc_reason=X'.str_repeat('A',300)] as $query)
    ck(!F::origin(array_replace($server,['QUERY_STRING'=>$query])),'malformed or unexpected GET query blocked');
$ss=F::newSession($c,$now);
ck(F::authorized($c,$server,$ss,true,$now),'GET authorized');
ck(F::authorized($c,$postServer,$ss,true,$now),'action POST authenticated, not authorized for execution');
ck(!F::authorized($c,$server,$ss,false,$now),'cookie required');
ck(!F::authorized($c,$server,['token'=>$ss['token']],true,$now),'legacy session token not login');
ck(!F::authorized($c,$server,$ss,true,$now+900),'absolute expiration');
ck(!F::authorized($c,$server,$ss,true,$now-1),'future timestamp denied');
foreach([['run'=>'prod-fixture-20270101-02'],['password_hash'=>password_hash($secret,PASSWORD_BCRYPT,['cost'=>4])],['user'=>'other'],['scope'=>'CHECK'],['state'=>'/other']] as $changed)
    ck(!F::authorized(array_replace($c,$changed),$server,$ss,true,$now),'changed owner scope/hash invalidates session');
ck(!str_contains(json_encode($ss),$secret)&&!str_contains(json_encode($ss),$c['password_hash']),'no plaintext or hash in session');
ck($ss['token']!==$ss[F::FORM_CSRF],'action and login tokens separate');
$login=['action'=>'login','operator'=>$c['user'],'password'=>$secret,'token'=>$ss[F::FORM_CSRF]];
ck(F::formPost($postServer,$login,$ss,'login',true),'valid same-origin login POST');
ck(!F::formPost($server,$login,$ss,'login',true),'GET login forbidden');
ck(!F::formPost(array_replace($postServer,['HTTP_ORIGIN'=>'https://evil.invalid']),$login,$ss,'login',true),'cross origin');
ck(!F::formPost(array_replace($postServer,['HTTP_ORIGIN'=>'']),$login,$ss,'login',true),'missing origin');
ck(!F::formPost($postServer,$login,$ss,'login',false),'no session cookie');
ck(!F::formPost($postServer,array_replace($login,['token'=>$ss['token']]),$ss,'login',true),'action token not login token');
ck(!F::formPost($postServer,$login+['ack'=>'1'],$ss,'login',true),'no extra write fields');
ck(!F::formPost($postServer,array_replace($login,['action'=>'master_enqueue']),$ss,'login',true),'login never dispatches queue');
ck(F::formPost($postServer,['action'=>'logout','token'=>$ss[F::FORM_CSRF]],$ss,'logout',true),'logout browser CSRF');
ck(!F::formPost($postServer,['action'=>'logout','token'=>$ss['token']],$ss,'logout',true),'logout token separated');
ck(F::password($c,$login),'existing hash valid');
foreach([['operator'=>'cron-migracio'],['operator'=>'bad'],['password'=>'wrong-credential-long-enough'],['password'=>'short'],['password'=>$secret."\x00"],['password'=>str_repeat('a',73)],['password'=>['not-string']]] as $bad)
    ck(!F::password($c,array_replace($login,$bad)),'invalid credentials rejected');
$peer=str_repeat('a',64);$rate=null;
for($i=0;$i<F::PER_PEER;$i++){[$rate,$allowed]=F::reserveAttempt($rate,$peer,$now);ck($allowed,'within peer throttle');}
[$rate,$allowed]=F::reserveAttempt($rate,$peer,$now);ck(!$allowed,'same peer blocked across cookies');
for($i=0;$rate['total']<F::TOTAL;$i++){[$rate,$allowed]=F::reserveAttempt($rate,hash('sha256','peer'.$i),$now);ck($allowed,'within total throttle');}
[$rate,$allowed]=F::reserveAttempt($rate,hash('sha256','extra'),$now);ck(!$allowed,'total throttle');
[$rate,$allowed]=F::reserveAttempt($rate,$peer,$now+300);ck($allowed&&$rate['total']===1,'new window');
rejects(fn()=>F::reserveAttempt(['window'=>$now,'total'=>3,'peers'=>[]],$peer,$now),'PROD_FORM_RATE');
$root=sys_get_temp_dir().'/prisma-operator-auth-test-'.bin2hex(random_bytes(6));umask(0077);mkdir($root,0700);
try{
    // Same real persistence code as login, synthetic peer only.
    ck(F::reserve($root,$c,$server,$now),'private shared throttle file created');
    $dir=$root.'/migration-operator-auth-data';$bytes=file_get_contents($dir.'/rate.json');
    ck((fileperms($dir)&0077)===0&&(fileperms($dir.'/rate.json')&0077)===0,'private rate controls');
    ck(!str_contains($bytes,'192.0.2.11')&&!str_contains($bytes,$secret)&&!str_contains($bytes,$c['password_hash']),'no IP / hash / password in throttle');
    for($i=1;$i<F::PER_PEER;$i++)ck(F::reserve($root,$c,$server,$now),'shared limiter continues');
    ck(!F::reserve($root,$c,$server,$now),'same peer new request blocked');
    $other=array_replace($server,['REMOTE_ADDR'=>'192.0.2.12','HTTP_X_FORWARDED_FOR'=>'192.0.2.11']);
    ck(F::reserve($root,$c,$other,$now),'direct peer not forwarded header');
    rejects(fn()=>F::reserve($root,$c,array_replace($server,['REMOTE_ADDR'=>'bad']),$now),'PROD_FORM_PEER');
    // Corruption is not a blank new quota; fail closed.
    file_put_contents($dir.'/rate.json','{}');rejects(fn()=>F::reserve($root,$c,$other,$now),'PROD_FORM_RATE');
}finally{
    foreach(glob($root.'/migration-operator-auth-data/*')?:[] as $p)unlink($p);
    if(is_dir($root.'/migration-operator-auth-data'))rmdir($root.'/migration-operator-auth-data');
}
// Actual PHP session + login/POST routing, no controller execution.
mkdir($root.'/sessions',0700);session_save_path($root.'/sessions');
function routeRequest(array $cfg,array $srv,array $post,string $root,?string $sid=null):array{
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    session_id($sid??'');$_COOKIE=$sid===null?[]:[F::COOKIE=>$sid];
    ob_start();$r=F::route($cfg,$srv,$post,$root);$html=ob_get_clean();
    $id=session_id();$snapshot=$_SESSION??[];$status=http_response_code();
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    return [$r,$html,$id,$snapshot,$status];
}
try{
    [$r,$html,$id,$session,$status]=routeRequest($c,$server,[],$root);
    ck($r===null&&str_contains($html,'Accés privat')&&$status===200,'real GET renders form without Basic');
    ck(str_contains($html,'type="password"')&&str_contains($html,'name="operator"')&&$session[F::FORM_CSRF]!=='','real form fields');
    ck(!str_contains($html,$secret)&&!str_contains($html,$c['password_hash']),'login HTML no secret');
    $login['token']=$session[F::FORM_CSRF];
    [$r,$html,$id2,$session,$status]=routeRequest($c,$postServer,$login,$root,$id);
    ck($r===null&&$html===''&&$status===303&&$id2!==$id,'login authenticates, regenerates, redirects without action');
    ck(F::authorized($c,$server,$session,true,time()),'real persisted authenticated session');
    [$r,$html,$id3,$session]=routeRequest($c,$server,[],$root,$id2);
    ck(is_array($r)&&$r['cookie_present']===true&&$r['form_token']===$session[F::FORM_CSRF]&&$id3===$id2,'authenticated GET reaches controller');
    foreach($goodQueries as $query){
        [$r,$html,$filteredId,$session]=routeRequest($c,array_replace($server,['QUERY_STRING'=>$query]),[],$root,$id2);
        ck(is_array($r)&&$r['cookie_present']===true&&$filteredId===$id2,'filtered authenticated GET reaches controller');
    }
    rejects(fn()=>F::route($c,array_replace($postServer,['QUERY_STRING'=>'inc_page=1']),['action'=>'master_enqueue','token'=>$session['token']],$root),'PROD_FORM_ORIGIN');
    $actionToken=$session['token'];$formToken=$session[F::FORM_CSRF];
    [$r]=routeRequest($c,$postServer,['action'=>'master_enqueue','token'=>$actionToken],$root,$id2);
    ck(is_array($r),'authenticated action returns to ORIGINAL checks; no action here');
    [$r,$html,$id4,$session,$status]=routeRequest($c,$postServer,['action'=>'master_enqueue','token'=>$actionToken],$root);
    ck($r===null&&$status===401&&str_contains($html,'no s’ha executat'),'unauthenticated queue POST never dispatches');
    [$r,$html,$logoutId,$session,$status]=routeRequest($c,$postServer,['action'=>'logout','token'=>$formToken],$root,$id2);
    ck($r===null&&$status===303&&$logoutId!==$id2&&!isset($session[F::LOGIN]),'real logout invalidates session');
    [$r,$html,$newId,$session,$status]=routeRequest($c,$server,[],$root,$id2);
    ck($r===null&&$status===200&&str_contains($html,'Accés privat'),'old cookie cannot resume after logout');
    [$r,$html,$newId,$session,$status]=routeRequest($c,array_replace($server,['QUERY_STRING'=>'inc_reason=MONEY_REVIEW&inc_page=1']),[],$root);
    ck($r===null&&$status===200&&str_contains($html,'Accés privat'),'filter GET without cookie still requires login');
    [$r,$html,$id5,$session,$status]=routeRequest($c,$postServer,array_replace($login,['token'=>$session[F::FORM_CSRF],'password'=>'wrong-credential-long-enough']),$root,$newId);
    ck($r===null&&$status===401&&str_contains($html,'incorrectes'),'bad password does not emit challenge or dispatch');
    [$r,$html,$id6,$session,$status]=routeRequest($c,array_replace($postServer,['HTTP_ORIGIN'=>'https://evil.invalid']),array_replace($login,['token'=>$session[F::FORM_CSRF]]),$root,$id5);
    ck($r===null&&$status===403,'cross-site login blocked in real route');
    ck(str_contains(F::logoutForm('<h1>Title</h1><main></main>',str_repeat('a',64)),'value="logout"'),'visible logout');
    $front=file_get_contents(dirname(__DIR__,3).'/public/migracio.php');
    ck(strpos($front,'if($operator===null)exit;')<strpos($front,"\$stage='POST_ORIGIN'"),'form denial before original POST');
    ck(strpos($front,"\$stage='POST_TOKEN'")<strpos($front,'MigrationMasterWorkflow::post('),'original CSRF before master action');
    ck(str_contains($front,"lotControl(\$c,\$_POST['action']")&&str_contains($front,"\$s=lotControl(\$c,'status')"),'original controller still used');
    ck(str_contains($front,"if(\$cron||\$c['environment']!=='production')")&&str_contains($front,"lotAccess(\$c,\$_SERVER,\$cron)"),'cron/DEV Basic preserved');
    ck(str_contains($front,"if((\$c['form_readonly']??false)===true)")&&str_contains($front,'lotDevFormRoute($c)'),'DEV readonly preserved');
    $source=file_get_contents(dirname(__DIR__).'/form-operator.php');
    ck(!preg_match('/\b(?:lotControl|lotEngine|PDO|MigrationMasterWorkflow::post)\s*\(/',$source),'new form never calls migration or DB');
}finally{
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    foreach(['sessions','migration-operator-auth-data'] as $name){
        foreach(glob($root.'/'.$name.'/*')?:[] as $p)unlink($p);
        if(is_dir($root.'/'.$name))rmdir($root.'/'.$name);
    }
    rmdir($root);
}
echo "PROD_OPERATOR_FORM ".$tests." checks PASS\n";
