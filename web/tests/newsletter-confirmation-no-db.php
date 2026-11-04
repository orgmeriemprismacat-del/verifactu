<?php
declare(strict_types=1);
/** Actual confirmation sources in disposable runtimes; synthetic data only. */

$web = dirname(__DIR__);
$results = [];
$details = [];
$check = static function (string $name, bool $ok) use (&$results): void { $results[$name] = $ok; };
$temp = sys_get_temp_dir() . '/prisma-newsletter-confirmation-' . bin2hex(random_bytes(8));
mkdir($temp, 0700, true);
$remove = static function (string $path) use (&$remove): void {
    if (is_link($path) || !is_dir($path)) { if (file_exists($path) || is_link($path)) unlink($path); return; }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) $remove($entry->getPathname());
    rmdir($path);
};
$run = static function (array $case, string $body) use ($web, $temp): array {
    $runtime = $temp . '/case-' . bin2hex(random_bytes(5));
    foreach (['app/inc', 'public/mailing', 'sessions'] as $dir) mkdir($runtime . '/' . $dir, 0700, true);
    copy($web . '/app/PrismaWebLayout.php', $runtime . '/app/PrismaWebLayout.php');
    foreach (['NewsletterSubmissionRequest.php', 'NewsletterConfirmationCapability.php',
        'NewsletterConfirmation.php', 'PrismaPayUrls.php'] as $file) {
        if (!is_file($web . '/app/inc/' . $file)) throw new RuntimeException('MISSING_SOURCE_' . $file);
        copy($web . '/app/inc/' . $file, $runtime . '/app/inc/' . $file);
    }
    copy($web . '/public/mailing/subscripcio.php', $runtime . '/public/mailing/subscripcio.php');
    copy($web . '/tests/fixtures/newsletter-confirmation-doubles.php', $runtime . '/app/confirmation-test-doubles.php');
    foreach (['ConnexioBBDD_PreparedStatment.php', 'Mail.php'] as $file) {
        file_put_contents($runtime . '/app/' . $file, '<?php require_once __DIR__."/confirmation-test-doubles.php";');
    }
    file_put_contents($runtime . '/public/index.php', '<?php // Disposable synthetic public root.');
    $settings = $case + ['env'=>'development', 'host'=>'web-dev.prisma.cat', 'method'=>'GET',
        'runtime'=>$runtime, 'email'=>'Newsletter+tag&unit@Example.test'];
    $script = $runtime . '/run.php';
    file_put_contents($script, '<?php $settings=' . var_export($settings, true) . ';' . <<<'PHP'

putenv('SIF_ENV='.$settings['env']);
$_SERVER=['REQUEST_METHOD'=>$settings['method'], 'HTTP_HOST'=>$settings['host'], 'HTTPS'=>'on',
    'DOCUMENT_ROOT'=>$settings['runtime'].'/public', 'SCRIPT_FILENAME'=>$settings['runtime'].'/public/mailing/subscripcio.php'];
if (array_key_exists('origin', $settings)) $_SERVER['HTTP_ORIGIN']=$settings['origin'];
$_GET=[]; $_POST=[]; $_COOKIE=[];
ini_set('error_log', $settings['runtime'].'/error.log');
ini_set('session.save_path', $settings['runtime'].'/sessions');
ini_set('session.use_cookies', '1');
$GLOBALS['trace']=[]; $GLOBALS['sql']=[]; $GLOBALS['bindings']=[]; $GLOBALS['mailAttempts']=[];
$GLOBALS['existing']=$settings['existing']??false;
$GLOBALS['insertOk']=$settings['insertOk']??true;
$GLOBALS['insertPrepareOk']=$settings['insertPrepareOk']??true;
$GLOBALS['insertBindOk']=$settings['insertBindOk']??true;
$GLOBALS['commitBeforeFalse']=$settings['commitBeforeFalse']??false;
$GLOBALS['selectOk']=$settings['selectOk']??true;
$GLOBALS['affectedRows']=$settings['affectedRows']??1;
$GLOBALS['insertThrows']=$settings['insertThrows']??false;
$GLOBALS['mailThrows']=$settings['mailThrows']??false;
$GLOBALS['successfulInserts']=0; $checks=[]; $extra=[];
$check=static function(string $name,bool $ok) use (&$checks):void {$checks[$name]=$ok;};
$reject=static function(callable $callback, string $class=Throwable::class):bool {
    try {$callback(); return false;} catch(Throwable $error) {return $error instanceof $class;}
};
$snapshot=static function(string $root):array {
    if (!is_dir($root)) return [];
    $state=[];
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry->isFile()&&!$entry->isLink()) $state[substr($entry->getPathname(),strlen($root))]=hash_file('sha256',$entry->getPathname());
    }
    ksort($state); return $state;
};
ob_start();
register_shutdown_function(static function() use (&$checks,&$extra,$snapshot,$settings):void {
    $body=ob_get_clean();
    $pending=null;
    if (isset($GLOBALS['capability'],$GLOBALS['token'])) {
        try {$GLOBALS['capability']->inspect($GLOBALS['token']);$pending=true;}
        catch(Throwable $ignored) {$pending=false;}
    }
    echo json_encode(['checks'=>$checks,'extra'=>$extra,'status'=>http_response_code()?:200,'body'=>$body,
        'trace'=>$GLOBALS['trace'],'sql'=>$GLOBALS['sql'],'bindings'=>$GLOBALS['bindings'],
        'mailAttempts'=>$GLOBALS['mailAttempts'],'successfulInserts'=>$GLOBALS['successfulInserts'],
        'pending'=>$pending,'store'=>$snapshot($settings['runtime'].'/private'),
        'sessionName'=>session_name(),'cookie'=>session_get_cookie_params(),'lastError'=>error_get_last()]);
});
require $settings['runtime'].'/app/inc/NewsletterConfirmation.php';

PHP
        . $body);
    $process = proc_open([PHP_BINARY, $script], [1=>['pipe','w'], 2=>['pipe','w']], $pipes, $temp);
    if (!is_resource($process)) throw new RuntimeException('CHILD_PHP_UNAVAILABLE');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    return (json_decode($out, true) ?? ['raw'=>$out]) + ['exit'=>$exit, 'stderr'=>$err];
};
$record = static function (string $name, array $result) use ($check, &$details): void {
    $ok = $result['exit'] === 0 && $result['stderr'] === '' && isset($result['checks']);
    $check($name . '-child-executes-cleanly', $ok);
    if (!$ok) $details[$name] = $result;
    foreach ($result['checks'] ?? [] as $assertion=>$passed) $check($name . '-' . $assertion, $passed);
};
try {
    $result = $run([], <<<'PHP'
$now=1700000000; $capability=new NewsletterConfirmationCapability($now);
$GLOBALS['capability']=$capability;
$capability->prepare(); $calls=0;
$token=$capability->issue($settings['email'],static function() use (&$calls):void {$calls++;});
$GLOBALS['token']=$token;
$preview=$capability->inspect($token);
$check('opaque-token',preg_match('/^[a-f0-9]{64}$/D',$token)===1);
$check('normalized-address-and-fixed-expiry',$preview===['email'=>strtolower($settings['email']),'expiresAt'=>$now+86400]&&$calls===1);
$before=$snapshot($settings['runtime'].'/private'); $capability->inspect($token);
$check('inspection-is-read-only',$before===$snapshot($settings['runtime'].'/private'));
foreach(['',str_repeat('0',64),strtoupper($token),$token.'x','../'.$token] as $index=>$invalid)
    $check('invalid-token-'.$index,$reject(static fn()=>$capability->inspect($invalid),InvalidArgumentException::class));
$older=$token;
$token=$capability->issue(strtoupper($settings['email']),static function() use (&$calls):void {$calls++;});
$GLOBALS['token']=$token;
$check('new-generation-invalidates-same-address-case-variant',$token!==$older&&$calls===2
    &&$reject(static fn()=>$capability->inspect($older),InvalidArgumentException::class));
$check('valid-until-before-expiry',(new NewsletterConfirmationCapability($now+86399))->inspect($token)['email']===strtolower($settings['email']));
$check('expires-at-boundary',$reject(static fn()=>(new NewsletterConfirmationCapability($now+86400))->inspect($token),InvalidArgumentException::class));
putenv('SIF_ENV=preproduction');
$other=new NewsletterConfirmationCapability($now);$other->prepare();
$check('environment-isolation',$reject(static fn()=>$other->inspect($token),InvalidArgumentException::class));
putenv('SIF_ENV=development');
$applied=0;
$outcome=$capability->confirm($token,static function(string $email) use (&$applied,$capability,$token,$check,$reject):string {
    $applied++;$check('pending-disabled-before-apply',$reject(static fn()=>$capability->inspect($token),InvalidArgumentException::class));
    $check('normalized-email-to-apply',$email==='newsletter+tag&unit@example.test');return 'INSERTED';
});
$check('one-use-result',$outcome==='INSERTED'&&$applied===1);
$check('consumed-token-denied',$reject(static fn()=>$capability->inspect($token),InvalidArgumentException::class)
    &&$reject(static fn()=>$capability->confirm($token,static function() use (&$applied):string {$applied++;return 'INSERTED';}),InvalidArgumentException::class)&&$applied===1);
$check('consumed-record-retains-no-email',array_filter(glob($settings['runtime'].'/private/newsletter-confirmations/development/e-*.json'),
    static fn(string $file):bool=>array_key_exists('email',json_decode(file_get_contents($file),true)))===[]);
$oneHundred='a@'.str_repeat('b',45).'.'.str_repeat('c',47).'.test';
$check('synthetic-boundary-is-100-bytes',strlen($oneHundred)===100);
$boundary=$capability->issue($oneHundred,static function():void {});
$check('mailing-column-100-byte-value-accepted',$capability->inspect($boundary)['email']===$oneHundred);
$check('mailing-column-overflow-rejected',$reject(static fn()=>$capability->issue('a'.$oneHundred,static function():void {}),InvalidArgumentException::class));
PHP);
    $record('capability', $result);

    $result = $run([], <<<'PHP'
$capability=new NewsletterConfirmationCapability(1700000000); $GLOBALS['capability']=$capability;
$token=$capability->issue($settings['email'],static function():void {}); $GLOBALS['token']=$token;
$check('definite-write-rejection-propagates',$reject(static fn()=>$capability->confirm($token,static function():string {
    throw new NewsletterConfirmationWriteRejected('SYNTHETIC_REJECTED');
}),NewsletterConfirmationWriteRejected::class));
$check('definite-write-rejection-remains-pending',$capability->inspect($token)['email']===strtolower($settings['email']));
$check('definite-write-rejection-can-retry',$capability->confirm($token,static fn():string=>'EXISTING')==='EXISTING');
foreach(['exception','invalid-result'] as $mode) {
    $token=$capability->issue($settings['email'],static function():void {});$GLOBALS['token']=$token;
    $check($mode.'-fails-closed',$reject(static fn()=>$capability->confirm($token,static function() use($mode):string {
        if($mode==='exception') throw new RuntimeException('SYNTHETIC_UNKNOWN_OUTCOME');return 'unexpected';
    }))&&$reject(static fn()=>$capability->inspect($token),InvalidArgumentException::class));
}
$before=$snapshot($settings['runtime'].'/private');
$check('failed-request-callback-propagates',$reject(static fn()=>$capability->issue($settings['email'],static function():void {
    throw new RuntimeException('SYNTHETIC_REQUEST_FAILURE');
})));
$pending=0;
foreach(glob($settings['runtime'].'/private/newsletter-confirmations/development/e-*.json') as $file) {
    $data=json_decode(file_get_contents($file),true);if(($data['state']??'')==='pending')$pending++;
}
$check('failed-request-never-leaves-actionable-generation',$pending===0);
PHP);
    $record('failure-state', $result);

    $result=$run([], <<<'PHP'
$now=1700000000;$capability=new NewsletterConfirmationCapability($now);
foreach(['cleanup-one@example.test','cleanup-two@example.test'] as $email)$capability->issue($email,static function():void {});
$directory=$settings['runtime'].'/private/newsletter-confirmations/development/';
$locks=[];foreach(glob($directory.'l-*.lock') as $file)$locks[$file]=fileinode($file);
$before=$snapshot($settings['runtime'].'/private');
$check('before-expiry-retains-records',(new NewsletterConfirmationCapability($now+86399))->cleanupExpired()
    ===['inspected'=>2,'removed'=>0,'temporaryFilesRemoved'=>0,'limitReached'=>false]&&$before===$snapshot($settings['runtime'].'/private'));
$expired=new NewsletterConfirmationCapability($now+86400);
$check('bounded-cleanup-at-expiry',$expired->cleanupExpired(1)===['inspected'=>1,'removed'=>1,'temporaryFilesRemoved'=>0,'limitReached'=>true]
    &&count(glob($directory.'e-*.json'))===1&&count(glob($directory.'t-*.json'))===1);
$check('remaining-expired-address-and-pointer-removed',$expired->cleanupExpired()===['inspected'=>1,'removed'=>1,'temporaryFilesRemoved'=>0,'limitReached'=>false]
    &&glob($directory.'e-*.json')===[]&&glob($directory.'t-*.json')===[]);
clearstatcache();$sameLocks=true;
foreach($locks as $file=>$inode)if(!is_file($file)||fileinode($file)!==$inode)$sameLocks=false;
$check('stable-lock-inodes-retained',$sameLocks&&count(glob($directory.'l-*.lock'))===2);
$check('repeated-cleanup-idempotent',$expired->cleanupExpired()===['inspected'=>0,'removed'=>0,'temporaryFilesRemoved'=>0,'limitReached'=>false]);
$check('cleanup-limits-validated',$reject(static fn()=>$expired->cleanupExpired(0),InvalidArgumentException::class)
    &&$reject(static fn()=>$expired->cleanupExpired(10001),InvalidArgumentException::class));
$check('cleanup-never-uses-db-or-mail',$GLOBALS['trace']===[]&&$GLOBALS['sql']===[]&&$GLOBALS['mailAttempts']===[]);
$oldTemporary=$directory.'tmp-'.str_repeat('a',32);$newTemporary=$directory.'tmp-'.str_repeat('b',32);
foreach([$oldTemporary=>$now-86400,$newTemporary=>$now-86399] as $file=>$modified){
    file_put_contents($file,'synthetic-temporary-email@example.test');chmod($file,0600);touch($file,$modified);
}
$cleaned=$capability->cleanupExpired();
$check('orphan-temporary-pii-removed-at-technical-expiry',$cleaned===['inspected'=>2,'removed'=>0,'temporaryFilesRemoved'=>1,'limitReached'=>false]
    &&!file_exists($oldTemporary)&&is_file($newTemporary));
$check('fresh-temporary-file-retained-until-expiry',(new NewsletterConfirmationCapability($now+1))->cleanupExpired()['temporaryFilesRemoved']===1
    &&!file_exists($newTemporary));
$outside=$settings['runtime'].'/outside-temporary';file_put_contents($outside,'synthetic-outside');chmod($outside,0600);touch($outside,$now-86400);
$unsafe=$directory.'tmp-'.str_repeat('c',32);symlink($outside,$unsafe);
$check('orphan-temporary-symlink-never-followed',$reject(static fn()=>$capability->cleanupExpired(),RuntimeException::class)
    &&is_link($unsafe)&&file_get_contents($outside)==='synthetic-outside');
PHP);
    $record('expired-pii-cleanup',$result);

    $result=$run([], <<<'PHP'
$capability=new NewsletterConfirmationCapability(1700000000);
$token=$capability->issue($settings['email'],static function():void {});
$worker=$settings['runtime'].'/confirmation-worker.php';
$configuration=['runtime'=>$settings['runtime'],'token'=>$token];
file_put_contents($worker,'<?php $configuration='.var_export($configuration,true).';'. <<<'WORKER'
putenv('SIF_ENV=development');
$_SERVER['DOCUMENT_ROOT']=$configuration['runtime'].'/public';
require $configuration['runtime'].'/app/inc/NewsletterConfirmationCapability.php';
$deadline=microtime(true)+5;
while(!file_exists($configuration['runtime'].'/start')&&microtime(true)<$deadline)usleep(1000);
try{
    $capability=new NewsletterConfirmationCapability(1700000000);
    echo $capability->confirm($configuration['token'],static function(string $email) use($configuration):string {
        file_put_contents($configuration['runtime'].'/applied',$email."\n",FILE_APPEND);usleep(20000);return 'INSERTED';
    });
}catch(InvalidArgumentException $error){echo 'REJECTED';}
WORKER);
$workers=[];
for($i=0;$i<2;$i++){
    $process=proc_open([PHP_BINARY,$worker],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('CONCURRENT_CHILD_UNAVAILABLE');
    $workers[]=[$process,$pipes];
}
file_put_contents($settings['runtime'].'/start','synthetic barrier');
$outcomes=[];$clean=true;
foreach($workers as [$process,$pipes]){
    $outcomes[]=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);$clean=$clean&&$exit===0&&$stderr==='';
}
sort($outcomes);
$check('concurrent-workers-execute-cleanly',$clean);
$check('concurrent-confirmation-applies-once',$outcomes===['INSERTED','REJECTED']
    &&file_get_contents($settings['runtime'].'/applied')===strtolower($settings['email'])."\n");
$check('concurrent-confirmation-no-db-or-mail',$GLOBALS['trace']===[]&&$GLOBALS['mailAttempts']===[]);
PHP);
    $record('concurrent-one-use',$result);

    foreach (['root', 'private'] as $documentRoot) {
        $result=$run(['documentRoot'=>$documentRoot], <<<'PHP'
$_SERVER['DOCUMENT_ROOT']=$settings['runtime'].($settings['documentRoot']==='private'?'/private':'');
if($settings['documentRoot']==='private')mkdir($_SERVER['DOCUMENT_ROOT'],0700);
$check('publicly-exposed-private-store-rejected-before-write',$reject(static function():void {
    (new NewsletterConfirmationCapability())->prepare();
},RuntimeException::class)&&!file_exists($settings['runtime'].'/private/newsletter-confirmations'));
PHP);
        $record('document-root-'.$documentRoot,$result);
    }

    foreach (['private', 'newsletter-confirmations', 'development'] as $component) {
        $result = $run(['component'=>$component], <<<'PHP'
$private=$settings['runtime'].'/private';$store=$private.'/newsletter-confirmations';
$target=$settings['component']==='private'?$private:($settings['component']==='development'?$store.'/development':$store);
if(!is_dir(dirname($target)))mkdir(dirname($target),0700,true);
mkdir($settings['runtime'].'/outside',0700);symlink($settings['runtime'].'/outside',$target);
$check('symlink-directory-rejected-before-request-callback',$reject(static function() use($settings):void {
    (new NewsletterConfirmationCapability())->issue($settings['email'],static function():void {$GLOBALS['trace'][]='request-callback';});
})&&$GLOBALS['trace']===[]);
PHP);
        $record('private-path-' . $component, $result);
    }
    foreach (['token-pointer', 'email-state', 'email-lock', 'hardlink', 'unsafe-mode', 'corrupt-record'] as $attack) {
        $result = $run(['attack'=>$attack], <<<'PHP'
$capability=new NewsletterConfirmationCapability();$GLOBALS['capability']=$capability;
$token=$capability->issue($settings['email'],static function():void {});$GLOBALS['token']=$token;
$directory=$settings['runtime'].'/private/newsletter-confirmations/development/';
$prefix=$settings['attack']==='token-pointer'?'t-':($settings['attack']==='email-lock'?'l-':'e-');
$file=glob($directory.$prefix.'*')[0];
$outside=$settings['runtime'].'/outside-record';copy($file,$outside);chmod($outside,0600);
$outsideHash=hash_file('sha256',$outside);
if($settings['attack']==='unsafe-mode')chmod($file,0644);
elseif($settings['attack']==='corrupt-record')file_put_contents($file,'{invalid json');
else {unlink($file);if($settings['attack']==='hardlink')link($outside,$file);else symlink($outside,$file);}
$check('unsafe-store-object-rejected',$reject(static fn()=>$capability->confirm($token,static function():string {
    $GLOBALS['trace'][]='apply-called';return 'INSERTED';
}))&&$GLOBALS['trace']===[]);
$check('outside-object-unchanged',hash_file('sha256',$outside)===$outsideHash);
PHP);
        $record('store-' . $attack, $result);
    }

    foreach (['inserted', 'existing', 'prepare-retry', 'bind-retry', 'execute-false', 'execute-false-committed',
        'unknown-write', 'unknown-affected-rows', 'lookup-failure', 'notification-failure'] as $mode) {
        $case = ['mode'=>$mode, 'existing'=>$mode==='existing', 'insertOk'=>!str_starts_with($mode,'execute-false'),
            'insertPrepareOk'=>$mode!=='prepare-retry', 'insertBindOk'=>$mode!=='bind-retry',
            'commitBeforeFalse'=>$mode==='execute-false-committed',
            'insertThrows'=>$mode==='unknown-write', 'affectedRows'=>$mode==='unknown-affected-rows'?0:1,
            'selectOk'=>$mode!=='lookup-failure', 'mailThrows'=>$mode==='notification-failure'];
        $result = $run($case, <<<'PHP'
$capability=new NewsletterConfirmationCapability();$GLOBALS['capability']=$capability;
$token=$capability->issue($settings['email'],static function():void {});$GLOBALS['token']=$token;
$mode=$settings['mode'];$outcome=null;$error=null;
try{$outcome=NewsletterConfirmation::confirm($capability,$token);}catch(Throwable $caught){$error=$caught;}
if(in_array($mode,['prepare-retry','bind-retry'],true)) {
    $check('pre-execution-rejection-no-write-or-notification',$error instanceof NewsletterConfirmationWriteRejected
        &&$GLOBALS['mailAttempts']===[]&&$GLOBALS['successfulInserts']===0&&!in_array('insert-attempt',$GLOBALS['trace'],true));
    $check('pre-execution-rejection-retry-still-pending',$capability->inspect($token)['email']===strtolower($settings['email']));
    $GLOBALS['insertPrepareOk']=true;$GLOBALS['insertBindOk']=true;
    $outcome=NewsletterConfirmation::confirm($capability,$token);$error=null;
}
if(in_array($mode,['execute-false','execute-false-committed','unknown-write','unknown-affected-rows','lookup-failure'],true)) {
    $check('uncertain-outcome-denied-and-no-mail',$error instanceof RuntimeException&&$GLOBALS['mailAttempts']===[]
        &&$reject(static fn()=>$capability->inspect($token),InvalidArgumentException::class));
}else {
    $check('canonical-result',$error===null&&$outcome===($mode==='existing'?'EXISTING':'INSERTED'));
    $check('only-one-successful-insert',$GLOBALS['successfulInserts']===($mode==='existing'?0:1));
    $expectedMails=$mode==='existing'?0:2;
    $check('original-notifications-only-after-insert',count($GLOBALS['mailAttempts'])===$expectedMails
        &&array_filter($GLOBALS['mailAttempts'],static fn(array $mail):bool=>$mail['tokenStillPending']||$mail['successfulInserts']!==1)===[]);
    if($expectedMails===2) {
        $check('original-confirmation-identities',array_column($GLOBALS['mailAttempts'],'to')===['atencio.usuari@formacio.prisma.cat',strtolower($settings['email'])]
            &&$GLOBALS['mailAttempts'][0]['headers'][1]==='atencio.usuari@formacio.prisma.cat'
            &&$GLOBALS['mailAttempts'][1]['headers'] === ["Atenció a l'usuari",'atencio.usuari@formacio.prisma.cat','atencio.usuari@formacio.prisma.cat']);
        $check('email-escaped-in-html',str_contains($GLOBALS['mailAttempts'][1]['html'],'newsletter+tag&amp;unit@example.test'));
    }
}
$before=[count($GLOBALS['sql']),count($GLOBALS['mailAttempts'])];
$check('replay-has-no-db-or-mail',$reject(static fn()=>NewsletterConfirmation::confirm($capability,$token),InvalidArgumentException::class)
    &&$before===[count($GLOBALS['sql']),count($GLOBALS['mailAttempts'])]);
$check('only-prepared-normalized-email-bindings',count($GLOBALS['sql'])>=count($GLOBALS['bindings'])&&$GLOBALS['bindings']!==[]
    &&array_filter($GLOBALS['bindings'],static fn(array $binding):bool=>$binding!==['s',strtolower($settings['email'])])===[]);
$check('connection-always-released',count(array_filter($GLOBALS['trace'],static fn(string $event):bool=>$event==='db-connected'))
    ===count(array_filter($GLOBALS['trace'],static fn(string $event):bool=>$event==='db-disconnected')));
if($mode==='existing')$check('existing-address-only-select',$GLOBALS['sql']===['SELECT mail FROM mailing WHERE mail=?']);
if($mode==='inserted')$check('canonical-prepared-sql',$GLOBALS['sql']===['SELECT mail FROM mailing WHERE mail=?','INSERT INTO mailing (mail) VALUES (?)']);
if($mode==='execute-false-committed') {
    $token=$capability->issue($settings['email'],static function():void {});$GLOBALS['token']=$token;
    $check('fresh-generation-resolves-lost-ack-through-existing-db-row',NewsletterConfirmation::confirm($capability,$token)==='EXISTING'
        &&$GLOBALS['successfulInserts']===1&&$GLOBALS['mailAttempts']===[]);
}
PHP);
        $record('controller-' . $mode, $result);
    }

    $endpointBody = <<<'PHP'
$capability=new NewsletterConfirmationCapability();$GLOBALS['capability']=$capability;
$token=$capability->issue($settings['email'],static function():void {});$GLOBALS['token']=$token;
$GLOBALS['storeBefore']=$snapshot($settings['runtime'].'/private');$extra['storeBefore']=$GLOBALS['storeBefore'];
$extra['token']=$token;
$csrf=str_repeat('b',64);
if($settings['session']??true){
    session_name('PRISMA_NEWSLETTER_CONFIRMATION');session_id(str_repeat('a',32));session_start();
    $_SESSION['newsletter_csrf']=$csrf;session_write_close();
    $_COOKIE['PRISMA_NEWSLETTER_CONFIRMATION']=str_repeat('a',32);
}
if($settings['method']==='POST')$_POST=['token'=>$token,'csrf'=>$csrf];else $_GET=['token'=>$token];
switch($settings['variant']??'valid') {
    case 'old-mail':$_GET=['mail'=>'sensitive-marker@example.test'];break;
    case 'array-token':$_GET=['token'=>[$token]];break;
    case 'unknown-token':$_GET=['token'=>str_repeat('0',64)];break;
    case 'extra-query':$_GET=['token'=>$token,'mail'=>$settings['email']];break;
    case 'missing-csrf':unset($_POST['csrf']);break;
    case 'wrong-csrf':$_POST['csrf']=str_repeat('c',64);break;
    case 'array-csrf':$_POST['csrf']=[$csrf];break;
    case 'post-query':$_GET=['token'=>$token];break;
    case 'extra-post':$_POST['confirmed']='1';break;
    case 'stale':$capability->issue($settings['email'],static function():void {});$extra['storeBefore']=$snapshot($settings['runtime'].'/private');break;
}
require $settings['runtime'].'/public/mailing/subscripcio.php';
PHP;
    foreach ([
        'preview'=>[[],200],
        'historical-mail'=>[['variant'=>'old-mail'],200],
        'array-token'=>[['variant'=>'array-token'],422],
        'unknown-token'=>[['variant'=>'unknown-token'],422],
        'mixed-query'=>[['variant'=>'extra-query'],422],
        'stale-generation'=>[['variant'=>'stale'],422],
        'stale-post'=>[['method'=>'POST','variant'=>'stale'],422],
        'head'=>[['method'=>'HEAD'],405],
        'csrf-missing'=>[['method'=>'POST','variant'=>'missing-csrf'],403],
        'csrf-invalid'=>[['method'=>'POST','variant'=>'wrong-csrf'],403],
        'csrf-array'=>[['method'=>'POST','variant'=>'array-csrf'],403],
        'csrf-session-absent'=>[['method'=>'POST','session'=>false],403],
        'cross-origin'=>[['method'=>'POST','origin'=>'https://attacker.invalid'],403],
        'http-origin'=>[['method'=>'POST','origin'=>'http://web-dev.prisma.cat'],403],
        'post-query'=>[['method'=>'POST','variant'=>'post-query'],422],
        'extra-post'=>[['method'=>'POST','variant'=>'extra-post'],422],
        'host-environment-mismatch'=>[['host'=>'www.prisma.cat'],403],
    ] as $name=>[$case,$status]) {
        $result=$run($case,$endpointBody);$record('endpoint-'.$name,$result);
        $check('endpoint-'.$name.'-expected-status',($result['status']??0)===$status);
        $check('endpoint-'.$name.'-no-db-or-mail',($result['sql']??null)===[]&&($result['trace']??null)===[]&&($result['mailAttempts']??null)===[]);
        $check('endpoint-'.$name.'-security-store-read-only',($result['store']??null)===($result['extra']['storeBefore']??false));
        if($name==='preview') {
            $check('preview-explicit-post-form',str_contains($result['body'],'action="/mailing/subscripcio.php" method="post"')
                &&str_contains($result['body'],'name="token" value="'.$result['extra']['token'].'"')&&str_contains($result['body'],'name="csrf"'));
            $cookie=$result['cookie'];
            $check('preview-isolated-secure-session',$result['sessionName']==='PRISMA_NEWSLETTER_CONFIRMATION'
                &&$cookie['path']==='/mailing/'&&$cookie['secure']&&$cookie['httponly']&&$cookie['samesite']==='Lax');
        }
        if($name==='historical-mail')$check('historical-mail-not-reflected',!str_contains($result['body'],'sensitive-marker'));
    }
    foreach (['development'=>'web-dev.prisma.cat','preproduction'=>'web-pre.prisma.cat','production'=>'www.prisma.cat'] as $env=>$host) {
        $result=$run(['env'=>$env,'host'=>$host,'method'=>'POST','origin'=>'https://'.$host],$endpointBody);
        $record('endpoint-valid-post-'.$env,$result);
        $check('endpoint-valid-post-'.$env.'-writes-once-after-csrf',($result['status']??0)===200&&$result['successfulInserts']===1
            &&count($result['mailAttempts'])===2&&$result['pending']===false&&str_contains($result['body'],'ha quedat enregistrada'));
    }
} finally { $remove($temp); }
$failed=array_keys(array_filter($results,static fn(bool $ok):bool=>!$ok));
echo json_encode(['scope'=>'ACTUAL_NEWSLETTER_CONFIRMATION_SOURCE_WITH_OFFLINE_DEPENDENCY_DOUBLES',
    'php'=>PHP_VERSION,'passed'=>count($results)-count($failed),'total'=>count($results),'failed'=>$failed,
    'failureDetails'=>$details,'mysqlExecuted'=>false,'smtpExecuted'=>false,
    'actualHandlerExecuted'=>true,'hostingVerified'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[]?0:1);
