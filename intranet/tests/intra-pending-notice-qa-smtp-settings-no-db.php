<?php
declare(strict_types=1);
/** No SMTP calls, no PHPMailer initialization, no MySQL. */
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaMailTransport.php';
$checks=0;
$test=static function(bool $ok,string $name) use (&$checks):void {
    if (!$ok) {fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);}
    $checks++;echo 'PASS '.$name.PHP_EOL;
};
$denied=static function(string $name) use ($test):void {
    try {IntranetPendingNoticeQaMailTransport::settings();}
    catch(RuntimeException $error) {$test((int)$error->getCode()===503,$name);return;}
    $test(false,$name);
};
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=1');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1');
putenv('INTRA_PENDING_NOTICE_SMTP_HOST=smtp.example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_USER=sender@example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_PASSWORD=offline-placeholder');
putenv('INTRA_PENDING_NOTICE_SMTP_FROM=sender@example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_TO=qa@example.org');
$settings=IntranetPendingNoticeQaMailTransport::settings();
$test($settings['qa_to']==='qa@example.org','explicit QA mailbox accepted');
$test($settings['smtp_host']==='smtp.example.org','explicit SMTP host');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=0');
$test(IntranetPendingNoticeQaMailTransport::settings(true)['qa_to']==='qa@example.org',
    'dry-run config check allowed while SMTP disabled');
$denied('SMTP QA disabled by default');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1');
putenv('SIF_ENV=preproduction');
$denied('PRE cannot send via DEV QA worker');
putenv('SIF_ENV=production');
$denied('PROD cannot send via DEV QA worker');
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_TO=resguard.secretaria@prisma.cat');
$denied('real Secretaria recipient cannot masquerade as QA inbox');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_TO=not-an-email');
$denied('invalid QA mailbox prohibited');
putenv('INTRA_PENDING_NOTICE_SMTP_QA_TO=qa@example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_HOST=evil.test;port=25');
$denied('malformed SMTP hostname prohibited');
putenv('INTRA_PENDING_NOTICE_SMTP_HOST=smtp.example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_FROM=invalid-from');
$denied('invalid from email prohibited');
putenv('INTRA_PENDING_NOTICE_SMTP_FROM=sender@example.org');
putenv('INTRA_PENDING_NOTICE_SMTP_PASSWORD');
$denied('missing credentials prohibited');
echo $checks.' QA SMTP config checks PASS'.PHP_EOL;
