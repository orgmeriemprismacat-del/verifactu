<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetRuntimeEnvironment.php';
$pay=['SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED','SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED',
    'SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED','SIF_PAYMENT_RECONCILE_ROLES',
    'SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED','SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED'];
$keys=array_merge(['SIF_ENV','SIF_AEAT_ENABLED','INTRA_UNKNOWN_UC004'], $pay);
$old=[];foreach($keys as $key){$old[$key]=getenv($key);putenv($key);}
$root=$_SERVER['DOCUMENT_ROOT']??null;unset($_SERVER['DOCUMENT_ROOT']);
$file=tempnam(sys_get_temp_dir(),'uc004-runtime-');$log=tempnam(sys_get_temp_dir(),'uc004-log-');
$oldLog=ini_get('error_log');ini_set('error_log',$log);
try {
    $values="SIF_ENV=development\nSIF_AEAT_ENABLED=0\nINTRA_UNKNOWN_UC004=1\n";
    foreach($pay as $key)$values.=$key."=never-import-fixture\n";
    file_put_contents($file,$values);
    if(!IntranetRuntimeEnvironment::load($file)||getenv('SIF_AEAT_ENABLED')!=='0')throw new RuntimeException('Runtime rejected safe configuration');
    foreach($pay as $key)if(getenv($key)!==false)throw new RuntimeException('PAY control imported');
    $text=file_get_contents($log);
    if(substr_count($text,'INTRA_RUNTIME_PAY_ONLY_KEYS_IGNORED')!==1||str_contains($text,'never-import-fixture')
        ||!str_contains($text,'INTRA_RUNTIME_UNKNOWN_KEY_IGNORED name=INTRA_UNKNOWN_UC004'))throw new RuntimeException('Incorrect redacted diagnostic');
    echo "PASS six misplaced PAY keys reported once, not imported; unknown keys and AEAT OFF preserved\n";
} finally {
    foreach($old as $key=>$value)putenv($key.($value===false?'':'='.$value));
    if($root!==null)$_SERVER['DOCUMENT_ROOT']=$root;
    ini_set('error_log',$oldLog);@unlink($file);@unlink($log);
}
