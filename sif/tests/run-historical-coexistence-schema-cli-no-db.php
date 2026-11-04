<?php
declare(strict_types=1);

// Existing CLI input boundaries only. Synthetic unusable DSN, no bootstrap
// credentials, and no network/database access is needed for any accepted test.
if (PHP_SAPI!=='cli') exit(2);
$repo=dirname(__DIR__,2);
$plan=$repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_current91_c43.json';
$old=$repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_current90.json';
$base=['--coexistence-hold-schema','--reviewed-plan='.$plan,'--expected-plan-sha256='.hash_file('sha256',$plan),
    '--expected-schema=migration_lab_c43_cli','--expected-server-uuid=00000000-0000-4000-8000-000000000001'];
$cases=[
    'limit cannot silently select a historical prefix'=>[['--plan','--limit=90'],'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED'],
    'old90 plan cannot authorize source149'=>[['--plan','--reviewed-plan='.$old,
        '--expected-plan-sha256='.hash_file('sha256',$old)],'EXACT_CURRENT91_C43_PLAN_REQUIRED'],
    'old prefix confirmation cannot authorize149'=>[['--execute','--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',
        '--writers-quiesced'],'EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED'],
    'quiescence is explicit'=>[['--execute','--confirm=APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA'],
        'EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED'],
    'planning does not consume an execution confirmation'=>[['--plan',
        '--confirm=APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA'],'EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE'],
    'production physical target rejected'=>[['--plan','--expected-schema=factures'],'EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED'],
    'WEB physical target rejected'=>[['--plan','--expected-schema=web_dev'],'EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED'],
    'invalid server UUID rejected'=>[['--plan','--expected-server-uuid=not-a-uuid'],'EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED'],
    'reviewed plan checksum must match'=>[['--plan','--expected-plan-sha256='.str_repeat('0',64)],'PRIVATE_REVIEW_FILE_CONTENT_CHANGED'],
];
$environment=['SIF_ENV'=>'test','SIF_DB_DSN'=>'mysql:host=127.0.0.1;port=1;dbname=migration_lab_c43_cli;charset=utf8mb4',
    'SIF_DB_USER'=>'synthetic','SIF_DB_PASSWORD'=>'synthetic-unusable-value'];
foreach (['LD_LIBRARY_PATH','PHP_INI_SCAN_DIR','PHPRC'] as $loaderKey) {
    $loaderValue=getenv($loaderKey);
    if (is_string($loaderValue) && $loaderValue!=='') $environment[$loaderKey]=$loaderValue;
}
$passed=0;$failed=[];
foreach ($cases as $name=>[$extras,$expected]) {
    $options=[];foreach (array_merge($base,$extras) as $value) $options[explode('=',$value,2)[0]]=$value;
    $process=proc_open([PHP_BINARY,$repo.'/sif/scripts/apply-structure-migration-prefix.php',...array_values($options)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$repo,$environment);
    if (!is_resource($process)) throw new RuntimeException('PURE_CLI_SUBPROCESS_REQUIRED');
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    $response=json_decode($stderr,true);
    if ($exit!==2 || $stdout!=='' || !is_array($response) || ($response['error_code']??null)!==$expected
        || ($response['application_allowed']??null)!==false || str_contains($stderr,'synthetic-unusable-value'))
        $failed[]=$name;
    else ++$passed;
}
echo json_encode(['status'=>$failed===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failed,
    'preconnection_argument_rejections_only'=>true,'real_database_credentials_provided'=>false],JSON_THROW_ON_ERROR)."\n";
exit($failed===[]?0:1);
