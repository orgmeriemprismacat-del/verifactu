<?php
declare(strict_types=1);
// Run each case in a fresh CLI process. No DB, API calls or real configuration.
// PHP CLI's php://input is empty, so the real endpoint must stop before PDO.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$endpoint=$argv[1]??'';
$case=$argv[2]??'';
$expected=[
    'ini' => [422,422], 'disabled' => [503,503], 'ini-disabled' => [503,503],
    'missing-secret' => [503,503],
    'env-only' => [422,422], 'missing-file' => [503,503],
    'pre' => [422,403], 'production' => [503,503], 'get' => [405,405],
];
if (!in_array($endpoint,['contact','current-invitation'],true)||!isset($expected[$case])) {
    throw new InvalidArgumentException('Usage: php course-payer-runtime-bootstrap.php contact|current-invitation CASE');
}
// Discard inherited SIF/OTP runtime only inside this standalone test process.
foreach (array_keys(getenv()) as $key) {
    if (str_starts_with($key,'SIF_')||str_starts_with($key,'UC014_')) putenv($key);
}
$dir=sys_get_temp_dir().'/payer-runtime-test-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create private fixture');
$file=$dir.'/runtime-secrets.ini';
$values=[
    'SIF_ENV'=>'development',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('a',64),
    'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('b',64),
    'SIF_AEAT_ENABLED'=>'0',
    'SIF_FISCAL_QR_ENABLED'=>'0',
    // No DB can be opened: CLI body is empty. The config requires the exact
    // logical DEV schema, but points to a deliberately non-resolving host.
    'SIF_DB_DSN'=>'mysql:host=invalid.invalid;dbname=sif_dev;charset=utf8mb4',
    'SIF_DB_USER'=>'fixture_only',
    'SIF_DB_PASSWORD'=>'fixture-only-not-a-real-password',
];
if (in_array($case,['disabled','ini-disabled'],true)) $values['SIF_PAYMENT_ACCESS_OTP_ENABLED']='0';
if ($case==='missing-secret') unset($values['UC014_COURSE_CHECKOUT_HMAC_SECRET']);
if ($case==='pre') {
    $values['SIF_ENV']='preproduction';
    $values['SIF_DB_DSN']='mysql:host=invalid.invalid;dbname=sif_pre;charset=utf8mb4';
}
if ($case==='production') $values['SIF_ENV']='production';
try {
    putenv('SIF_RUNTIME_SECRETS_FILE='.$file);
    if ($case==='ini-disabled') foreach ($values as $key=>$value) putenv($key.'='.($key==='SIF_PAYMENT_ACCESS_OTP_ENABLED'?'1':$value));
    if ($case==='env-only') {
        foreach ($values as $key=>$value) putenv($key.'='.$value);
    } elseif ($case!=='missing-file') {
        $ini='';
        foreach ($values as $key=>$value) $ini.=$key.'="'.$value.'"'.PHP_EOL;
        if (file_put_contents($file,$ini)===false) throw new RuntimeException('Cannot write fixture');
    }
    $_SERVER['REQUEST_METHOD']=$case==='get'?'GET':'POST';
    ob_start();
    try {
        require dirname(__DIR__).'/public/api/payment-access/'.$endpoint.'.php';
        $body=ob_get_contents();
        $status=http_response_code();
    } finally { ob_end_clean(); }
    $want=$expected[$case][$endpoint==='contact'?0:1];
    if ($status!==$want) throw new RuntimeException('Expected HTTP '.$want.', got '.var_export($status,true));
    $result=json_decode((string)$body,true,16,JSON_THROW_ON_ERROR);
    if (($result['ok']??null)!==false || !is_string($result['error']??null)
        || isset($result['result'])) throw new RuntimeException('Unexpected endpoint response');
    if ($case==='get') {
        if (defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) throw new RuntimeException('GET touched private runtime');
    } elseif (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
        throw new RuntimeException('Canonical runtime was not initialized');
    }
    echo "PASS $endpoint $case HTTP $status\n";
} finally {
    if (is_file($file)) unlink($file);
    rmdir($dir);
}
