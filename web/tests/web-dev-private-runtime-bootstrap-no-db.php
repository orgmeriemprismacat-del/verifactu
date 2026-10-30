<?php
declare(strict_types=1);
/** Execute the actual hosting template with synthetic INI files, without I/O services. */
$source=dirname(__DIR__).'/config/hosting/web-dev-runtime-bootstrap.php';
$required=['SIF_ENV','WEB_DB_HOST','WEB_DB_PORT','WEB_DB_NAME','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DEV_PREFLIGHT_TOKEN'];
// The inline finite catalog is the deployed contract; no private/runtime file
// or generated catalog is needed to run this suite.
$template=file_get_contents($source);
preg_match_all('/[\'"]([A-Z][A-Z0-9_]+)[\'"]\s*=>\s*[\'"]/', $template, $catalogMatches);
$keys=array_values(array_unique(array_merge($required,$catalogMatches[1])));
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
$run=static function(array $case) use($template,$keys,$valid,$temp):array {
    $runtime=$temp.'/case-'.bin2hex(random_bytes(5));$root=$runtime.'/htdocs';
    mkdir($root.'/private/config',0700,true);mkdir($root.'/public',0700);
    $bootstrap=$root.'/private/config/web-runtime-bootstrap.php';
    $secrets=$root.'/private/config/runtime-secrets.ini';
    file_put_contents($bootstrap,$template);chmod($bootstrap,0600);
    $values=($case['values']??[])+$valid;
    foreach($values as $key=>$value)if($value==='@PUBLIC_PATH@')$values[$key]=$root.'/public/unsafe-private-state';
    foreach($case['omit']??[] as $key)unset($values[$key]);
    $raw='';foreach($values as $key=>$value)$raw.=$key.' = '.($key==='WEB_UC020B_PENDING_CATALOG_JSON'
        &&str_contains($value,'"')?$value:'"'.str_replace('"','\\"',$value).'"')."\n";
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
$assert=static function(string $name,array $case,bool $accepted,?array $expected=null)use($run,$check,$keys,&$details):void {
    $result=$run($case);
    $clean=$result['exit']===0&&$result['stderr']===''&&isset($result['environment']);
    $check($name.'-executes-cleanly',$clean);if(!$clean){$details[$name]=$result;return;}
    $check($name.'-status',$result['status']===($accepted?200:503));
    $check($name.'-bounded-response',$accepted?$result['body']==='':$result['body']==='El servei no està disponible temporalment.');
    $check($name.'-no-global-server-or-file-mutation',$result['serverUnchanged']&&$result['envSuperglobalUnchanged']
        &&$result['globalKeysUnchanged']&&$result['filesUnchanged']);
    $expectedEnvironment=$accepted?array_replace(array_fill_keys($keys,false),$expected??[]):$result['environmentBefore'];
    $check($name.'-atomic-environment',$result['environment']===$expectedEnvironment);
};
try {
    $check('finite-reviewed-catalog-has-117-keys',count($keys)===117);
    $check('dev-default-on-flags-are-optional',in_array('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED',$keys,true)
        &&in_array('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED',$keys,true));
    $assert('valid-seven-key-import',[],true,$valid);
    $assert('large-valid-comment-file-over-32k',['prefix'=>str_repeat('; synthetic comment padding'."\n",2048)],true,$valid);
    $optional=array_fill_keys(array_diff($keys,$required),'');
    $assert('all-optional-explicit-blanks-are-not-configured',['values'=>$optional],true,$valid+$optional);
    $assert('inactive-bundles-require-no-optional-secrets',['values'=>['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0',
        'UC111_PORTAL_EVIDENCE_ENABLED'=>'0','SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'0']],true,$valid+
        ['UC107_CONFIRMATION_RECOVERY_ENABLED'=>'0','UC111_PORTAL_EVIDENCE_ENABLED'=>'0','SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'0']);
    $assert('optional-existing-empty-wins',['values'=>['SIF_INTERNAL_API_SECRET'=>str_repeat('i',32)],
        'existing'=>['SIF_INTERNAL_API_SECRET'=>'']],true,$valid+['SIF_INTERNAL_API_SECRET'=>'']);
    $assert('valid-existing-optional-overrides-invalid-ini',['values'=>['SIF_INTERNAL_API_SECRET'=>'too-short'],
        'existing'=>['SIF_INTERNAL_API_SECRET'=>str_repeat('i',32)]],true,$valid+['SIF_INTERNAL_API_SECRET'=>str_repeat('i',32)]);
    $assert('inactive-secret-still-validates-before-import',['values'=>['UC111_PORTAL_EVIDENCE_ENABLED'=>'0',
        'UC111_PORTAL_EVIDENCE_HMAC_SECRET'=>'too-short']],false);
    $assert('late-catalog-secret-failure-does-not-partially-import',['values'=>['WEB_UC116_SIF_SECRET'=>'too-short']],false);
    $assert('missing-optional-existing-value-preserved',['existing'=>['WEB_DEV_SMTP_MODE'=>'mock']],true,$valid+['WEB_DEV_SMTP_MODE'=>'mock']);
    $bundles=[
        'pay-api'=>['SIF_INTERNAL_API_BASE_URL'=>'https://pay-dev.prisma.cat','SIF_INTERNAL_API_KEY_ID'=>'synthetic-web-key',
            'SIF_INTERNAL_API_SECRET'=>str_repeat('i',32),'SIF_INTERNAL_API_ALLOW_HTTP'=>'0',
            'SIF_REDSYS_INTENT_API_URL'=>'https://pay-dev.prisma.cat/api/redsys/intents/create.php',
            'SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH'=>'/api/redsys/intents/create.php',
            'SIF_REDSYS_INTENT_ACTOR_ID'=>'synthetic-web-actor','SIF_REDSYS_INTENT_ACTOR_ROLES'=>'WEB_CHECKOUT,INTERNAL_API'],
        'sandbox-redsys'=>['REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:25443/sis/realizarPago',
            'SIF_REDSYS_PAYMENT_URL'=>'https://sis-t.redsys.es:25443/sis/realizarPago',
            'SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/api/redsys/callback.php',
            'SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>'sis-t.redsys.es','SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay-dev.prisma.cat'],
        'smtp'=>['WEB_DEV_SMTP_MODE'=>'mock','WEB_DEV_SMTP_TEST_RECIPIENT'=>'synthetic-unit@example.test'],
        'smtp-consumer-normalization'=>['WEB_DEV_SMTP_MODE'=>' MOCK '],
        'staff-role-consumer-normalization'=>['UC107_CONFIRMATION_RECOVERY_STAFF_ROLES'=>'secretaria, staff_admin'],
        'private-review-path'=>['SIF_GROUP_LEGACY_REVIEW_DIR'=>'/var/prisma/synthetic-private/review',
            'SIF_TALLER_LEGACY_REVIEW_DIR'=>'/var/prisma/synthetic-private/taller'],
        'bounded-numbers'=>['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS'=>'300','SIF_NOVICE_EVIDENCE_MAX_BYTES'=>'1048576',
            'SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS'=>'3600'],
        'web-origins'=>['UC111_EVIDENCE_WEB_BASE_URL'=>'https://web-dev.prisma.cat',
            'WEB_ALLOWED_ORIGINS'=>'https://web-dev.prisma.cat,https://pay-dev.prisma.cat'],
        'signed-private-protocol'=>['UC107_RECOVERY_PORTAL_HMAC_SECRET'=>str_repeat('p',32),
            'UC107_RECOVERY_SECRETARY_HMAC_SECRET'=>str_repeat('s',32),'UC111_PORTAL_EVIDENCE_HMAC_SECRET'=>str_repeat('e',32)],
        'finite-structured-values'=>['PRISMA_ENV'=>'development','SIF_AEAT_PRODUCTION_ENABLED'=>'0',
            'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL'=>'2026-12-31',
            'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST'=>str_repeat('a',64).','.str_repeat('b',64),
            'SIF_NOVICE_EVIDENCE_ALLOWED_MIME'=>'application/pdf,image/jpeg,image/png',
            'WEB_UC020B_PENDING_CATALOG_JSON'=>'{"synthetic":1}',
            'WEB_UC020B_SIF_STAGE_URL'=>'https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php'],
    ];
    foreach($bundles as$name=>$values)$assert('optional-valid-'.$name,['values'=>$values],true,$valid+$values);
    foreach(['SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS'=>[300,2592000],
        'WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS'=>[60,900],'SIF_NOVICE_EVIDENCE_MAX_BYTES'=>[1,5242880]]as$key=>[$minimum,$maximum]) {
        foreach([$minimum,$maximum]as$number)$assert('optional-number-boundary-'.$key.'-'.$number,
            ['values'=>[$key=>(string)$number]],true,$valid+[$key=>(string)$number]);
        foreach([$minimum-1,$maximum+1]as$number)$assert('optional-number-out-of-range-'.$key.'-'.$number,['values'=>[$key=>(string)$number]],false);
    }
    foreach(['true','false','on','off','1','0']as$value)$assert('optional-consumer-boolean-'.$value,
        ['values'=>['WEB_CATALOG_READ_ONLY_ENABLED'=>$value]],true,$valid+['WEB_CATALOG_READ_ONLY_ENABLED'=>$value]);
    foreach([24,32]as$bytes){$key=base64_encode(str_repeat('s',$bytes));
        $assert('optional-sandbox-key-'.$bytes,['values'=>['REDSYS_MERCHANT_KEY'=>$key]],true,$valid+['REDSYS_MERCHANT_KEY'=>$key]);}
    $assert('optional-invalid-sandbox-key',['values'=>['REDSYS_MERCHANT_KEY'=>base64_encode(str_repeat('s',16))]],false);
    foreach([['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET'],
        ['UC111_PORTAL_EVIDENCE_HMAC_SECRET','UC107_RECOVERY_PORTAL_HMAC_SECRET'],
        ['UC111_PORTAL_EVIDENCE_HMAC_SECRET','SIF_INTERNAL_API_SECRET']]as$index=>[$left,$right])
        $assert('optional-protocol-key-reuse-'.$index,['values'=>[$left=>str_repeat('r',32),$right=>str_repeat('r',32)]],false);
    foreach([32,4096]as$length)$assert('optional-hmac-boundary-'.$length,
        ['values'=>['SIF_INTERNAL_API_SECRET'=>str_repeat('h',$length)]],true,$valid+['SIF_INTERNAL_API_SECRET'=>str_repeat('h',$length)]);
    foreach([
        'api-production-origin'=>['SIF_INTERNAL_API_BASE_URL'=>'https://pay.prisma.cat'],
        'api-preproduction-origin'=>['SIF_INTERNAL_API_BASE_URL'=>'https://pay-pre.prisma.cat'],
        'api-http'=>['SIF_INTERNAL_API_BASE_URL'=>'http://pay-dev.prisma.cat'],
        'api-credentials'=>['SIF_INTERNAL_API_BASE_URL'=>'https://user:password@pay-dev.prisma.cat'],
        'api-query'=>['SIF_REDSYS_INTENT_API_URL'=>'https://pay-dev.prisma.cat/api/redsys/intents/create.php?secret=x'],
        'api-fragment'=>['SIF_REDSYS_INTENT_API_URL'=>'https://pay-dev.prisma.cat/api/redsys/intents/create.php#x'],
        'api-production-endpoint'=>['SIF_REDSYS_INTENT_API_URL'=>'https://pay.prisma.cat/api/redsys/intents/create.php'],
        'production-redsys'=>['REDSYS_GATEWAY_URL'=>'https://sis.redsys.es/sis/realizarPago'],
        'wrong-sandbox-port'=>['REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:443/sis/realizarPago'],
        'wrong-sandbox-path'=>['SIF_REDSYS_PAYMENT_URL'=>'https://sis-t.redsys.es:25443/sis/other'],
        'production-pay-host'=>['SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay.prisma.cat'],
        'production-gateway-host'=>['SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>'sis.redsys.es'],
        'wrong-callback'=>['SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/api/redsys/other.php'],
        'production-callback'=>['SIF_REDSYS_CALLBACK_URL'=>'https://pay.prisma.cat/api/redsys/callback.php'],
        'short-hmac'=>['SIF_INTERNAL_API_SECRET'=>str_repeat('h',31)],
        'oversize-hmac'=>['SIF_INTERNAL_API_SECRET'=>str_repeat('h',4097)],
        'invalid-flag'=>['UC111_PORTAL_EVIDENCE_ENABLED'=>'enabled'],
        'invalid-flag-number'=>['SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'2'],
        'invalid-email'=>['WEB_DEV_SMTP_TEST_RECIPIENT'=>'not-an-email'],
        'smtp-live-mode'=>['WEB_DEV_SMTP_MODE'=>'live'],
        'relative-private-path'=>['SIF_GROUP_LEGACY_REVIEW_DIR'=>'relative/path'],
        'traversal-private-path'=>['SIF_GROUP_LEGACY_REVIEW_DIR'=>'/var/prisma/../public'],
        'public-private-path'=>['SIF_GROUP_LEGACY_REVIEW_DIR'=>'@PUBLIC_PATH@'],
        'scheme-private-path'=>['SIF_GROUP_LEGACY_REVIEW_DIR'=>'php://memory'],
        'negative-ttl'=>['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS'=>'-1'],
        'oversize-ttl'=>['WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS'=>'901'],
        'nonnumeric-size'=>['SIF_NOVICE_EVIDENCE_MAX_BYTES'=>'one-megabyte'],
        'signed-path-traversal'=>['SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH'=>'/api/redsys/../intents/create.php'],
        'signed-path-query'=>['SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH'=>'/api/redsys/intents/create.php?x=1'],
        'invalid-roles'=>['SIF_REDSYS_INTENT_ACTOR_ROLES'=>'ADMIN,invalid role'],
        'invalid-identifier'=>['SIF_INTERNAL_API_KEY_ID'=>'invalid key id'],
        'production-web-origin'=>['UC111_EVIDENCE_WEB_BASE_URL'=>'https://www.prisma.cat'],
        'mixed-production-origin'=>['WEB_ALLOWED_ORIGINS'=>'https://web-dev.prisma.cat,https://pay.prisma.cat'],
        'optional-unknown-key'=>['SIF_INTERNAL_API_UNREVIEWED_SECRET'=>'synthetic'],
        'production-env-alias'=>['PRISMA_ENV'=>'production'],
        'aeat-production-enabled'=>['SIF_AEAT_PRODUCTION_ENABLED'=>'1'],
        'aeat-production-mode'=>['SIF_AEAT_MODE'=>'production'],
        'invalid-calendar-date'=>['GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL'=>'2026-02-31'],
        'invalid-hash-list'=>['GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST'=>str_repeat('g',64)],
        'invalid-mime-list'=>['SIF_NOVICE_EVIDENCE_ALLOWED_MIME'=>'application/x-php'],
        'invalid-json'=>['WEB_UC020B_PENDING_CATALOG_JSON'=>'not-json'],
        'json-array-not-object'=>['WEB_UC020B_PENDING_CATALOG_JSON'=>'[]'],
        'wrong-stage-endpoint'=>['WEB_UC020B_SIF_STAGE_URL'=>'https://pay-dev.prisma.cat/api/unreviewed/stage.php'],
    ]as$name=>$values)$assert('optional-invalid-'.$name,['values'=>$values],false);
    foreach(['<PENDING_REVIEWED_SECRET_32_OR_MORE_CHARACTERS>','{{SYNTHETIC_SECRET_PLACEHOLDER_32_CHARACTERS}}','CHANGE_ME_SYNTHETIC_SECRET_32_CHARACTERS']as$index=>$placeholder)
        $assert('optional-generic-placeholder-'.$index,['values'=>['SIF_INTERNAL_API_SECRET'=>$placeholder]],false);
    $assert('invalid-existing-optional-value-is-atomic',['existing'=>['SIF_INTERNAL_API_BASE_URL'=>'https://pay.prisma.cat']],false);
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
        'oversize-ini'=>['raw'=>str_repeat('x',131073)],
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
    foreach(array_diff($required,['WEB_DB_PORT'])as$key)$assert('missing-required-'.$key,['omit'=>[$key]],false);
    $absent=array_fill_keys($keys,false);
    $assert('cli-without-http-skips-missing-file',['cli'=>true,'attack'=>'missing-secrets'],true,$absent);
    $assert('cli-without-http-skips-invalid-file',['cli'=>true,'raw'=>"[invalid]\nUNKNOWN=synthetic\n"],true,$absent);
    $assert('cli-without-http-skips-unsafe-layout',['cli'=>true,'attack'=>'wrong-layout'],true,$absent);
    $expected=$absent;$expected['WEB_DB_PASSWORD']='';
    $assert('cli-preserves-existing-empty-value',['cli'=>true,'attack'=>'missing-secrets','existing'=>['WEB_DB_PASSWORD'=>'']],true,$expected);
}finally{$remove($temp);}
$failed=array_keys(array_filter($results,static fn(bool $ok):bool=>!$ok));
echo json_encode(['scope'=>'ACTUAL_WEB_DEV_PRIVATE_RUNTIME_BOOTSTRAP_WITH_SYNTHETIC_INI',
    'php'=>PHP_VERSION,'catalogKeys'=>count($keys),'sourceSha256'=>hash('sha256',$template),
    'passed'=>count($results)-count($failed),'total'=>count($results),'failed'=>$failed,
    'failureDetails'=>$details,'realSecretsRead'=>false,'databaseExecuted'=>false,'mailExecuted'=>false,'networkExecuted'=>false],
    JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed===[]?0:1);
