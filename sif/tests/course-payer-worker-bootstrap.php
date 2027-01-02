<?php
declare(strict_types=1);

// Execute each case in a fresh CLI process, using the real worker and loader.
// The only database settings are deliberately invalid, so config rejects them
// before any PDO connection or external effect. No live credentials are used.
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
$case=$argv[1]??'';
$cases=[
    'ini'=>['development','1',true],
    'env-only'=>['development','1',true],
    'ini-disabled'=>['development','0',false],
    'disabled'=>['development','0',false],
    'pre'=>['preproduction','1',false],
    'production'=>['production','1',false],
    'missing'=>[false,false,false],
    'invalid-args'=>['development','1',false],
    'reconcile'=>['development','1',true],
];
if (!isset($cases[$case])) throw new InvalidArgumentException('Unknown worker bootstrap case');
foreach (array_keys(getenv()) as $key) {
    if (str_starts_with($key,'SIF_')||str_starts_with($key,'UC014_')) putenv($key);
}
$root=dirname(__DIR__);
$worker=$root.'/bin/course-payer-v2.php';
$dir=sys_get_temp_dir().'/payer-worker-test-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create private fixture');
$file=$dir.'/runtime-secrets.ini';
[$env,$gate,$configExpected]=$cases[$case];
$values=[
    'SIF_ENV'=>$env,
    'SIF_PAYER_V2_WORKER_DEV'=>$gate,
    'SIF_AEAT_ENABLED'=>'0',
    'SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_DB_DSN'=>'mysql:host=invalid.invalid;dbname=fixture_invalid',
    'SIF_DB_USER'=>'fixture_only',
    'SIF_DB_PASSWORD'=>'fixture-only-not-a-real-password',
];
putenv('SIF_RUNTIME_SECRETS_FILE='.$file);
if ($case==='env-only') {
    foreach ($values as $key=>$value) putenv($key.'='.$value);
} elseif ($case!=='missing') {
    $ini='';
    foreach ($values as $key=>$value) $ini.=$key.'="'.$value.'"'.PHP_EOL;
    if (file_put_contents($file,$ini)===false) throw new RuntimeException('Cannot write fixture');
    if (in_array($case,['ini-disabled','pre','production'],true)) {
        // The private INI must win over a stale enabled process environment.
        putenv('SIF_ENV=development');
        putenv('SIF_PAYER_V2_WORKER_DEV=1');
    }
}
$argv=match($case) {
    'invalid-args'=>[$worker,'--invalid'],
    'reconcile'=>[$worker,'--reconcile-directory',str_repeat('a',32)],
    default=>[$worker],
};
$argc=count($argv);
$_SERVER['argv']=$argv;
$_SERVER['argc']=$argc;

// The production CLI entry point exits on all these paths. Inspect the actual
// files it reached at shutdown, rather than copying the gate into the test.
register_shutdown_function(static function() use ($root,$file,$dir,$case,$env,$gate,$configExpected):void {
    $included=get_included_files();
    $runtime=defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')
        && in_array(realpath($root.'/config/load-runtime-secrets.php'),$included,true);
    $config=in_array(realpath($root.'/config/sif.php'),$included,true);
    $dbClassLoaded=class_exists(\Prisma\Sif\Database\ConnectionFactory::class,false);
    if (is_file($file)) unlink($file);
    rmdir($dir);
    if (!$runtime || getenv('SIF_ENV')!==$env || getenv('SIF_PAYER_V2_WORKER_DEV')!==$gate
        || $config!==$configExpected || $dbClassLoaded) {
        fwrite(STDERR,"FAIL worker bootstrap $case runtime=".(int)$runtime.' config='.(int)$config.' db='.(int)$dbClassLoaded.PHP_EOL);
        exit(1);
    }
    echo "PASS worker bootstrap $case (no database connection)\n";
    exit(0);
});
require $worker;
