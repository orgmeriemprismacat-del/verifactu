<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/notifications/database.php';
require_once dirname(__DIR__).'/app/ApplicationErrorNotificationJournal.php';
$db=notificationTestDatabase();$db->close();
$base='/workspace/work/notification-worker-'.bin2hex(random_bytes(6));
mkdir($base.'/app',0700,true);mkdir($base.'/cli');mkdir($base.'/private');mkdir($base.'/public');
$root=dirname(__DIR__);$passed=0;
function workerCheck(bool $condition,string $why):void{global$passed;if(!$condition)throw new RuntimeException($why);++$passed;}
try{
    foreach(['ApplicationErrorNotificationJournal','ApplicationErrorNotificationImporter','ApplicationErrorNotificationFeedProtocol',
        'IntranetRuntimeEnvironment','InvoiceReadDatabaseConnection','ConnexioIntranet','IntranetErrorNotificationProducer',
        'NotificationAudienceResolver','NotificacionsService','WebErrorNotificationClient']as$file)copy($root.'/app/'.$file.'.php',$base.'/app/'.$file.'.php');
    copy($root.'/cli/sync-application-error-notificacions.php',$base.'/cli/sync-application-error-notificacions.php');
    $id=ApplicationErrorNotificationJournal::append($base,'QA_WORKER','HIGH');
    $env=getenv();
    $env=array_merge($env,['SIF_ENV'=>'development','INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED'=>'1',
        'INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED'=>'0','INTRA_NOTIFICACIONS_EXPECTED_DB'=>'intra_dev',
        'SIF_LEGACY_INTRANET_DB_DSN'=>'mysql:host=127.0.0.1;port=13369;dbname=intra_dev;charset=utf8mb4',
        'SIF_LEGACY_INTRANET_DB_USER'=>'root','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'']);
    unset($env['INTRA_RUNTIME_SECRETS_FILE']);
    $run=static function(array $extra=[])use($base,$env):array{
        $p=proc_open([getenv('PHP_TEST_BINARY')?:PHP_BINARY,$base.'/cli/sync-application-error-notificacions.php'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,$base,array_merge($env,$extra));
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
        return[$code,$out,$err];
    };
    [$code,$out,$err]=$run();$summary=json_decode($out,true,8,JSON_THROW_ON_ERROR);
    workerCheck($code===0&&$err===''&&$summary['sources']['INTRANET']['projected']===1,'actual CLI imports local journal through real MySQL connection');
    $db=notificationTestDatabase();$stmt=$db->prepare("SELECT ID FROM notificacions WHERE ORIGEN_SISTEMA='INTRANET' AND ID_EVENT_ORIGEN=?");
    $stmt->bind_param('s',$id);$stmt->execute();$stmt->store_result();workerCheck($stmt->num_rows===1,'CLI persisted source ID');$stmt->close();$db->close();
    [$code,$out,$err]=$run();$summary=json_decode($out,true,8,JSON_THROW_ON_ERROR);
    workerCheck($code===0&&$summary['sources']['INTRANET']['projected']===0,'actual CLI restart uses checkpoint');
    $cursor=file_get_contents($base.'/private/notifications/intranet.cursor');
    ApplicationErrorNotificationJournal::append($base,'QA_WAITING','MEDIUM');
    workerCheck($run(['INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED'=>'0'])[0]===1,'disabled consumer refuses writes');
    workerCheck($run(['INTRA_NOTIFICACIONS_EXPECTED_DB'=>'intra_pre'])[0]===1,'non-DEV target refused');
    workerCheck(file_get_contents($base.'/private/notifications/intranet.cursor')===$cursor,'failed gates preserve pending cursor');
    [$code,$out]=$run();workerCheck($code===0&&json_decode($out,true)['sources']['INTRANET']['projected']===1,'pending event delivered after gate restored');
    echo "PASS: $passed real CLI worker/MySQL checks\n";
}finally{
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as$f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($base);
}
