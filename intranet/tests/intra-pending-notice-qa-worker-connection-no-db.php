<?php
declare(strict_types=1);
/** Strict worker DB configuration; no connection or SMTP. */
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorkerConnection.php';
$checks=0;
$test=static function (bool $ok,string $name) use (&$checks):void {
    if (!$ok) {fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);}
    $checks++;echo 'PASS '.$name.PHP_EOL;
};
$deny=static function (string $name) use ($test):void {
    try {IntranetPendingNoticeQaWorkerConnection::settings();}
    catch(RuntimeException $error){$test((int)$error->getCode()===503,$name);return;}
    $test(false,$name);
};
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=1');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1');
putenv('SIF_LEGACY_DB_USER=web_reader');
putenv('SIF_LEGACY_INTRANET_DB_USER=intra_reader');
putenv('INTRA_PENDING_NOTICE_DB_USER=preparer');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_USER=qa_worker');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_PASSWORD=offline-placeholder');
$test(IntranetPendingNoticeQaWorkerConnection::settings()['user']==='qa_worker',
    'dedicated QA worker allowed in DEV');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=0');
$test(IntranetPendingNoticeQaWorkerConnection::settings(true)['user']==='qa_worker',
    'read-only DB preflight allowed with SMTP disabled');
$deny('QA worker cannot run when SMTP QA disabled');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=0');
$deny('QA worker cannot run when queue disabled');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=1');
putenv('SIF_ENV=production');
$deny('production denied');
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_USER=preparer');
$deny('worker and preparer accounts cannot match');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_USER=intra_reader');
$deny('worker and identity reader cannot match');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_USER=qa_worker');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=web_dev;charset=utf8mb4');
$deny('WEB database denied');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=latin1');
$deny('non UTF-8 denied');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4;unix_socket=/tmp/x');
$deny('unreviewed DSN option denied');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4');
putenv('INTRA_PENDING_NOTICE_WORKER_DB_PASSWORD');
$deny('missing worker password denied');
echo $checks.' worker credential checks PASS'.PHP_EOL;
