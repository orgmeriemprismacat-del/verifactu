<?php
declare(strict_types=1);
// Only tests strict configuration parsing. Never calls connect() or opens SQL.
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeOutboxConnection.php';
$checks=0;
$ok=static function(bool $valid,string $label) use (&$checks):void {
    if (!$valid) { fwrite(STDERR,'FAIL '.$label.PHP_EOL); exit(1); }
    $checks++; echo 'PASS '.$label.PHP_EOL;
};
$expect=static function(bool $shouldWork,string $label) use ($ok):void {
    try {
        $s=IntranetPendingNoticeOutboxConnection::settings();
        $ok($shouldWork && ($s['user'] ?? '') === 'notice_writer_dev',$label);
    } catch (RuntimeException $e) {
        $ok(!$shouldWork && (int)$e->getCode()===503,$label);
    }
};
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=1');
putenv('SIF_LEGACY_INTRANET_DB_USER=identity_reader_dev');
putenv('SIF_LEGACY_DB_USER=web_reader_dev');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4');
putenv('INTRA_PENDING_NOTICE_DB_USER=notice_writer_dev');
putenv('INTRA_PENDING_NOTICE_DB_PASSWORD=offline-fake-password');
$expect(true,'dev intra target with dedicated credentials');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=0');
$expect(false,'disabled by default unless explicitly enabled');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=1');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=web_dev;charset=utf8mb4');
$expect(false,'cannot write WEB DB');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4');
putenv('INTRA_PENDING_NOTICE_DB_USER=identity_reader_dev');
$expect(false,'identity reader not reused');
putenv('INTRA_PENDING_NOTICE_DB_USER=web_reader_dev');
$expect(false,'WEB reader not reused');
putenv('INTRA_PENDING_NOTICE_DB_USER=notice_writer_dev');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=latin1');
$expect(false,'cannot use wrong charset');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4;database=other');
$expect(false,'unrecognized DSN option rejected');
putenv('INTRA_PENDING_NOTICE_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4');
putenv('SIF_ENV=production');
$expect(false,'production prohibited');
echo $checks.' config checks PASS (no DB)'.PHP_EOL;
