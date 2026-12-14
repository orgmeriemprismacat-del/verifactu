<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaPreflight.php';

// Render-only tests. Never calls inspect(), PDO, PHPMailer or SMTP.
$count=0;
$pass=static function(bool $good,string $name)use(&$count):void {
    if(!$good){fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);}
    ++$count; echo 'PASS '.$name.PHP_EOL;
};
$deny=static function(array $row,string $name)use($pass):void {
    try{IntranetPendingNoticeQaPreflight::render($row);}
    catch(RuntimeException $e){$pass((int)$e->getCode()===503,$name);return;}
    $pass(false,$name);
};
$record=[
    'queued_students'=>3,
    'queued_secretaria_copies'=>2,
    'smtp_attempted'=>false,
    'db_mutated'=>false,
    'web_flag_updated'=>false,
];
$rendered=IntranetPendingNoticeQaPreflight::render($record);
$pass(str_contains($rendered,'INTRA_NOTICE_QA_PREFLIGHT_OK'),'successful marker');
$pass(str_contains($rendered,'QUEUED_STUDENT_NOTICES 3'),'student count included');
$pass(str_contains($rendered,'QUEUED_QA_SECRETARIA_COPIES 2'),'copy count included');
$pass(str_contains($rendered,'SMTP_NOT_CALLED'),'SMTP no-send proof');
$pass(str_contains($rendered,'DB_NOT_MUTATED'),'DB no-write proof');
$pass(str_contains($rendered,'WEB_FLAG_UPDATED NO'),'WEB notification untouched');
$pass(str_contains($rendered,'DELIVERY_FLAGS_CAN_REMAIN_DISABLED YES'),
    'preflight sends remain OFF');
$pass(!str_contains($rendered,'@'),'no recipient email exposed');
$deny(array_replace($record,['queued_students'=>-1]),'negative queue count denied');
$deny(array_replace($record,['queued_students'=>'3']),'untyped queue count denied');
$deny(array_replace($record,['queued_secretaria_copies'=>null]),'missing copy count denied');
$deny(array_replace($record,['smtp_attempted'=>true]),'SMTP attempt cannot report dry-run');
$deny(array_replace($record,['db_mutated'=>true]),'write outcome cannot report dry-run');
$deny(array_replace($record,['web_flag_updated'=>true]),'WEB change cannot report dry-run');
$pass($count===14,'fourteen preflight output invariants');
echo $count.' preflight output checks PASS (no database or SMTP)'.PHP_EOL;
