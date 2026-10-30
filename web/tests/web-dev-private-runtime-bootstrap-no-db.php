<?php
declare(strict_types=1);
/** Execute the actual hosting template with synthetic INI files, without I/O services. */
$source=dirname(__DIR__).'/config/hosting/web-dev-runtime-bootstrap.php';
$keys=['SIF_ENV','WEB_DB_HOST','WEB_DB_PORT','WEB_DB_NAME','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DEV_PREFLIGHT_TOKEN'];
$valid=['SIF_ENV'=>'development','WEB_DB_HOST'=>'synthetic-db.example.test','WEB_DB_PORT'=>'3307',
    'WEB_DB_NAME'=>'web_dev','WEB_DB_USER'=>'synthetic_web_user','WEB_DB_PASSWORD'=>'synthetic-password',
    'WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('synthetic-token-',3)];
$temp=sys_get_temp_dir().'/prisma-bootstrap-unit-'.bin2hex(random_bytes(8));mkdir($temp,0700);
$remove=static function(string $path) use (&$remove):void {
    if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path))unlink($path);return;}
    foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry)$remove($entry->getPathname());
    rmdir($path);
};
$results=[];$details=[];
$check=static function(string $name,bool $ok) use (&$results):void {$results[$name]=$ok;};
$run=static function(array $case) use($source,$keys,$valid,$temp):array {
    $runtime=$temp.'/case-'.bin2hex(random_bytes(5));$root=$runtime.'/htdocs';
    mkdir($root.'/private/config',0700,true);mkdir($root.'/public',0700);
    $bootstrap=$root.'/private/config/web-runtime-bootstrap.php';
    $secrets=$root.'/private/config/runtime-secrets.ini';
    copy($source,$bootstrap);chmod($bootstrap,0600);
    $values=($case['values']??[])+$valid;
    foreach($case['omit']??[] as $key)unset($values[$key]);
    $raw='';foreach($values as $key=>$value)$raw.=$key.' = "'.str_replace('"','\\"',$value).'"'."\n";
    if(isset($case['raw']))$raw=$case['raw'];
    $raw=($case['prefix']??'').$raw.($case['suffix']??'');
    file_put_contents($secrets,$raw);chmod($secrets,0600);
    $attack=$case['attack']??'';
    if($attack==='missing-secrets')unlink($secrets);
    elseif($attack==='secrets-directory'){unlink($secrets);mkdir($secrets,0700);}
    elseif($attack==='secrets-mode')chmod($secrets,0640);
    elseif($attack==='bootstrap-mode')chmod($bootstrap,0666);
    elseif($attack==='root-mode')chmod($root,0777);
    elseif($attack==='private-mode')chmod($root.'/private',0770);
    elseif($attack==='config-mode')chmod($root.'/private/config',0770);
    elseif($attack==='public-mode')chmod($root.'/public',0777);
    elseif(in_array($attack,['secrets-symlink','bootstrap-symlink','secrets-hardlink','bootstrap-hardlink'],true)) {
        $target=str_starts_with($attack,'secrets')?$secrets:$bootstrap;
        $outside=$runtime.'/outside-file';copy($target,$outside);chmod($outside,0600);unlink($target);
        if(str_ends_with($attack,'symlink'))symlink($outside,$target);else link($outside,$target);
    }elseif(in_array($attack,['public-symlink','private-symlink','config-symlink','root-symlink'],true)) {
        $target=match($attack){'public-symlink'=>$root.'/public','private-symlink'=>$root.'/private',
            'config-symlink'=>$root.'/private/config',default=>$root};
        $outside=$runtime.'/outside-directory';rename($target,$outside);symlink($outside,$target);
    }elseif($attack==='wrong-layout') {
        rename($root.'/private/config',$root.'/private/other-config');
        $bootstrap=$root.'/private/other-config/web-runtime-bootstrap.php';
    }elseif($attack==='wrong-basename') {
        rename($bootstrap,$root.'/private/config/other-bootstrap.php');
        $bootstrap=$root.'/private/config/other-bootstrap.php';
    }
    $server=['HTTP_HOST'=>'web-dev.prisma.cat','REQUEST_METHOD'=>'GET','DOCUMENT_ROOT'=>$root.'/public'];
    foreach($case['server']??[] as $key=>$value){if($value===null)unset($server[$key]);else $server[$key]=$value;}
    if(($case['documentRoot']??'')==='root')$server['DOCUMENT_ROOT']=$root;
    elseif(($case['documentRoot']??'')==='relative')$server['DOCUMENT_ROOT']='htdocs/public';
    elseif(($case['documentRoot']??'')==='missing')$server['DOCUMENT_ROOT']=$runtime.'/absent';
    elseif(($case['documentRoot']??'')==='trailing')$server['DOCUMENT_ROOT']=$root.'/public/';
    if($case['cli']??false)$server=['DOCUMENT_ROOT'=>''];
    $settings=['keys'=>$keys,'existing'=>$case['existing']??[],'server'=>$server,'runtime'=>$runtime,'bootstrap'=>$bootstrap];
    $script=$runtime.'/run.php';
    file_put_contents($script,'<?php $settings='.var_export($settings,true).';'. <<<'PHP'
(static function(array $settings):void {
    foreach($settings['keys'] as $key)putenv($key);
    foreach($settings['existing'] as $key=>$value)putenv($key.'='.$value);
    putenv('UNIT_RAW_SECRET=synthetic-must-not-expand');
    $_SERVER=$settings['server'];
    $readEnvironment=static function()use($settings):array {
        $environment=[];foreach($settings['keys'] as $key)$environment[$key]=getenv($key);return $environment;
    };
    $snapshot=static function(string $root)use(&$snapshot):array {
        $state=[];
        foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry){
            $path=$entry->getPathname();clearstatcache(true,$path);$stat=lstat($path);
            if(is_link($path))$state[$path]=['link',readlink($path),$stat['mode'],$stat['nlink']];
            elseif(is_dir($path)){$state[$path]=['directory',$stat['mode']];$state+=$snapshot($path);}
            else $state[$path]=['file',hash_file('sha256',$path),$stat['mode'],$stat['nlink']];
        }
        ksort($state);return $state;
    };
    $environmentBefore=$readEnvironment();$serverBefore=$_SERVER;$envBefore=$_ENV;
    $globalsBefore=array_keys($GLOBALS);sort($globalsBefore);
    $filesBefore=$snapshot($settings['runtime']);
    ob_start();
    register_shutdown_function(static function()use($readEnvironment,$snapshot,$settings,$environmentBefore,$serverBefore,$envBefore,$globalsBefore,$filesBefore):void {
        $body=ob_get_clean();$globalsAfter=array_keys($GLOBALS);sort($globalsAfter);
        echo json_encode(['status'=>http_response_code()?:200,'body'=>$body,'environment'=>$readEnvironment(),
            'environmentBefore'=>$environmentBefore,'serverUnchanged'=>$_SERVER===$serverBefore,
            'envSuperglobalUnchanged'=>$_ENV===$envBefore,'globalKeysUnchanged'=>$globalsAfter===$globalsBefore,
            'filesUnchanged'=>$filesBefore===$snapshot($settings['runtime'])]);
    });
    require $settings['bootstrap'];
})($settings);
PHP);
    $process=proc_open([PHP_BINARY,$script],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$runtime);
    if(!is_resource($process))throw new RuntimeException('CHILD_PHP_UNAVAILABLE');
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    return(json_decode($out,true)??['raw'=>$out])+['exit'=>$exit,'stderr'=>$err];
};
$assert=static function(string $name,array $case,bool $accepted,?array $expected=null)use($run,$check,&$details):void {
    $result=$run($case);
    $clean=$result['exit']===0&&$result['stderr']===''&&isset($result['environment']);
    $check($name.'-executes-cleanly',$clean);if(!$clean){$details[$name]=$result;return;}
    $check($name.'-status',$result['status']===($accepted?200:503));
    $check($name.'-bounded-response',$accepted?$result['body']==='':$result['body']==='El servei no està disponible temporalment.');
    $check($name.'-no-global-server-or-file-mutation',$result['serverUnchanged']&&$result['envSuperglobalUnchanged']
        &&$result['globalKeysUnchanged']&&$result['filesUnchanged']);
    $check($name.'-atomic-environment',$result['environment']===($accepted?$expected:$result['environmentBefore']));
};
try {
    $assert('valid-seven-key-import',[],true,$valid);
    $defaults=$valid;$defaults['WEB_DB_PORT']='3306';
    $assert('port-default',['omit'=>['WEB_DB_PORT']],true,$defaults);
    foreach([32,256]as$length){$expected=$valid;$expected['WEB_DEV_PREFLIGHT_TOKEN']=str_repeat('x',$length);
        $assert('token-valid-'.$length,['values'=>['WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('x',$length)]],true,$expected);}
    $special='synthetic $cash;#=a\\b:/!?&${UNIT_RAW_SECRET}';$expected=$valid;$expected['WEB_DB_PASSWORD']=$special;
    $assert('password-raw-special-characters',['values'=>['WEB_DB_PASSWORD'=>$special]],true,$expected);
    $expected=$valid;$expected['WEB_DB_HOST']='[::1]';$expected['WEB_DB_PORT']='65535';
    $assert('ipv6-and-port-boundary',['values'=>['WEB_DB_HOST'=>'[::1]','WEB_DB_PORT'=>'65535']],true,$expected);
    $expected=$valid;$expected['WEB_DB_HOST']='existing-db.example.test';$expected['WEB_DB_PASSWORD']='synthetic-existing-password';
    $assert('existing-values-win',['existing'=>['WEB_DB_HOST'=>$expected['WEB_DB_HOST'],'WEB_DB_PASSWORD'=>$expected['WEB_DB_PASSWORD']]],true,$expected);
    $assert('all-existing-values-with-comment-only-file',['existing'=>$valid,'raw'=>'; synthetic intentionally supplied by the process'."\n"],true,$valid);
    $assert('existing-empty-password-wins-and-fails-without-fallback',['existing'=>['WEB_DB_PASSWORD'=>'']],false);
    $assert('missing-ini-password-with-existing-empty-value',['existing'=>['WEB_DB_PASSWORD'=>''],'omit'=>['WEB_DB_PASSWORD']],false);
    $assert('dns-host-case-insensitive',['server'=>['HTTP_HOST'=>'WEB-DEV.PRISMA.CAT']],true,$valid);
    $assert('https-default-port-accepted',['server'=>['HTTP_HOST'=>'web-dev.prisma.cat:443']],true,$valid);
    $assert('document-root-trailing-slash',['documentRoot'=>'trailing'],true,$valid);
    foreach([
        'wrong-host'=>['server'=>['HTTP_HOST'=>'www.prisma.cat']],
        'host-with-nonhttps-port'=>['server'=>['HTTP_HOST'=>'web-dev.prisma.cat:8443']],
        'missing-host'=>['server'=>['HTTP_HOST'=>null]],
        'invalid-method'=>['server'=>['REQUEST_METHOD'=>[]]],
        'missing-method'=>['server'=>['REQUEST_METHOD'=>null]],
        'document-root-exposes-private'=>['documentRoot'=>'root'],
        'relative-document-root'=>['documentRoot'=>'relative'],
        'missing-document-root'=>['documentRoot'=>'missing'],
        'array-document-root'=>['server'=>['DOCUMENT_ROOT'=>[]]],
    ]as$name=>$case)$assert($name,$case,false);
    foreach(['missing-secrets','secrets-directory','secrets-mode','bootstrap-mode','root-mode','private-mode','config-mode',
        'public-mode','secrets-symlink','bootstrap-symlink','secrets-hardlink','bootstrap-hardlink',
        'public-symlink','private-symlink','config-symlink','root-symlink','wrong-layout','wrong-basename']as$attack)$assert($attack,['attack'=>$attack],false);
    foreach([
        'empty-ini'=>['raw'=>''],
        'oversize-ini'=>['raw'=>str_repeat('x',32769)],
        'nul-ini'=>['raw'=>"SIF_ENV=development\0"],
        'unknown-key'=>['suffix'=>"UNKNOWN_SECRET=synthetic\n"],
        'duplicate-key'=>['suffix'=>"SIF_ENV=development\n"],
        'array-key'=>['suffix'=>"WEB_DB_PASSWORD[]=synthetic\n"],
        'section'=>['prefix'=>"[runtime]\n"],
        'invalid-syntax'=>['raw'=>"SIF_ENV=\"unterminated\n"],
        'production-environment'=>['values'=>['SIF_ENV'=>'production']],
        'wrong-database'=>['values'=>['WEB_DB_NAME'=>'web_pre']],
        'existing-production-wins-and-rejects'=>['existing'=>['SIF_ENV'=>'production']],
        'existing-empty-environment-wins-and-rejects'=>['existing'=>['SIF_ENV'=>'']],
        'existing-empty-user-wins-and-rejects'=>['existing'=>['WEB_DB_USER'=>'']],
        'existing-empty-host-wins-and-rejects'=>['existing'=>['WEB_DB_HOST'=>'']],
        'invalid-host-character'=>['values'=>['WEB_DB_HOST'=>'db host']],
        'overlong-host'=>['values'=>['WEB_DB_HOST'=>str_repeat('a',256)]],
        'blank-user'=>['values'=>['WEB_DB_USER'=>'  ']],
        'overlong-user'=>['values'=>['WEB_DB_USER'=>str_repeat('u',129)]],
        'overlong-password'=>['values'=>['WEB_DB_PASSWORD'=>str_repeat('p',4097)]],
        'token-too-short'=>['values'=>['WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('x',31)]],
        'token-too-long'=>['values'=>['WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('x',257)]],
        'token-space'=>['values'=>['WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('x',31).' ']],
        'token-nonascii'=>['values'=>['WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('x',32).'à']],
    ]as$name=>$case)$assert($name,$case,false);
    foreach(['WEB_DB_HOST'=>'<MYSQL_HOST_WEB_DEV>','WEB_DB_USER'=>'<MYSQL_USER_WEB_DEV>',
        'WEB_DB_PASSWORD'=>'<MYSQL_PASSWORD_WEB_DEV>','WEB_DEV_PREFLIGHT_TOKEN'=>'<GENERAR_TOKEN_PRIVAT_32_A_256_CARACTERS>']as$key=>$placeholder) {
        $assert('placeholder-rejected-'.$key,['values'=>[$key=>$placeholder]],false);
        $assert('existing-placeholder-rejected-'.$key,['existing'=>[$key=>$placeholder]],false);
        $assert('valid-existing-overrides-placeholder-'.$key,['values'=>[$key=>$placeholder],'existing'=>[$key=>$valid[$key]]],true,$valid);
    }
    foreach(['0','65536','-1','3306.0','abc','']as$index=>$port)$assert('invalid-port-'.$index,['values'=>['WEB_DB_PORT'=>$port]],false);
    foreach(array_diff($keys,['WEB_DB_PORT'])as$key)$assert('missing-required-'.$key,['omit'=>[$key]],false);
    $absent=array_fill_keys($keys,false);
    $assert('cli-without-http-skips-missing-file',['cli'=>true,'attack'=>'missing-secrets'],true,$absent);
    $assert('cli-without-http-skips-invalid-file',['cli'=>true,'raw'=>"[invalid]\nUNKNOWN=synthetic\n"],true,$absent);
    $assert('cli-without-http-skips-unsafe-layout',['cli'=>true,'attack'=>'wrong-layout'],true,$absent);
    $expected=$absent;$expected['WEB_DB_PASSWORD']='';
    $assert('cli-preserves-existing-empty-value',['cli'=>true,'attack'=>'missing-secrets','existing'=>['WEB_DB_PASSWORD'=>'']],true,$expected);
}finally{$remove($temp);}
$failed=array_keys(array_filter($results,static fn(bool $ok):bool=>!$ok));
echo json_encode(['scope'=>'ACTUAL_WEB_DEV_PRIVATE_RUNTIME_BOOTSTRAP_WITH_SYNTHETIC_INI',
    'php'=>PHP_VERSION,'passed'=>count($results)-count($failed),'total'=>count($results),'failed'=>$failed,
    'failureDetails'=>$details,'realSecretsRead'=>false,'databaseExecuted'=>false,'mailExecuted'=>false,'networkExecuted'=>false],
    JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[]?0:1);
